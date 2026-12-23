// Browser check of "A change by hand stays inside the thread, whatever the
// length of the name of its section" (content screen of a page, back office).
// Not part of the PHPUnit suites and not run in CI: see "Browser checks" in
// docs/developing.md.
//
// Read-only: it logs in and opens the content screen; the notes it measures
// are added to the page in the browser, with the markup of _thread.html.twig.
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
const editorStyle = process.env.CMS_EDITOR_STYLE || '';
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

if (editorStyle) {
    const body = readFileSync(editorStyle, 'utf8');

    await page.route('**/content-editor*.css*', (route) => {
        served++;

        return route.fulfill({ status: 200, contentType: 'text/css', body });
    });
}

try {
    await page.goto(baseUrl + '/admin/login');
    await page.getByTestId('login-username').fill(user);
    await page.getByTestId('login-password').fill(password);
    await Promise.all([page.waitForNavigation(), page.getByTestId('login-submit').click()]);

    await page.goto(baseUrl + '/admin/cms/pages/' + pageId + '/content');
    await page.locator('[data-cms-tab="thread"]').click();

    const notes = await page.evaluate(() => {
        const pane = document.querySelector('[data-cms-pane="thread"]');
        const thread = pane.querySelector('.cms-thread') || pane.appendChild(Object.assign(document.createElement('ol'), { className: 'cms-thread' }));
        const name = 'Protect the inside The house stays quiet: the devices push the intruders back without a sound for your ears';
        const chips = {
            'a section of the draft': '<button type="button" class="cms-thread__section">' + name + '</button>',
            'a section no longer in the draft': '<span class="cms-thread__section is-gone">' + name + '</span>',
            'a short name': '<button type="button" class="cms-thread__section">Image</button>',
        };

        return Object.entries(chips).map(([label, chip]) => {
            const note = document.createElement('li');
            note.className = 'cms-thread__note';
            note.innerHTML = '<i class="bi bi-pencil" aria-hidden="true"></i><span>Open Studio changed by hand: ' + chip + ' · <time>22/12/2026 14:55</time></span>';
            thread.append(note);

            const box = thread.getBoundingClientRect();
            const inside = [note, note.querySelector('.cms-thread__section'), note.querySelector('time')].every((element) => {
                const own = element.getBoundingClientRect();

                return own.width > 0 && own.left >= box.left - 1 && own.right <= box.right + 1;
            });

            return { label, inside, thread: Math.round(box.width), note: Math.round(note.getBoundingClientRect().width) };
        });
    });

    for (const note of notes) {
        check(note.inside, note.label + ': the note stays inside the thread (' + note.note + ' px in ' + note.thread + ' px)');
    }

    if (process.env.CMS_SCREENSHOT) {
        await page.locator('.cms-thread__note').last().scrollIntoViewIfNeeded();
        await page.screenshot({ path: process.env.CMS_SCREENSHOT });
    }

    if (editorStyle) {
        check(served > 0, 'CMS_EDITOR_STYLE is served in place of the site content-editor.css');
    }

    check(problems.length === 0, 'no console error and no pageerror' + (problems.length ? ': ' + problems.join(' | ') : ''));
} finally {
    await browser.close();
}

console.log(passed + ' checks passed');
