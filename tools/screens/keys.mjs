/**
 * Walk the AI Workforce Center with the keyboard alone, in a real browser over a running application.
 *
 *   SHOT_BASE=http://127.0.0.1:8099 SHOT_TOKENS=/somewhere/tokens.json node tools/screens/keys.mjs
 *
 * No pointer is ever used. For the main act of each group of pages it goes by Tab until the button has the focus,
 * presses Enter, and asks: is the focus in the sheet that opened, does Tab stay in it, does Escape close it, and is the
 * focus on the button again. Besides that: the switch of the office by the arrow keys, the list of all pages, and the
 * management view as the way through the office without its picture. Of every page it reads what a screen reader is
 * given, and faults what can be reached and has no name. Nothing is written: a request that would is stopped here.
 * It is no screen reader. It exits non-zero where something is not as it should be.
 */
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const BASE = process.env.SHOT_BASE ?? 'http://127.0.0.1:8099';
const token = JSON.parse(readFileSync(process.env.SHOT_TOKENS, 'utf8')).owner;
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
const MOST_TABS = 160;
/** The page and the button its group is there for, as it is called in English and in Arabic. */
const ACTS = [
  ['work', /^Give work$/, /^إسناد عمل$/],
  ['schedules', /^Add a schedule$/, /^إضافة موعد دوري$/],
  ['emergency', /^Pause the office$/, /^إيقاف المكتب مؤقتاً$/],
  ['costs/budgets', /^Set a budget$/, /^وضع ميزانية$/],
  ['memory', /^Add something$/, null],
  ['academy/materials', /^Add a paper$/, null],
  ['meetings', /^Call a meeting$/, null],
  ['people', /^Take in a colleague$/, null],
  ['quality/rules', /^Change the rules$/, null],
];
const faults = [];
const told = (what) => console.log(what);
const wrong = (what) => { faults.push(what); told(`WRONG  ${what}`); };

const browser = await chromium.launch();

async function visit(path, language) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: language, reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.route((url) => url.pathname.startsWith('/api/'), (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()));
  await page.addInitScript(({ is, language: its }) => {
    sessionStorage.setItem('premier.token', is);
    localStorage.setItem('premier.locale', its);
  }, { is: token, language });
  await page.goto(`${BASE}/workforce/${path}`, { waitUntil: 'domcontentloaded' });
  await settled(page);

  return page;
}
const settled = async (page) => {
  await page.waitForLoadState('networkidle', { timeout: 60_000 }).catch(() => {});
  await page.waitForFunction(() => document.querySelector('main h1') && !document.querySelector('main [aria-busy="true"]'), null, { timeout: 60_000 }).catch(() => {});
};
const at = (page) => page.evaluate(() => {
  const one = document.activeElement;
  const box = one.getBoundingClientRect();

  return { tag: one.tagName, id: one.id, name: (one.getAttribute('aria-label') ?? (one.labels?.[0]?.innerText || one.innerText) ?? '').replace(/[\u2060-\u2069]/g, '').replace(/\s+/g, ' ').trim(), inDialog: Boolean(one.closest('[role="dialog"], .card--closes')), seen: one.tagName === 'BODY' || (box.width > 0 && box.height > 0) };
});
/** By Tab until it holds; null where it is never reached. */
async function reach(page, holds) {
  for (let press = 0; press < MOST_TABS; press += 1) {
    const now = await at(page);
    if (holds(now)) return now;
    if (!now.seen) wrong(`${page.url()}: the focus is on something nobody sees, "${now.name}"`);
    await page.keyboard.press('Tab');
  }

  return null;
}
/** What can be reached or read as a control and has no name. */
async function nameless(page, where) {
  const session = await page.context().newCDPSession(page);
  const { nodes } = await session.send('Accessibility.getFullAXTree');
  const roles = ['button', 'link', 'textbox', 'combobox', 'checkbox', 'radio', 'tab', 'switch', 'dialog', 'img', 'table', 'searchbox', 'slider'];
  const without = nodes.filter(({ ignored, role, name }) => !ignored && roles.includes(role?.value) && !name?.value?.trim());
  for (const one of without.slice(0, 4)) {
    const { object } = await session.send('DOM.resolveNode', { backendNodeId: one.backendDOMNodeId }).catch(() => ({}));
    const { result } = object ? await session.send('Runtime.callFunctionOn', { objectId: object.objectId, functionDeclaration: 'function () { return this.outerHTML.slice(0, 140); }', returnByValue: true }) : {};
    wrong(`${where}: a ${one.role.value} without a name, ${result?.value ?? ''}`);
  }

  return nodes;
}

/** `beside`: what opens stands beside the list and shuts nothing off, so Tab may go on from it. */
async function opensAndGivesBack(page, where, holds, { beside = false, or = null } = {}) {
  const what = beside ? '.card--closes' : '[role="dialog"]';
  if (!await reach(page, holds)) return wrong(`${where}: its button is never reached by Tab`);
  const from = await at(page);
  await page.keyboard.press('Enter');
  const opened = await page.waitForSelector(what, { timeout: 15_000 }).catch(() => null);
  if (!opened) return wrong(`${where}: Enter on "${from.name}" opens nothing`);
  await page.waitForTimeout(700);
  if (!(await at(page)).inDialog) wrong(`${where}: the focus stays behind what opened`);
  await nameless(page, `${where}, opened`);
  for (let press = 0; press < 40 && !beside; press += 1) {
    await page.keyboard.press('Tab');
    if (!(await at(page)).inDialog) { wrong(`${where}: Tab leaves what is open, to "${(await at(page)).name}"`); break; }
  }
  await page.keyboard.press('Escape');
  const closed = await page.waitForSelector(what, { state: 'detached', timeout: 5_000 }).then(() => true, () => false);
  if (!closed) return wrong(`${where}: Escape does not close it`);
  await page.waitForTimeout(400);
  const back = await at(page);
  if (back.name !== from.name && !or?.test(back.name)) return wrong(`${where}: the focus went to "${back.name.slice(0, 60) || back.tag}" and not back to "${from.name}"`);
  told(`held   ${where}: "${from.name}" opens, holds the focus and gives it back`);
}

for (const [path, en, ar] of ACTS) {
  for (const [language, name] of [['en', en], ['ar', ar]]) {
    if (!name) continue;
    const page = await visit(path, language);
    await nameless(page, `${path} ${language}`);
    await opensAndGivesBack(page, `${path} ${language}`, (now) => name.test(now.name));
    await page.context().close();
  }
}

/* ── The switch of the office, by the arrow keys ─────────────────────────────────────── */
{
  const page = await visit('work', 'en');
  const before = page.url();
  const held = await reach(page, ({ tag, name }) => tag === 'SELECT' && /^Office/.test(name));
  if (!held) wrong('the switch of the office is never reached by Tab');
  else {
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter').catch(() => {});
    await settled(page);
    await page.waitForTimeout(800);
    const now = await at(page);
    if (page.url() === before) wrong('the arrow key on the switch of the office changes nothing');
    else if (now.id !== held.id) wrong(`after the office changed the focus is on "${now.name || now.tag}"`);
    else told('held   the office is changed by an arrow key, and the focus stays on its switch');
  }
  await page.context().close();
}

/* ── The office without its picture ──────────────────────────────────────────────── */
{
  const page = await visit('office', 'en');
  const chosen = await reach(page, ({ name }) => /^(Office view|Management view)$/.test(name));
  if (!chosen) wrong('the management view is never reached by Tab');
  else {
    if (chosen.name !== 'Management view') {
      await page.keyboard.press('ArrowRight');
      if ((await at(page)).name !== 'Management view') await reach(page, ({ name }) => name === 'Management view');
      await page.keyboard.press('Enter');
    }
    await settled(page);
    await page.waitForTimeout(800);
    const people = await page.evaluate(async (is) => {
      const all = await fetch(`/api/v1/workforce/offices/${new URLSearchParams(location.search).get('office') ?? 1}/now`, { headers: { Authorization: `Bearer ${is}`, Accept: 'application/json' } });
      return all.ok ? (await all.json()).data.figures.map((one) => one.name).filter(Boolean) : [];
    }, token);
    // A long list begins with those that press most, and one button shows the rest.
    const isSomebody = ({ name }) => people.some((one) => name.startsWith(one));
    await opensAndGivesBack(page, 'a row of the management view', isSomebody, { beside: true });
    if (await reach(page, ({ tag, name }) => tag === 'BUTTON' && /^Show all/.test(name))) { await page.keyboard.press('Enter'); await page.waitForTimeout(500); }
    const nodes = await nameless(page, 'the management view');
    const text = nodes.filter(({ ignored }) => !ignored).map(({ name }) => name?.value ?? '').join('\n');
    const missing = people.filter((name) => !text.includes(name));
    if (people.length === 0) wrong('who works here could not be asked');
    told(`       ${people.length} in the picture, ${missing.length} of them not named in the management view${missing.length ? `: ${missing.join(', ')}` : ''}`);
    await opensAndGivesBack(page, 'who needs somebody, beside it', isSomebody, { beside: true, or: /^Needs somebody/ });
  }
  await page.context().close();
}

/* ── The list of all pages, on a narrow window ─────────────────────────────────────── */
{
  const page = await visit('tower', 'en');
  await page.setViewportSize({ width: 390, height: 844 });
  await opensAndGivesBack(page, 'the list of all pages on a phone', ({ name }) => /^Operations Center/.test(name));
  await page.context().close();
}

await browser.close();
told(`${faults.length} faults`);
process.exit(faults.length > 0 ? 1 : 0);
