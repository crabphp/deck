// How live fields feel in a real browser, with 0, 100 and 300 ms added to each answer:
//   PLAYWRIGHT=/path/to/node_modules/playwright flock /tmp/rt-scratch/chrome.lock node tools/measure-live.mjs
// It starts a demo for each delay and stops it. The delays are measured side by side in one browser, which mostly waits.
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { setTimeout as sleep } from 'node:timers/promises';

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT ?? 'playwright');
const demo = new URL('../demo/cua', import.meta.url).pathname;
const RUNS = 30;
const slugOf = (title) => title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const servers = [];

async function serve(port, delay) {
  // One that is there already has a delay of its own, and would be measured in place of this one.
  if (await fetch(`http://127.0.0.1:${port}/`).then(() => true, () => false)) throw new Error(`Something answers at port ${port} already.`);
  servers.push(spawn('php', [demo, 'start'], { env: { ...process.env, DEMO_PORT: port, DEMO_DELAY: delay }, stdio: 'ignore' }));
  const url = `http://127.0.0.1:${port}/admin/r/news/new`;
  for (let tries = 0; tries < 50; tries++) {
    if (await fetch(url).then((r) => r.ok, () => false)) return url;
    await sleep(100);
  }
  throw new Error(`No demo answers at ${url}.`);
}

async function open(browser, url) {
  const context = await browser.newContext();
  const page = await context.newPage();
  const signedIn = await context.request.post(new URL('/admin/api/session', url).href, {
    data: { name: 'admin', password: 'password' },
    headers: { 'Sec-Fetch-Site': 'same-origin' },
  });
  if (!signedIn.ok()) throw new Error(`Signing in answered ${signedIn.status()}.`);
  await page.goto(url);
  await page.waitForSelector('[name=title]');
  // The last key, by the browser's own clock, and the first frame in which the slug is right.
  await page.evaluate(() => {
    document.querySelector('[name=title]').addEventListener('input', () => (window.lastKey = performance.now()));
    window.slugIs = (slug) =>
      new Promise((done, fail) => {
        const field = document.querySelector('[name=slug]');
        const look = () => {
          if (field.value === slug) done(performance.now() - window.lastKey);
          else if (performance.now() - window.lastKey > 15000) fail(new Error(`The slug is "${field.value}", not "${slug}".`));
          else requestAnimationFrame(look);
        };
        look();
      });
  });
  return page;
}

const same = (is, should) => {
  if (is !== should) throw new Error(`It holds "${is}", not "${should}".`);
};

/** From the last key to the slug, and whether every letter is where it was typed. */
async function speed(browser, delay, port) {
  const page = await open(browser, await serve(String(port), String(delay)));
  const title = page.locator('[name=title]');
  const times = [];
  for (let run = 0; run < RUNS; run++) {
    const text = `Post ${run} x`;
    await title.fill('');
    await title.pressSequentially(text, { delay: 30 });
    times.push(await page.evaluate((slug) => window.slugIs(slug), slugOf(text)));
    same(await title.inputValue(), text);
  }
  // Pauses of every length, so that answers come between the letters, and letters put in the middle.
  let typed = '';
  await title.fill('');
  for (const [index, letter] of [...'The quick brown fox'].entries()) {
    await title.press(letter === ' ' ? 'Space' : letter);
    typed += letter;
    await sleep([20, 260, 60, 340, 120, 480][index % 6]);
  }
  for (let back = 0; back < 4; back++) await title.press('ArrowLeft');
  for (const letter of 'red ') {
    await title.press(letter === ' ' ? 'Space' : letter);
    await sleep(300);
  }
  typed = `${typed.slice(0, -4)}red ${typed.slice(-4)}`;
  await page.evaluate((slug) => window.slugIs(slug), slugOf(typed));
  same(await title.inputValue(), typed);
  times.sort((a, b) => a - b);
  return { 'added (ms)': delay, 'median (ms)': Math.round(times[RUNS / 2]), 'slowest (ms)': Math.round(times.at(-1)), 'letters lost': 0 };
}

/** Answers late, out of order and failing: what stands in the end must be right. */
async function trouble(browser, port) {
  const page = await open(browser, await serve(String(port), '0'));
  let asked = 0;
  await page.route('**/api/live', async (route) => {
    const turn = asked++;
    if (turn % 4 === 1) return route.fulfill({ status: 500, json: { error: { status: 500, message: 'Broken.' } } });
    const answer = await route.fetch().catch(() => null);
    await sleep([900, 0, 50, 600][turn % 4]);
    return answer === null ? route.abort().catch(() => {}) : route.fulfill({ response: answer }).catch(() => {});
  });
  const title = page.locator('[name=title]');
  let typed = '';
  for (const word of ['One ', 'two ', 'three ', 'four ', 'five']) {
    await title.pressSequentially(word, { delay: 20 });
    typed += word;
    await sleep(320);
  }
  await page.evaluate((slug) => window.slugIs(slug), slugOf(typed));
  same(await title.inputValue(), typed);
  for (const kind of ['event', 'release', 'announcement', 'release']) await page.selectOption('[name=kind]', kind);
  await page.waitForFunction(() => [...(document.querySelector('[name=section]')?.options ?? [])].some((o) => o.value === 'cores'));
  // The switch shows its field in the same moment, before any answer.
  const at = await page.evaluate(async () => {
    const start = performance.now();
    document.querySelector('[name=is_published]').click();
    while (document.querySelector('[name=published_at]') === null) await new Promise(requestAnimationFrame);
    return performance.now() - start;
  });
  await page.fill('[name=slug]', 'my-own');
  await title.press('End');
  await title.pressSequentially(' six');
  await sleep(3500);
  same(await page.locator('[name=slug]').inputValue(), 'my-own');
  // Nothing answers any more: it says so, keeps what is written, and is right again after "Try again".
  await page.unroute('**/api/live');
  await page.route('**/api/live', (route) => route.abort());
  await page.selectOption('[name=kind]', 'event');
  await page.getByRole('button', { name: 'Try again' }).waitFor({ timeout: 10000 });
  same(await title.inputValue(), `${typed} six`);
  await page.unroute('**/api/live');
  await page.getByRole('button', { name: 'Try again' }).click();
  await page.waitForFunction(() => [...document.querySelector('[name=section]').options].some((o) => o.value === 'stream'));
  return `Late, out of order and failing: right in the end, over ${asked} questions. The switch showed its field in ${at.toFixed(1)} ms.`;
}

const browser = await chromium.launch();
try {
  const [said, ...rows] = await Promise.all([trouble(browser, 8193), ...[0, 100, 300].map((delay, i) => speed(browser, delay, 8190 + i))]);
  console.table(rows);
  console.log(said);
} finally {
  await browser.close();
  servers.forEach((server) => server.kill('SIGTERM'));
}
