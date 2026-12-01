import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';

/**
 * AffiliateAuto - Profile Login Helper
 * Launches Playwright Chromium/Chrome with persistent context (headed mode)
 * with zero background CDP polling so the user can log in smoothly,
 * then captures portable Playwright storageState JSON after closing the browser.
 */
function parseArgs() {
    const args = process.argv.slice(2);
    const parsed = {
        platform: 'tiktok',
        profilePath: '',
        exportOnly: false,
        printState: false,
    };

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--platform' && args[i + 1]) {
            parsed.platform = args[i + 1].toLowerCase();
            i++;
        } else if (args[i] === '--profile-path' && args[i + 1]) {
            parsed.profilePath = args[i + 1];
            i++;
        } else if (args[i] === '--export-only') {
            parsed.exportOnly = true;
        } else if (args[i] === '--print-state') {
            parsed.printState = true;
        }
    }

    return parsed;
}

async function launchBrowserContext(absoluteProfileDir, headlessMode) {
    const isWindows = process.platform === 'win32';
    const launchArgs = [
        '--disable-blink-features=AutomationControlled',
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-infobars',
    ];

    if (!isWindows) {
        launchArgs.push('--no-sandbox', '--disable-dev-shm-usage');
    }

    const baseOptions = {
        headless: headlessMode,
        viewport: headlessMode ? { width: 1280, height: 720 } : null,
        args: launchArgs,
        ignoreDefaultArgs: ['--enable-automation'],
    };

    try {
        return await chromium.launchPersistentContext(absoluteProfileDir, {
            ...baseOptions,
            channel: 'chrome',
        });
    } catch (chromeErr) {
        return await chromium.launchPersistentContext(absoluteProfileDir, baseOptions);
    }
}

async function exportStateHeadless(absoluteProfileDir, stateFilePath) {
    let exportCtx = null;
    try {
        exportCtx = await launchBrowserContext(absoluteProfileDir, true);
        const state = await exportCtx.storageState();
        fs.writeFileSync(stateFilePath, JSON.stringify(state, null, 2), 'utf-8');
        await exportCtx.close();
        return state;
    } catch (err) {
        if (exportCtx) {
            await exportCtx.close().catch(() => {});
        }
        return null;
    }
}

async function main() {
    const { platform, profilePath, exportOnly, printState } = parseArgs();

    if (!profilePath) {
        console.error(JSON.stringify({ status: 'error', message: 'Missing --profile-path argument.' }));
        process.exit(1);
    }

    const absoluteProfileDir = path.resolve(profilePath);
    if (!fs.existsSync(absoluteProfileDir)) {
        fs.mkdirSync(absoluteProfileDir, { recursive: true });
    }

    const stateFilePath = path.join(absoluteProfileDir, 'session_state.json');

    let targetUrl = 'https://www.tiktok.com/login?redirect_url=https%3A%2F%2Fwww.tiktok.com%2Ftiktokstudio%2Fupload';
    if (platform === 'shopee') {
        targetUrl = 'https://creator.shopee.vn/';
    }

    if (exportOnly) {
        const exported = await exportStateHeadless(absoluteProfileDir, stateFilePath);
        const cookieCount = exported && Array.isArray(exported.cookies) ? exported.cookies.length : 0;
        console.log(JSON.stringify({
            status: 'success',
            stateFilePath,
            cookieCount,
        }));
        process.exit(0);
    }

    console.log(`[INFO] Khoi chay trinh duyet cho nen tang: ${platform.toUpperCase()}`);
    console.log(`[INFO] Thu muc luu phien: ${absoluteProfileDir}`);
    console.log(`[INFO] Dang mo URL: ${targetUrl}`);
    console.log(`[HUONG DAN] Hay dang nhap (khuyen nghi quet ma QR bang app TikTok hoac SDT/Email).`);
    console.log(`[HUONG DAN] Sau khi dang nhap vao duoc TikTok Studio, hay DONG CUA SO CHROME de luu Session.`);

    let context = null;

    try {
        context = await launchBrowserContext(absoluteProfileDir, false);
        const pages = context.pages();
        const page = pages.length > 0 ? pages[0] : await context.newPage();

        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'webdriver', {
                get: () => undefined,
            });
        });

        await page.goto(targetUrl, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch((e) => {
            console.log(`[WARN] Trang nap cham: ${e.message}`);
        });

        // Cho nguoi dung dang nhap va dong trinh duyet (khong poll ngam de tranh giat/nhay)
        await new Promise((resolve) => {
            context.on('close', resolve);
        });

        // Doi Chrome flush file profile xong roi trich xuat session_state.json sach se
        await new Promise((resolve) => setTimeout(resolve, 600));
        const finalState = await exportStateHeadless(absoluteProfileDir, stateFilePath);

        let cookieCount = 0;
        let savedContent = '';
        if (finalState && Array.isArray(finalState.cookies)) {
            cookieCount = finalState.cookies.length;
            savedContent = JSON.stringify(finalState, null, 2);
        } else if (fs.existsSync(stateFilePath)) {
            savedContent = fs.readFileSync(stateFilePath, 'utf-8');
            try {
                const parsedState = JSON.parse(savedContent);
                cookieCount = Array.isArray(parsedState.cookies) ? parsedState.cookies.length : 0;
            } catch (e) {}
        }

        console.log(`[THANH CONG] Da luu xong Session sau khi dong trinh duyet!`);
        console.log(`[SESSION_STATE_SAVED] File: ${stateFilePath} (Cookies: ${cookieCount})`);
        if (printState && savedContent) {
            console.log('--- BEGIN SESSION JSON ---');
            console.log(savedContent);
            console.log('--- END SESSION JSON ---');
        }
        console.log(JSON.stringify({ status: 'success', profilePath: absoluteProfileDir, stateFilePath, cookieCount }));
        process.exit(0);

    } catch (error) {
        if (context) {
            await context.close().catch(() => {});
        }
        console.error(JSON.stringify({ status: 'error', message: error.message }));
        process.exit(1);
    }
}

main();
