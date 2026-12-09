// Browser check of the cost beside a text written from a brief
// (`assets/rich-text-brief.js`): the cost is shown only when the host knows it.
// The demonstration host keeps no price, so with `DEMO_AI=demo` a text written
// from a brief must come back with no cost shown. Not part of the PHPUnit
// suites and not run in CI: see "Browser checks" in docs/developing.md.
//
// Serve the demonstration with the platform that answers without a key, on a
// database that holds a page, from the root of the module:
//
//   php -S 0.0.0.0:8099 -t demo/public demo/public/index.php
//   with DATABASE_URL=… APP_ENV=dev DEMO_AI=demo DEMO_SITE_URL=http://<host>:8099 in the environment
//
// (never `DEMO_AI=anthropic`), then:
//
//   NODE_PATH=<dir>/node_modules CMS_BASE_URL=http://<host>:8099 \
//   CMS_ADMIN_USER=admin CMS_ADMIN_PASSWORD=admin CMS_PAGE_ID=<id> \
//   node Tests/Browser/text-brief-cost.mjs
//
// It logs in, opens the settings of the page, asks the simulated platform for a
// text from a brief in the dialog beside the summary and reads the dialog. It
// replaces and inserts nothing and saves nothing; the call itself is written to
// the usage log of the (disposable) demonstration database.
import { createRequire } from 'node:module';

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
const locale = process.env.CMS_LOCALE || 'en_US';
const executablePath = process.env.CHROME_PATH || undefined;

let passed = 0;

function check(condition, message) {
    if (!condition) {
        fail(message);
    }

    passed++;
    console.log('ok   ' + message);
}

const browser = await chromium.launch({ headless: true, executablePath }).catch((error) => {
    fail('Chromium does not start (' + error.message.split('\n')[0] + '): set CHROME_PATH');
});
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, ignoreHTTPSErrors: true });
const page = await context.newPage();
const problems = [];

page.on('pageerror', (error) => problems.push('pageerror: ' + error.message));
page.on('console', (message) => {
    if (message.type() === 'error') {
        problems.push('console: ' + message.text());
    }
});

try {
    // 1. Login
    await page.goto(baseUrl + '/login');
    await page.fill('input[name="_username"]', user);
    await page.fill('input[name="_password"]', password);
    await Promise.all([page.waitForNavigation(), page.click('button')]);

    // 2. The settings of the page, and the button beside the summary
    await page.goto(baseUrl + '/admin/cms/pages/' + pageId + '?edit_locale=' + locale);
    const open = page.locator('[data-cms-text-brief-open]').first();
    await open.waitFor({ state: 'visible', timeout: 15000 }).catch(() => fail('no "write from a brief" button on the page ' + pageId + ': serve the demonstration with DEMO_AI=demo, or the login was refused'));
    check(true, 'the button that writes a text from a brief is beside a field');

    // 3. A text written from a brief
    await open.click();
    const dialog = page.locator('[data-cms-text-brief-dialog]');
    await dialog.waitFor({ state: 'visible' });
    await dialog.locator('[data-cms-text-brief-text]').fill('A short welcome for the visitors of a bread workshop.');
    await dialog.locator('[data-cms-text-brief-write]').click();
    const preview = dialog.locator('[data-cms-text-brief-preview]');
    // Read by its text, not by its visibility: the preview and the cost line are in the dialog before any answer (hidden by
    // `.d-none` until then).
    const came = await page.waitForFunction(() => (document.querySelector('[data-cms-text-brief-preview]')?.textContent || '').trim() !== '', null, { timeout: 60000 }).then(() => true, () => false);

    if (!came) {
        fail('no text came back: ' + ((await dialog.locator('[data-cms-text-brief-status]').textContent()) || '').trim());
    }

    check((await preview.textContent()).trim() !== '', 'a text is previewed');

    // 4. The host keeps no price: no cost is shown
    const cost = preview.locator('xpath=following-sibling::div[1]');
    check(await cost.count() === 1, 'the cost line follows the preview');
    check(!(await cost.isVisible()), 'the cost line is not shown');
    check((await cost.textContent()) === '', 'the cost line holds no text (it holds "' + (await cost.textContent()) + '")');
    check(!/USD|null|undefined|NaN/.test(await dialog.innerText()), 'the dialog says no cost, nor "null"');

    // 5. Errors
    check(problems.length === 0, 'no console error and no pageerror' + (problems.length ? ': ' + problems.join(' | ') : ''));
} finally {
    await browser.close();
}

console.log(passed + ' checks passed');
