// Browser check of "Edit on a section of the preview opens its form from every
// tab of the panel" (content screen of a page, back office). Not part of the
// PHPUnit suites and not run in CI: see "Browser checks" in docs/developing.md.
//
// Read-only: it logs in, opens the content screen and the form of a section;
// it saves nothing and submits no form but the login.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
let chromium;
try {
    ({ chromium } = require('playwright'));
} catch {
    try {
        ({ chromium } = require('playwright-core'));
    } catch {
        fail('the "playwright" library is not found: point NODE_PATH at a node_modules that holds it');
    }
}

function fail(message) {
    console.error('FAIL ' + message);
    process.exit(1);
}

function env(name) {
    const value = process.env[name];

    if (!value) {
        fail('the environment variable ' + name + ' is required');
    }

    return value;
}

const baseUrl = env('CMS_BASE_URL').replace(/\/+$/, '');
const user = env('CMS_ADMIN_USER');
const password = env('CMS_ADMIN_PASSWORD');
const pageId = env('CMS_PAGE_ID');
const editorScript = process.env.CMS_EDITOR_SCRIPT || '';
const executablePath = process.env.CHROME_PATH || undefined;

let passed = 0;

function check(condition, message) {
    if (!condition) {
        fail(message);
    }

    passed++;
    console.log('ok   ' + message);
}

const pause = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

const browser = await chromium.launch({ headless: true, executablePath }).catch((error) => {
    fail('Chromium does not start (' + error.message.split('\n')[0] + '): set CHROME_PATH');
});
const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 900 } });
const page = await context.newPage();
const problems = [];

page.on('pageerror', (error) => problems.push('pageerror: ' + error.message));
page.on('console', (message) => {
    if (message.type() === 'error') {
        problems.push('console: ' + message.text());
    }
});

let served = 0;

if (editorScript) {
    const body = readFileSync(editorScript, 'utf8');

    await page.route('**/content-editor.js*', (route) => {
        served++;

        return route.fulfill({ status: 200, contentType: 'application/javascript', body });
    });
}

try {
    await page.goto(baseUrl + '/admin/login');
    await page.getByTestId('login-username').fill(user);
    await page.getByTestId('login-password').fill(password);
    await Promise.all([page.waitForNavigation(), page.getByTestId('login-submit').click()]);

    for (const tab of ['thread', 'drafts', 'sections']) {
        await page.goto(baseUrl + '/admin/cms/pages/' + pageId + '/content');
        await page.locator('[data-cms-tab="' + tab + '"]').click();

        const edit = page.frameLocator('[data-cms-frame]').locator('.cms-content-edit').first();

        await edit.waitFor({ state: 'attached', timeout: 15000 }).catch(() => fail('the preview offers no section to edit: wrong CMS_PAGE_ID, or no section'));
        await edit.evaluate((button) => button.click());
        await pause(1200);

        const dialog = await page.evaluate(() => {
            const open = document.querySelector('dialog[open]');

            return {
                open: open !== null,
                width: open ? open.getBoundingClientRect().width : 0,
                focused: open !== null && open.contains(document.activeElement),
            };
        });

        check(dialog.open, tab + ': the form of the section is open');
        check(dialog.width > 0, tab + ': the form is drawn (width ' + dialog.width + ')');
        check(dialog.focused, tab + ': the focus is in the form');

        await page.keyboard.press('Escape');
        await pause(400);
        check(await page.evaluate(() => document.querySelector('dialog[open]') === null), tab + ': Escape closes the form');
    }

    if (editorScript) {
        check(served > 0, 'CMS_EDITOR_SCRIPT is served in place of the site content-editor.js');
    }

    check(problems.length === 0, 'no console error and no pageerror' + (problems.length ? ': ' + problems.join(' | ') : ''));
} finally {
    await browser.close();
}

console.log(passed + ' checks passed');
