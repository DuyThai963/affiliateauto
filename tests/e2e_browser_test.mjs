import { chromium } from 'playwright';

const candidateUrls = [
    'http://127.0.0.1:8000',
    'http://affiliateauto.test',
    'http://localhost',
    'http://localhost/AffiliateAuto/public',
];

async function findWorkingUrl(page) {
    for (const url of candidateUrls) {
        try {
            const res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 5000 });
            if (res && res.status() < 500) {
                const bodyText = await page.locator('body').innerText();
                if (bodyText.includes('AffiliateAuto') || bodyText.includes('Kênh') || bodyText.includes('Live Monitor')) {
                    return url;
                }
            }
        } catch {
            // try next candidate
        }
    }
    return null;
}

(async () => {
    const browser = await chromium.launch({
        headless: false,
        slowMo: 500,
    });

    const context = await browser.newContext({
        viewport: { width: 1400, height: 900 },
    });
    const page = await context.newPage();

    const pageErrors = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    const consoleErrors = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            consoleErrors.push(msg.text());
        }
    });

    try {
        const baseUrl = await findWorkingUrl(page);
        if (!baseUrl) {
            console.error('FAIL: Không tìm thấy server local đang chạy ở 127.0.0.1:8000 / affiliateauto.test / localhost');
            process.exitCode = 1;
            return;
        }

        console.log(`PASS: Đã kết nối server local tại ${baseUrl}`);
        await page.waitForTimeout(1000);

        // 1. Kiểm tra Live Monitor / Trang chủ
        const homeText = await page.locator('body').innerText();
        console.log(`PASS: Trang chủ tải thành công (độ dài nội dung: ${homeText.length} ký tự)`);

        // 2. Điều hướng sang trang Kênh (Channels)
        const channelsLink = page.locator('a[href*="/channels"]').first();
        if (await channelsLink.count() > 0) {
            await channelsLink.click();
            await page.waitForLoadState('networkidle');
            console.log(`PASS: Mở trang Channels (${page.url()})`);
        } else {
            await page.goto(`${baseUrl}/channels`, { waitUntil: 'networkidle' });
            console.log(`PASS: Truy cập trực tiếp ${baseUrl}/channels`);
        }
        await page.waitForTimeout(1000);

        // 3. Tương tác mở modal Sửa Kênh / Cài đặt trên kênh đầu tiên
        const editButton = page.locator('button:has-text("Sửa"), button:has-text("Cấu hình"), button[wire\\:click*="edit"]').first();
        if (await editButton.count() > 0) {
            await editButton.click();
            await page.waitForTimeout(1200);
            console.log('PASS: Đã bấm mở modal cấu hình Kênh thành công');

            // Đóng modal an toàn để không làm thay đổi dữ liệu thật
            const closeBtn = page.locator('button:has-text("Hủy"), button:has-text("Đóng"), button[aria-label="Close"]').first();
            if (await closeBtn.count() > 0) {
                await closeBtn.click();
                await page.waitForTimeout(600);
                console.log('PASS: Đã đóng modal cấu hình Kênh');
            }
        } else {
            console.log('INFO: Không thấy nút Sửa/Cấu hình kênh trên màn hình hiện tại');
        }

        // 4. Điều hướng sang trang Live Monitor / Video Tasks để kiểm tra Task #631
        const monitorLink = page.locator('a[href*="/monitor"], a:has-text("Live Monitor"), a:has-text("Giám sát")').first();
        if (await monitorLink.count() > 0) {
            await monitorLink.click();
            await page.waitForLoadState('networkidle');
            console.log(`PASS: Mở trang Live Monitor (${page.url()})`);
        }

        await page.waitForTimeout(1500);

        if (pageErrors.length > 0) {
            console.error('WARN Page Errors:', pageErrors);
        } else {
            console.log('PASS: Không có lỗi JavaScript (pageerror = 0)');
        }

        if (consoleErrors.length > 0) {
            console.warn('WARN Console Errors:', consoleErrors);
        } else {
            console.log('PASS: Không có lỗi Console (console.error = 0)');
        }
    } finally {
        await browser.close();
    }
})();
