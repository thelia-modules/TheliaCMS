// Browser check of "the input of the thread is its next message" (content
// screen, back office), on the demonstration host.
// Not part of the PHPUnit suites and not run in CI: see "Browser checks" in
// docs/developing.md.
//
// Serve the demonstration first, from the root of the bundle:
//   php -S 0.0.0.0:8099 -t demo/public demo/public/index.php
//   with DATABASE_URL=… APP_ENV=dev DEMO_AI=demo DEMO_SITE_URL=http://<host>:8099 in the environment
//
// It writes nothing: the requests to the generator are answered here, by
// page.route, and never reach the site.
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
const emptyPageId = env('CMS_EMPTY_PAGE_ID');
const locale = process.env.CMS_LOCALE || 'en_US';
const executablePath = process.env.CHROME_PATH || undefined;
const shots = process.env.CMS_SCREENSHOT_DIR || '';

let passed = 0;

function check(condition, message, seen) {
    if (!condition) {
        fail(message + (seen === undefined ? '' : ': ' + JSON.stringify(seen)));
    }

    passed++;
    console.log('ok   ' + message);
}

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

const shoot = (name) => (shots ? page.screenshot({ path: shots + '/' + name + '.png' }) : null);
const url = (id) => baseUrl + '/admin/cms/pages/' + id + '/content?edit_locale=' + locale;
const text = page.locator('[data-cms-thread-text]');
const title = page.locator('[data-cms-thread-title]');
const send = page.locator('[data-cms-thread-form] button[type=submit]');
const asks = page.locator('[data-cms-pane="thread"] .cms-thread__ask');

// The next request to the generator, held until its answer is given.
let sent = [];
let answer = null;

await page.route(/\/content\/(generate|revise|section)(\?|$)/, async (route) => {
    sent.push({ path: new URL(route.request().url()).pathname, body: route.request().postDataBuffer().toString('utf8') });
    const event = await new Promise((resolve) => { answer = resolve; });
    await route.fulfill({ status: 200, contentType: 'text/event-stream', body: 'event: ' + event.name + '\ndata: ' + JSON.stringify(event.data) + '\n\n' });
});

const held = async (count) => {
    for (let tries = 0; sent.length < count && tries < 50; tries++) {
        await page.waitForTimeout(100);
    }
};

const inView = () => page.evaluate(() => {
    const panel = document.querySelector('[data-cms-panel-body]').getBoundingClientRect();
    const frame = document.querySelector('.cms-thread__form').getBoundingClientRect();

    return { inside: frame.top >= panel.top - 1 && frame.bottom <= panel.bottom + 1 && frame.left >= panel.left && frame.right <= panel.right, bottomGap: Math.round(panel.bottom - frame.bottom), frame: Math.round(frame.height), panel: Math.round(panel.height) };
});

try {
    await page.goto(baseUrl + '/login');
    await page.fill('input[name="_username"]', user);
    await page.fill('input[name="_password"]', password);
    await Promise.all([page.waitForNavigation(), page.click('button')]);

    // 1. The thread of a page that holds sections
    await page.goto(url(pageId));
    await page.frameLocator('[data-cms-frame]').locator('[data-cms-section]').first().waitFor({ timeout: 15000 });
    await shoot('thread');
    const wholePage = await title.innerText();
    check(await title.isVisible(), 'the title of the input is on screen');
    check(await page.getByRole('textbox', { name: wholePage, exact: true }).count() === 1, 'the title is the accessible name of the text');
    const framed = await page.evaluate(() => {
        const frame = document.querySelector('.cms-thread__form').getBoundingClientRect();

        return ['[data-cms-thread-text]', '.cms-thread__join label', 'button[type=submit]'].every((selector) => {
            const own = document.querySelector('.cms-thread__form ' + selector).getBoundingClientRect();

            return own.width > 0 && own.top >= frame.top && own.bottom <= frame.bottom && own.left >= frame.left && own.right <= frame.right;
        });
    });
    check(framed, 'the text, the file and the button are inside the frame');

    // 2. The input stays at the foot of a thread longer than the panel
    await page.evaluate(() => {
        const thread = document.querySelector('[data-cms-thread]');
        const more = document.createElement('li');
        more.style.minHeight = '1600px';
        more.setAttribute('data-more', '');
        thread.prepend(more);
        document.querySelector('[data-cms-panel-body]').scrollTop = 0;
    });
    let place = await inView();
    check(place.inside && place.bottomGap < 24, 'the input is held at the foot of the panel while the thread is read', place);
    await page.evaluate(() => document.querySelector('[data-more]').remove());

    // 3. A file joined, then taken off
    const file = page.locator('[data-cms-join]');
    const joined = page.locator('[data-cms-joined]');
    check(await joined.isHidden(), 'no file is named before one is joined');
    await file.setInputFiles({ name: 'tarifs-2027.md', mimeType: 'text/markdown', buffer: Buffer.from('# Tarifs') });
    check(await joined.isVisible() && (await joined.innerText()).trim() === 'tarifs-2027.md', 'the file joined is named');
    await page.locator('[data-cms-joined-remove]').click();
    check(await joined.isHidden() && await file.evaluate((input) => input.files.length === 0 && document.activeElement === input), 'taken off, the file is gone and its field has the focus');

    // 4. A section aimed at from the preview, then the whole page again
    const preview = page.frameLocator('[data-cms-frame]');
    const section = preview.locator('[data-cms-section]').first();
    const sectionId = await section.getAttribute('data-cms-section');
    await section.hover();
    await preview.locator('[data-testid="cms-content-ask-' + sectionId + '"]').click();
    const aimed = await title.innerText();
    check(aimed !== wholePage && await page.getByRole('textbox', { name: aimed, exact: true }).evaluate((input) => document.activeElement === input), 'aimed at a section, the title names it and the text has the focus', aimed);
    await shoot('aimed');
    await page.locator('[data-cms-aim-clear]').click();
    check(await title.innerText() === wholePage && await page.locator('[data-cms-aim-section]').isDisabled(), 'a click aims at the whole page again');

    // 5. Sent with the keyboard: the message is in the thread, the input is free
    await section.hover();
    await preview.locator('[data-testid="cms-content-ask-' + sectionId + '"]').click();
    await file.setInputFiles({ name: 'tarifs-2027.md', mimeType: 'text/markdown', buffer: Buffer.from('# Tarifs') });
    await text.pressSequentially('Premier message');
    const before = await asks.count();
    await text.press('Control+Enter');
    await held(1);
    check(sent.length === 1 && sent[0].path.endsWith('/section') && sent[0].body.includes('Premier message') && sent[0].body.includes('name="cms_change[section]"') && sent[0].body.includes('tarifs-2027.md'), 'Ctrl+Enter posts the message, its section and its file', sent.map((one) => one.path));
    check(await asks.count() === before + 1 && (await asks.last().innerText()).includes('Premier message') && (await asks.last().innerText()).includes('tarifs-2027.md'), 'the message sent is in the thread');
    check(await page.locator('.cms-thread__reply--pending[role=status]').isVisible(), 'under it, the generator is said to be answering');
    check(await text.inputValue() === '' && await joined.isHidden() && await send.getAttribute('aria-disabled') === 'true', 'the input is empty and Send is greyed');
    check(![wholePage, aimed].includes(await title.innerText()), 'the title says it is the next message', await title.innerText());
    place = await inView();
    check(place.inside, 'the input is in view');
    await shoot('answering');

    // 6. What is written meanwhile is not sent, and a failure loses nothing
    await text.pressSequentially('Suite');
    await text.press('Control+Enter');
    await send.click({ force: true });
    await page.waitForTimeout(300);
    check(sent.length === 1, 'nothing else is sent while an answer is awaited');
    answer({ name: 'error', data: { message: 'Refused by the check.', redirect: null } });
    await page.locator('.cms-toast--danger').waitFor();
    check(await text.inputValue() === 'Premier message\n\nSuite', 'refused, the message comes back before what was written since', await text.inputValue());
    check(await title.innerText() === aimed && (await joined.innerText()).trim() === 'tarifs-2027.md', 'with its section and its file');
    check(await asks.count() === before && await send.getAttribute('aria-disabled') !== 'true', 'the turn not taken leaves the thread, and Send is back');

    // 7. An answer draws the screen again around what is being written
    await text.press('Control+Enter');
    await held(2);
    await text.pressSequentially('La suite du message');
    await text.press('ArrowLeft');
    await file.setInputFiles({ name: 'suite.txt', mimeType: 'text/plain', buffer: Buffer.from('Suite') });
    await text.focus();
    await page.evaluate(() => document.querySelector('[data-cms-content]').setAttribute('data-old', ''));
    answer({ name: 'done', data: { message: 'Done.', redirect: url(pageId) } });
    await page.locator('[data-cms-content]:not([data-old])').waitFor();
    const kept = await text.evaluate((input) => ({ text: input.value, focused: document.activeElement === input, caret: input.selectionStart }));
    check(kept.text === 'La suite du message' && kept.focused && kept.caret === kept.text.length - 1, 'the answer drawn, the text, the focus and the caret stay', kept);
    check((await joined.innerText()).trim() === 'suite.txt' && await title.innerText() === wholePage && await send.getAttribute('aria-disabled') !== 'true', 'so does its file, and it can be sent');

    // 8. A narrow window
    await page.setViewportSize({ width: 480, height: 800 });
    await text.focus();
    place = await inView();
    const overflow = await page.evaluate(() => { const panel = document.querySelector('[data-cms-panel-body]'); return panel.scrollWidth > panel.clientWidth; });
    check(place.inside && !overflow && place.frame < place.panel * 0.75, 'in a narrow window the input fits the panel and leaves room for the thread', place);
    await shoot('narrow');
    await page.setViewportSize({ width: 1440, height: 900 });

    // 9. A page with nothing written: the first message is the brief
    await page.goto(url(emptyPageId));
    await shoot('brief');
    check(await page.getByRole('textbox', { name: await title.innerText(), exact: true }).count() === 1, 'on an empty page the title names the brief');
    sent = [];
    await text.fill('Présenter l’atelier.');
    await page.locator('[name="cms_brief[tone]"]').fill('direct');
    await text.press('Control+Enter');
    await held(1);
    check(sent.length === 1 && sent[0].path.endsWith('/generate') && sent[0].body.includes('direct'), 'the brief goes with its tone');
    check(await page.locator('.cms-thread__empty').count() === 1 && await page.locator('.cms-thread__empty').isHidden() && (await asks.last().innerText()).includes('Présenter l’atelier.'), 'it takes the place of the advice');
    await shoot('brief-answering');
    answer({ name: 'error', data: { message: 'Refused by the check.', redirect: null } });
    await page.locator('.cms-toast--danger').waitFor();
    check(await page.locator('.cms-thread__empty').isVisible() && await text.inputValue() === 'Présenter l’atelier.' && await page.locator('[name="cms_brief[tone]"]').inputValue() === 'direct', 'refused, the advice, the brief and its tone are back');

    check(problems.length === 0, 'no console error and no pageerror' + (problems.length ? ': ' + problems.join(' | ') : ''));
} finally {
    await browser.close();
}

console.log(passed + ' checks passed');
