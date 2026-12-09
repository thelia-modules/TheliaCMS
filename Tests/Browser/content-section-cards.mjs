// Browser check of the cards of the sections in the left column of the content
// editor (`/admin/cms/pages/{id}/content`, "The sections of the draft"), on the
// demonstration host (Symfony, minimal layout). Not part of the PHPUnit suites
// and not run in CI: see "Browser checks" in docs/developing.md.
//
// Serve the demonstration on a database that holds a page with at least two
// sections (`DEMO_AI` is not needed), from the root of the module:
//
//   php -S 0.0.0.0:8099 -t demo/public demo/public/index.php
//   with DATABASE_URL=… APP_ENV=dev DEMO_SITE_URL=http://<host>:8099 in the environment
//
// then:
//
//   NODE_PATH=<dir>/node_modules CMS_BASE_URL=http://<host>:8099 \
//   CMS_ADMIN_USER=admin CMS_ADMIN_PASSWORD=admin CMS_PAGE_ID=<id> \
//   node Tests/Browser/content-section-cards.mjs
//
// Read-only: it logs in and opens the screen; it moves, saves and publishes
// nothing. It fails when, in a card, the type of the section (or its number)
// is drawn over a link or a button of the same card, measured with
// getBoundingClientRect(), or when a card is wider than its column.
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

// What each card draws, measured in the page: the boxes of its type and number against the boxes of every link and
// button of the card, and the width of the card against its column.
const measure = () => page.evaluate(() => {
    const overlap = (a, b) => Math.min(a.right, b.right) - Math.max(a.left, b.left) > 0.5 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 0.5;
    const box = (element) => element.getBoundingClientRect();
    const name = (element) => (element.getAttribute('aria-label') || element.textContent || '').trim().replace(/\s+/g, ' ');

    return [...document.querySelectorAll('li.cms-content__item')].map((card) => {
        const own = card.querySelector('.cms-content__item-locate');
        const marks = [...card.querySelectorAll('.cms-content__item-label, .cms-content__item-rank')].filter((element) => box(element).width > 0);
        const controls = [...card.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea')]
            .filter((element) => element !== own && !own.contains(element) && !element.closest('dialog') && box(element).width > 0);
        const clashes = [];

        for (const mark of marks) {
            for (const control of controls) {
                if (overlap(box(mark), box(control))) {
                    clashes.push(name(mark) + ' over ' + name(control));
                }
            }
        }

        for (let first = 0; first < controls.length; first++) {
            for (let second = first + 1; second < controls.length; second++) {
                if (overlap(box(controls[first]), box(controls[second]))) {
                    clashes.push(name(controls[first]) + ' over ' + name(controls[second]));
                }
            }
        }

        const list = card.parentElement;

        return {
            label: (card.querySelector('.cms-content__item-label')?.textContent || '').trim(),
            controls: controls.length,
            clashes,
            overflow: box(card).right - box(list).right,
        };
    });
});

try {
    // 1. Login
    await page.goto(baseUrl + '/login');
    await page.fill('input[name="_username"]', user);
    await page.fill('input[name="_password"]', password);
    await Promise.all([page.waitForNavigation(), page.click('button')]);

    // 2. The editor
    await page.goto(baseUrl + '/admin/cms/pages/' + pageId + '/content?edit_locale=' + locale);
    await page.waitForSelector('li.cms-content__item', { timeout: 15000 }).catch(() => fail('no section card on the page ' + pageId + ': give a page whose draft holds sections (CMS_PAGE_ID), or the login was refused'));
    const cards = await measure();

    check(cards.length >= 2, 'the draft holds ' + cards.length + ' cards (at least two are needed to see a move link)');
    check(cards.every((card) => card.controls >= 2), 'every card holds its links and buttons (' + cards.map((card) => card.controls).join(', ') + ')');

    // 3. Nothing drawn over anything
    for (const card of cards) {
        check(card.clashes.length === 0, 'the card "' + card.label + '": nothing drawn over a link or a button' + (card.clashes.length ? ': ' + card.clashes.join(' | ') : ''));
        check(card.overflow <= 1, 'the card "' + card.label + '" stays within its column');
    }

    // 4. Errors
    check(problems.length === 0, 'no console error and no pageerror' + (problems.length ? ': ' + problems.join(' | ') : ''));
} finally {
    await browser.close();
}

console.log(passed + ' checks passed');
