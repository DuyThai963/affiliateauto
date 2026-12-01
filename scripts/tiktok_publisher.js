import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';

/**
 * AffiliateAuto - TikTok Playwright Headless Publisher
 * Uploads MP4 to TikTok Studio/Creator Center, manages caption/hashtags,
 * branches growth vs affiliate product linking, and handles Captcha safely.
 */
function parseArgs() {
    const args = process.argv.slice(2);
    const parsed = {
        profilePath: '',
        videoPath: '',
        caption: '',
        hashtags: '',
        channelType: 'affiliate', // 'growth' | 'affiliate'
        productName: '',
        taskId: 0,
        headless: true,
    };

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--profile-path' && args[i + 1]) {
            parsed.profilePath = args[i + 1];
            i++;
        } else if (args[i] === '--video-path' && args[i + 1]) {
            parsed.videoPath = args[i + 1];
            i++;
        } else if (args[i] === '--caption' && args[i + 1]) {
            parsed.caption = args[i + 1];
            i++;
        } else if (args[i] === '--hashtags' && args[i + 1]) {
            parsed.hashtags = args[i + 1];
            i++;
        } else if (args[i] === '--channel-type' && args[i + 1]) {
            parsed.channelType = args[i + 1].toLowerCase();
            i++;
        } else if (args[i] === '--product-name' && args[i + 1]) {
            parsed.productName = args[i + 1];
            i++;
        } else if (args[i] === '--task-id' && args[i + 1]) {
            parsed.taskId = parseInt(args[i + 1], 10) || 0;
            i++;
        } else if (args[i] === '--headless' && args[i + 1]) {
            parsed.headless = args[i + 1] === 'true';
            i++;
        }
    }

    return parsed;
}

async function detectCaptcha(page, taskId) {
    const captchaSelectors = [
        '#secsdk-captcha-drag-wrapper',
        '.secsdk-captcha-drag-icon',
        '#captcha-verify-image',
        '[data-testid="captcha-verify-container"]',
        'iframe[src*="captcha"]',
        'iframe[src*="secsdk"]',
        '.verify-wrap',
    ];

    for (const selector of captchaSelectors) {
        const isPresent = await page.locator(selector).first().isVisible().catch(() => false);
        if (isPresent) {
            const tempDir = path.resolve('storage/app/temp_assets');
            if (!fs.existsSync(tempDir)) {
                fs.mkdirSync(tempDir, { recursive: true });
            }
            const screenshotPath = path.join(tempDir, `captcha_tiktok_${taskId}.png`);
            await page.screenshot({ path: screenshotPath, fullPage: true }).catch(() => {});
            return screenshotPath;
        }
    }
    return null;
}

async function main() {
    const opts = parseArgs();

    if (!opts.profilePath || !opts.videoPath) {
        console.log(JSON.stringify({
            status: 'failed',
            error: 'Thiếu tham số --profile-path hoặc --video-path',
        }));
        process.exit(1);
    }

    const absoluteProfileDir = path.resolve(opts.profilePath);
    const absoluteVideoPath = path.resolve(opts.videoPath);

    if (!fs.existsSync(absoluteVideoPath)) {
        console.log(JSON.stringify({
            status: 'failed',
            error: `Không tìm thấy file video tại: ${absoluteVideoPath}`,
        }));
        process.exit(1);
    }

    let context = null;

    try {
        context = await chromium.launchPersistentContext(absoluteProfileDir, {
            headless: opts.headless,
            viewport: null,
            args: [
                '--disable-blink-features=AutomationControlled',
                '--no-sandbox',
                '--start-maximized',
                '--disable-infobars',
                '--no-first-run',
                '--no-default-browser-check',
            ],
            ignoreDefaultArgs: ['--enable-automation'],
        });

        // Khôi phục cookies & localStorage từ session_state.json (nếu có từ DB sync)
        const stateFilePath = path.join(absoluteProfileDir, 'session_state.json');
        if (fs.existsSync(stateFilePath)) {
            try {
                const stateData = JSON.parse(fs.readFileSync(stateFilePath, 'utf-8'));
                if (Array.isArray(stateData.cookies) && stateData.cookies.length > 0) {
                    await context.addCookies(stateData.cookies);
                }
                if (Array.isArray(stateData.origins) && stateData.origins.length > 0) {
                    await context.addInitScript((originsData) => {
                        try {
                            const matched = originsData.find((item) => item.origin === window.location.origin);
                            if (matched && Array.isArray(matched.localStorage)) {
                                for (const entry of matched.localStorage) {
                                    window.localStorage.setItem(entry.name, entry.value);
                                }
                            }
                        } catch (err) {}
                    }, stateData.origins);
                }
            } catch (err) {}
        }

        const pages = context.pages();
        const page = pages.length > 0 ? pages[0] : await context.newPage();

        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'webdriver', { get: () => undefined });
        });

        const uploadUrl = 'https://www.tiktok.com/tiktokstudio/upload?from=webapp';
        await page.goto(uploadUrl, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => {});
        await page.waitForTimeout(3500);

        // 1. Kiểm tra Captcha ban đầu
        const initialCaptcha = await detectCaptcha(page, opts.taskId);
        if (initialCaptcha) {
            console.log(JSON.stringify({
                status: 'captcha_detected',
                error: 'Phát hiện Captcha xác thực từ TikTok Studio',
                screenshot: initialCaptcha,
            }));
            await context.close();
            process.exit(0);
        }

        // 2. Kiểm tra trạng thái đăng nhập (TikTok Studio redirect về /login nếu chưa đăng nhập)
        const currentUrl = page.url();
        const loginPromptVisible = await page.locator('button:has-text("Log in"), button:has-text("Đăng nhập"), a[href*="/login"]').first().isVisible().catch(() => false);
        if (currentUrl.includes('/login') || currentUrl.includes('passport.tiktok.com') || (loginPromptVisible && !currentUrl.includes('tiktokstudio'))) {
            console.log(JSON.stringify({
                status: 'needs_relogin',
                error: `Phiên đăng nhập TikTok đã hết hạn hoặc chưa đăng nhập (URL: ${currentUrl}).`,
            }));
            await context.close();
            process.exit(0);
        }

        // 3. Tải video lên (Upload file) - Bắt buộc phải gắn được file video
        const fileInput = page.locator('input[type="file"][accept*="video"], input[type="file"]').first();
        await fileInput.waitFor({ state: 'attached', timeout: 20000 }).catch(() => {});

        let fileUploaded = false;
        if (await fileInput.count() > 0) {
            await fileInput.setInputFiles(absoluteVideoPath);
            fileUploaded = true;
        } else {
            const fileChooserPromise = page.waitForEvent('filechooser', { timeout: 10000 }).catch(() => null);
            const dropzone = page.locator('button:has-text("Select video"), button:has-text("Chọn video"), div:has-text("Select video to upload")').first();
            if (await dropzone.isVisible().catch(() => false)) {
                const [chooser] = await Promise.all([
                    fileChooserPromise,
                    dropzone.click().catch(() => {}),
                ]);
                if (chooser) {
                    await chooser.setFiles(absoluteVideoPath);
                    fileUploaded = true;
                }
            }
        }

        if (!fileUploaded) {
            const failShot = path.resolve(`storage/app/temp_assets/tiktok_upload_missing_${opts.taskId}.png`);
            await page.screenshot({ path: failShot, fullPage: true }).catch(() => {});
            console.log(JSON.stringify({
                status: 'failed',
                error: `Không tìm thấy ô upload video trên TikTok Studio (URL: ${page.url()}).`,
                screenshot: failShot,
                taskId: opts.taskId,
            }));
            await context.close();
            process.exit(1);
        }

        // 4. Đợi form chỉnh sửa & video upload xong (tối đa 45s cho trình chỉnh sửa xuất hiện)
        const captionEditor = page.locator('div[contenteditable="true"], textarea[placeholder*="caption"]').first();
        await captionEditor.waitFor({ state: 'visible', timeout: 45000 }).catch(() => {});
        await page.waitForTimeout(2000);

        // 5. Nhập Caption & Hashtags
        const fullCaption = `${opts.caption} ${opts.hashtags}`.trim();
        if (await captionEditor.isVisible().catch(() => false)) {
            await captionEditor.click();
            await page.keyboard.press('Control+A');
            await page.keyboard.press('Backspace');
            await captionEditor.fill(fullCaption).catch(async () => {
                await page.keyboard.type(fullCaption, { delay: 30 });
            });
        }

        // 6. Phân nhánh nghiệp vụ Growth vs Affiliate
        if (opts.channelType === 'growth') {
            // Kênh Growth: Tuyệt đối không gắn link sản phẩm thương mại
            console.log('[INFO] Kênh Growth: Bỏ qua liên kết thương mại.');
        } else if (opts.channelType === 'affiliate' && opts.productName) {
            // Kênh Affiliate: Tìm kiếm và ghim sản phẩm giỏ hàng Showcase
            console.log(`[INFO] Kênh Affiliate: Đang gắn liên kết sản phẩm: ${opts.productName}`);
            const addLinkBtn = page.locator('button:has-text("Thêm liên kết"), button:has-text("Add link"), div:has-text("Thêm liên kết")').first();
            if (await addLinkBtn.isVisible().catch(() => false)) {
                await addLinkBtn.click();
                await page.waitForTimeout(1000);

                const productOption = page.locator('div:has-text("Sản phẩm"), div:has-text("Product"), li:has-text("Product")').first();
                if (await productOption.isVisible().catch(() => false)) {
                    await productOption.click();
                    await page.waitForTimeout(1500);

                    const searchInput = page.locator('input[placeholder*="Tìm kiếm"], input[placeholder*="Search product"]').first();
                    if (await searchInput.isVisible().catch(() => false)) {
                        await searchInput.fill(opts.productName);
                        await page.keyboard.press('Enter');
                        await page.waitForTimeout(2000);

                        // Chọn sản phẩm đầu tiên
                        const selectProductBtn = page.locator('button:has-text("Thêm"), button:has-text("Add")').first();
                        if (await selectProductBtn.isVisible().catch(() => false)) {
                            await selectProductBtn.click();
                            await page.waitForTimeout(1000);
                        }
                    }
                }
            }
        }

        // 7. Kiểm tra Captcha lần 2 trước khi bấm Post
        const postCaptcha = await detectCaptcha(page, opts.taskId);
        if (postCaptcha) {
            console.log(JSON.stringify({
                status: 'captcha_detected',
                error: 'Phát hiện Captcha xác thực trong quá trình tải video lên',
                screenshot: postCaptcha,
            }));
            await context.close();
            process.exit(0);
        }

        // 8. Chờ nút Đăng (Post Button) sẵn sàng (không bị disabled do đang upload) và bấm Đăng thật
        const postButton = page.locator('button[data-e2e="post_video_button"], button:has-text("Đăng"), button:has-text("Post")').last();
        await postButton.waitFor({ state: 'visible', timeout: 30000 }).catch(() => {});

        if (!(await postButton.isVisible().catch(() => false))) {
            const failShot = path.resolve(`storage/app/temp_assets/tiktok_nopostbtn_${opts.taskId}.png`);
            await page.screenshot({ path: failShot, fullPage: true }).catch(() => {});
            console.log(JSON.stringify({
                status: 'failed',
                error: `Không tìm thấy nút Đăng (Post) trên TikTok Studio (URL: ${page.url()}).`,
                screenshot: failShot,
                taskId: opts.taskId,
            }));
            await context.close();
            process.exit(1);
        }

        // Đợi tối đa 90s cho video upload xong (nút Post hết disabled)
        for (let w = 0; w < 45; w++) {
            const isDisabled = await postButton.isDisabled().catch(() => false);
            if (!isDisabled) {
                break;
            }
            await page.waitForTimeout(2000);
        }

        if (await postButton.isDisabled().catch(() => false)) {
            console.log(JSON.stringify({
                status: 'failed',
                error: 'Video upload quá lâu, nút Đăng (Post) vẫn bị khóa (disabled) sau 90 giây.',
                taskId: opts.taskId,
            }));
            await context.close();
            process.exit(1);
        }

        await postButton.click();
        await page.waitForTimeout(4000);

        // Nếu TikTok hiện popup xác nhận "Post now" / "Đăng ngay" hoặc cảnh báo bản quyền
        const confirmPostBtn = page.locator('button:has-text("Post now"), button:has-text("Đăng ngay"), button:has-text("Continue to post")').first();
        if (await confirmPostBtn.isVisible().catch(() => false)) {
            await confirmPostBtn.click();
            await page.waitForTimeout(3000);
        }

        // Kiểm tra Captcha lần 3 nếu xuất hiện sau khi bấm Đăng
        const afterPostCaptcha = await detectCaptcha(page, opts.taskId);
        if (afterPostCaptcha) {
            console.log(JSON.stringify({
                status: 'captcha_detected',
                error: 'Phát hiện Captcha ngay sau khi bấm Đăng TikTok.',
                screenshot: afterPostCaptcha,
            }));
            await context.close();
            process.exit(0);
        }

        // Chờ xác nhận đăng thành công hoặc chuyển trang về Content Manager
        const successIndicator = page.locator('text="Video của bạn đã được tải lên", text="Your video has been uploaded", text="Your video is being uploaded", text="Manage your posts"').first();
        const confirmed = await Promise.race([
            successIndicator.waitFor({ state: 'visible', timeout: 25000 }).then(() => true).catch(() => false),
            page.waitForURL('**/content**', { timeout: 25000 }).then(() => true).catch(() => false),
        ]);

        if (!confirmed) {
            const failShot = path.resolve(`storage/app/temp_assets/tiktok_unconfirmed_${opts.taskId}.png`);
            await page.screenshot({ path: failShot, fullPage: true }).catch(() => {});
            console.log(JSON.stringify({
                status: 'failed',
                error: `Đã bấm Post nhưng không nhận được xác nhận đăng thành công từ TikTok Studio (URL: ${page.url()}).`,
                screenshot: failShot,
                taskId: opts.taskId,
            }));
            await context.close();
            process.exit(1);
        }

        const finalUrl = page.url();
        console.log(JSON.stringify({
            status: 'success',
            message: 'Video đã được xuất bản thành công lên kênh TikTok!',
            postUrl: finalUrl,
            taskId: opts.taskId,
        }));

        await context.close();
        process.exit(0);

    } catch (error) {
        if (context) {
            await context.close().catch(() => {});
        }
        console.log(JSON.stringify({
            status: 'failed',
            error: error.message,
            taskId: opts.taskId,
        }));
        process.exit(1);
    }
}

main();

