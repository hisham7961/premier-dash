/*
 * What a page says and does, taken down so that two releases can be held beside each other.
 *
 * `reads` runs in the browser. It gives every part the role and the name that a program which reads the
 * page aloud is given, and reads the text as a person sees it. It never looks at a class, an id or how
 * deep something lies, so a page may be laid out and written anew and still say the same.
 *
 * It hands back a list of things, each with its kind:
 *
 *   figure  a number, a share or a day (`v`), what it is called (`n`) and the part it stands in (`in`)
 *   word    a text a person reads
 *   note    words that wait behind a mark: a hint, a description for whoever listens
 *   link    its name and where it leads (`to`)
 *   act     what can be pressed or chosen: a button, a tab, a box to tick, with its role
 *   field   what can be filled in: its name, its kind and, for a list, its choices
 *   table   its columns and how many rows it has
 *   drawing a picture made of figures, by its name
 *
 * `part` says where a thing stands: `page`, `dialog`, or `frame` for what is the same round every page.
 */

/**
 * How a text is taken apart: its figures and its days, each written in one way, and its words. It holds all it
 * needs, for it runs in the browser as well as here, where what the phone says is read.
 */
export function apart() {
    const clean = (text) => (text ?? '').replace(/[\u200b\u200e\u200f\u202a-\u202e\u2066-\u2069\ufeff]/g, '').replace(/[\s\u00a0\u202f]+/g, ' ').trim();

    const MONTHS = [
        ['jan', 'يناير', 'كانون الثاني'], ['feb', 'فبراير', 'شباط'], ['mar', 'مارس', 'آذار'], ['apr', 'أبريل', 'إبريل', 'نيسان'], ['may', 'مايو', 'أيار'], ['jun', 'يونيو', 'حزيران'],
        ['jul', 'يوليو', 'تموز'], ['aug', 'أغسطس', 'آب'], ['sep', 'سبتمبر', 'أيلول'], ['oct', 'أكتوبر', 'تشرين الأول'], ['nov', 'نوفمبر', 'تشرين الثاني'], ['dec', 'ديسمبر', 'كانون الأول'],
    ];
    const monthOf = (word) => String(MONTHS.findIndex((names) => names.some((name) => word.toLowerCase().startsWith(name))) + 1).padStart(2, '0');
    const month = `(?:${MONTHS.flat().join('|')})[a-z]*`;
    const two = (one) => one.padStart(2, '0');
    /** Each way a day or a time is written, and the one way it is held here. */
    const DAYS = [
        [/(?<![\p{L}\d])(\d{4})-(\d{2})-(\d{2})(?![\p{L}\d])/giu, (_, y, m, d) => `${y}-${m}-${d}`],
        [/(?<![\p{L}\d])(\d{1,2})[/](\d{1,2})[/](\d{4})(?![\p{L}\d])/giu, (_, d, m, y) => `${y}-${two(m)}-${two(d)}`],
        [new RegExp(`(?<![\\p{L}\\d])(\\d{1,2})[\\s,]+(${month})[\\s,،]*(\\d{4})?(?![\\p{L}\\d])`, 'giu'), (_, d, m, y) => `${y ?? '*'}-${monthOf(m)}-${two(d)}`],
        [new RegExp(`(?<![\\p{L}\\d])(${month})\\s+(\\d{1,2})(?!\\d)(?:[\\s,،]+(\\d{4}))?(?![\\p{L}\\d])`, 'giu'), (_, m, d, y) => `${y ?? '*'}-${monthOf(m)}-${two(d)}`],
        [new RegExp(`(?<![\\p{L}\\d])(${month})[\\s,،]+(\\d{4})(?![\\p{L}\\d])`, 'giu'), (_, m, y) => `${y}-${monthOf(m)}`],
        [/(?<![\p{L}\d])(\d{1,2}):(\d{2})(?::\d{2})?(\s?(?:am|pm|ص|م)(?!\p{L}))?(?![\p{L}\d])/giu, (_, h, m, half) => { const late = /pm|م/i.test(half ?? ''); const early = /am|ص/i.test(half ?? ''); const hour = Number(h) % (late || early ? 12 : 24) + (late ? 12 : 0); return `${two(String(hour))}:${m}`; }],
    ];
    const FIGURE = /(?<![\p{L}\d#_/.-])([-−+]|▲\s?|▼\s?)?(\d[\d,]*(?:\.\d+)?|\.\d+)\s?(%|٪)?(?![\p{L}\d_/]|-\d|\.\d)/gu;

    /** Takes the figures out of a text, and leaves its words with a mark where each one stood. */
    function taken(text) {
        const found = [];
        let rest = text;
        for (const [sign, write] of DAYS) rest = rest.replace(sign, (...all) => { found.push(write(...all)); return ' # '; });
        rest = rest.replace(FIGURE, (whole, sign, digits, share, at) => {
            // A bracket round a figure alone is a minus of the accountants.
            const isBracketed = rest[at - 1] === '(' && rest[at + whole.length] === ')' && !sign && rest.trim().startsWith('(') && rest.trim().length <= whole.length + 6;
            const plain = digits.replaceAll(',', '');
            const number = plain.includes('.') ? plain.replace(/0+$/, '').replace(/\.$/, '') || '0' : plain;
            found.push(`${/[-−▼]/.test(sign ?? '') || isBracketed ? '-' : ''}${number.replace(/^\./, '0.')}${share ? '%' : ''}`);
            return ' # ';
        });
        return { found, words: clean(rest.replace(/\s+#\s+/g, ' # ')) };
    }

    const wordsOf = (text) => clean(taken(text).words.replaceAll('#', ' ').replace(/[▲▼()،,:.\-–—/|•+−]+/g, ' '));
    const hasWords = (text) => /\p{L}{2,}/u.test(text);
    /** A currency, a share or a measure alone names no figure. */
    const isUnit = (text) => /^(?:[A-Z]{3}|د\.?ك|[a-z]{1,2}|%)(?:\s+(?:[A-Z]{3}|د\.?ك|[a-z]{1,2}|%))*$/u.test(text.trim());

    return { clean, taken, wordsOf, hasWords, isUnit };
}

export function reads({ folded = false } = {}, { clean, taken, wordsOf, hasWords, isUnit } = apart()) {
    const shown = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const cut = (text, length = 200) => (text.length > length ? `${text.slice(0, length)}…` : text);
    const styles = new Map();
    const styleOf = (el) => { if (!styles.has(el)) styles.set(el, getComputedStyle(el)); return styles.get(el); };
    const things = [];

    let opened = 0;
    if (folded) {
        for (const one of document.querySelectorAll('details:not([open])')) if (shown(one)) one.open = true;
        // A row that holds more than it shows says it with a mark of its own, and there is one in each row.
        for (const one of document.querySelectorAll('main :is(tr, [role="row"], li) button[aria-expanded="false"]:not([aria-haspopup]), [role="dialog"] :is(tr, [role="row"], li) button[aria-expanded="false"]:not([aria-haspopup])')) if (shown(one)) { one.click(); opened++; }
    }

    /* ── Roles and names, as they are given to a program that reads aloud ───────────────── */

    /** What is there to be heard, though it is drawn only once somebody points at it. */
    const heard = (el) => el.checkVisibility({ visibilityProperty: true });
    const isMute = (el) => el.getAttribute('aria-hidden') === 'true' || ['SCRIPT', 'STYLE', 'TEMPLATE'].includes(el.tagName) || !heard(el);
    /** The words within a part, without what is drawn for its looks, with a space where one part ends. */
    function wordsWithin(el) {
        let said = '';
        for (const one of el.childNodes) {
            if (one.nodeType === Node.TEXT_NODE) said += one.textContent;
            else if (one.nodeType === Node.ELEMENT_NODE && !isMute(one)) { const words = one.getAttribute('aria-label') ?? one.getAttribute('alt') ?? wordsWithin(one); said += /^(inline|contents)/.test(getComputedStyle(one).display) ? words : ` ${words} `; }
        }
        return said;
    }
    function nameOf(el) {
        const by = (el.getAttribute('aria-labelledby') ?? '').split(/\s+/).filter(Boolean).map((id) => document.getElementById(id)).filter(Boolean).map((one) => clean(one.getAttribute('aria-label') ?? one.textContent)).join(' ');
        const labels = el.labels ? [...el.labels].map((one) => clean(one.getAttribute('aria-label') ?? [...one.childNodes].filter((part) => part !== el && !part.contains?.(el) || part.nodeType === 3).map((part) => part.textContent).join(' '))).join(' ') : '';
        const within = el.matches('input, select, textarea') ? (/^(?:button|submit)$/.test(el.type) ? el.value : '') : wordsWithin(el);

        return clean(by) || clean(el.getAttribute('aria-label')) || clean(labels) || clean(within) || clean(el.title) || clean(el.placeholder) || clean(el.getAttribute('alt'));
    }
    const roleOf = (el) => el.getAttribute('role') ?? ({ A: 'link', SELECT: 'combobox', INPUT: { checkbox: 'checkbox', radio: 'radio' }[el.type] ?? 'button' }[el.tagName] ?? 'button');

    /* ── Where something stands ─────────────────────────────────────────────────────────── */

    const main = document.querySelector('main');
    const partOf = (el) => {
        if (el.closest('[role="dialog"], [role="alertdialog"], dialog')) return 'dialog';
        return main && !main.contains(el) && !el.closest('h1') ? 'frame' : 'page';
    };
    const headings = [...document.querySelectorAll('h1, h2, h3, h4, h5, h6, [role="heading"]')].filter(shown);
    const inside = (all, el, one) => { for (let at = el; at; at = at.parentElement) { if (!all.has(at)) all.set(at, []); all.get(at).push(one); } };
    const headsIn = new Map();
    for (const one of headings) inside(headsIn, one, one);
    /** The words over the part something stands in: the last heading before it that is not itself. */
    function headOf(el) {
        const top = el.closest('[role="dialog"], main') ?? document.body;
        for (let at = el; at && at !== top.parentElement; at = at.parentElement) {
            const found = headsIn.get(at)?.findLast((one) => !one.contains(el) && one.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING);
            if (found) return cut(clean(found.textContent), 80);
        }
        return '';
    }
    const add = (kind, el, more) => { const one = { kind, part: partOf(el), in: headOf(el), ...more, ...(el.closest('td, tbody th, [role="cell"]') ? { cell: true } : {}) }; things.push(one); return one; };

    /* ── The text, as a person puts it together ─────────────────────────────────────────── */

    const isInline = (el) => /^(inline|contents|ruby)/.test(styleOf(el).display);
    const isBreak = (el) => ['BR', 'HR'].includes(el.tagName);
    const pieces = [];
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
    const line = document.createRange();
    const above = (el) => { const all = []; for (let at = el; at; at = at.parentElement) all.push(at); return all; };
    /** Two texts are read as one where nothing but inline parts lies between them, or where they touch on one line. */
    function goesOn(last, next) {
        const mine = new Set(above(next.el));
        const both = above(last.el).find((one) => mine.has(one));
        const flows = (el) => { for (let at = el; at && at !== both; at = at.parentElement) if (!isInline(at)) return false; return true; };
        const [a, b] = [last.box, next.box];
        const gap = Math.max(b.left - a.right, a.left - b.right);
        const isLine = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 0.5 * Math.min(a.height, b.height);
        const isParted = [last.el, next.el].some((el) => el.closest('button, a, [role="tab"], td, th, dt, dd, li, label, option') !== both.closest('button, a, [role="tab"], td, th, dt, dd, li, label, option'));
        if (flows(last.el) && flows(next.el)) return isParted && !/^[.,٫]?\d/.test(next.raw) ? null : last.raw + next.raw;
        // What only a program that reads aloud is given lies over the page, and carries on no text of it.
        const isLaidOver = (el) => { for (let at = el; at && at !== both; at = at.parentElement) if (styleOf(at).position === 'absolute') return true; return false; };
        if (!isLine || gap > 4 || isParted || isLaidOver(last.el) !== isLaidOver(next.el)) return null;
        const ends = /[\d.,٫+−-]$/.test(clean(last.raw)) && /^[\d.,٫%]/.test(clean(next.raw));
        return ends && gap <= 4 ? clean(last.raw) + clean(next.raw) : `${last.raw} ${next.raw}`;
    }
    let isBroken = false;
    while (walk.nextNode()) {
        const node = walk.currentNode;
        if (node.nodeType === Node.ELEMENT_NODE) { if (isBreak(node)) isBroken = true; continue; }
        const el = node.parentElement;
        if (!el || node.textContent === '' || ['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'OPTION', 'TITLE', 'TEXTAREA'].includes(el.tagName) || !shown(el)) continue;
        if (clean(node.textContent) === '') { if (pieces.length > 0 && !isBroken) pieces.at(-1).raw += ' '; continue; }
        line.selectNodeContents(node);
        const next = { raw: node.textContent, el, box: line.getBoundingClientRect(), drawn: el.closest('svg') !== null };
        const last = pieces.at(-1);
        const joined = last && !isBroken && last.drawn === next.drawn && !next.drawn ? goesOn(last, next) : null;
        isBroken = false;
        if (joined === null) { pieces.push({ ...next, first: el }); continue; }
        const mine = new Set(above(next.el));
        const box = [Math.min(last.box.left, next.box.left), Math.min(last.box.top, next.box.top), Math.max(last.box.right, next.box.right), Math.max(last.box.bottom, next.box.bottom)];
        Object.assign(last, { raw: joined, el: above(last.el).find((one) => mine.has(one)), box: new DOMRect(box[0], box[1], box[2] - box[0], box[3] - box[1]) });
    }
    for (const piece of pieces) piece.text = clean(piece.raw);
    const spoken = pieces.filter(({ text }) => /[\p{L}\p{N}]/u.test(text));
    /** The texts with words within each part of the page. */
    const saidIn = new Map();

    const cellsOf = new Map();
    /** The names a table gives to one of its cells: the column's and the row's. */
    function ofCell(el) {
        const cell = el.closest('td, th, [role="cell"], [role="gridcell"]');
        const table = cell?.closest('table, [role="table"], [role="grid"]');
        if (!table) return null;
        if (!cellsOf.has(cell)) {
            const row = cell.closest('tr, [role="row"]');
            const at = [...row.children].slice(0, [...row.children].indexOf(cell)).reduce((sum, one) => sum + (one.colSpan ?? 1), 0);
            const heads = [...table.querySelectorAll('thead tr:last-child > *, [role="columnheader"]')];
            let past = 0;
            const head = heads.find((one) => { past += one.colSpan ?? 1; return past > at; });
            const own = [...row.children].find((one) => one !== cell && hasWords(clean(one.textContent)));
            cellsOf.set(cell, { column: clean(cell.dataset.label ?? '') || clean(head?.textContent), row: cut(clean(own?.textContent), 60), size: [table, row] });
        }
        return cellsOf.get(cell);
    }

    /** The words that stand nearest to a text, from the inside out: beside it on its line, over it, under it. */
    function near(piece) {
        const own = wordsOf(piece.text);
        const said = [];
        if (hasWords(own) && !isUnit(own)) said.push(own);
        const cell = ofCell(piece.el);
        if (cell) return [...said, ...[cell.column, cell.row].filter(hasWords)];
        const term = piece.el.closest('dd')?.parentElement?.querySelector('dt') ?? piece.el.closest('figure')?.querySelector('figcaption');
        if (term && !term.contains(piece.el)) said.push(clean(term.textContent));
        for (let at = piece.el, steps = 0; at && at !== document.body && steps < 9; at = at.parentElement, steps++) {
            const called = at.getAttribute('aria-label') ?? '';
            if (hasWords(called) && called.length < 160 && !/^(main|dialog)$/i.test(at.tagName)) said.push(wordsOf(called));
            const beside = (saidIn.get(at) ?? []).filter((one) => one !== piece && !isUnit(one.words));
            if (beside.length > 0) {
                // What a figure is called stands before it more often than after it: over it, or at the start of its line.
                const apart = (one) => { const isAfter = one.el.compareDocumentPosition(piece.el) & Node.DOCUMENT_POSITION_PRECEDING; return (Math.abs((one.box.left + one.box.right) / 2 - (piece.box.left + piece.box.right) / 2) / 3 + Math.abs(one.box.top - piece.box.top)) * (isAfter ? 2 : 1) + (isAfter ? 40 : 0); };
                // Where all that is said near it comes after it, it is called by the heading over it.
                if (beside.every((one) => piece.el.compareDocumentPosition(one.el) & Node.DOCUMENT_POSITION_FOLLOWING) && headOf(piece.el) !== '') said.push(wordsOf(headOf(piece.el)));
                if (beside.length <= 40) said.push(...beside.sort((a, b) => apart(a) - apart(b)).slice(0, 4).map(({ words }) => words));
                break;
            }
            if (at.matches('main, [role="dialog"]')) break;
        }

        return [...new Set(said)];
    }

    /** The part of the page round a figure, as far as somebody reading it would look for its unit and its name. */
    const rounds = new Map();
    const texts = [];
    const longs = new Map();
    const longOf = (el) => { if (!longs.has(el)) longs.set(el, el.textContent.length); return longs.get(el); };
    function round(el) {
        let at = el;
        while (at.parentElement && !at.parentElement.matches('main, body, [role="dialog"]') && (longOf(at.parentElement) < 1200 || !headsIn.has(at))) at = at.parentElement;
        if (!rounds.has(at)) { rounds.set(at, texts.length); texts.push(wordsOf(clean([...above(at).map((one) => one.getAttribute('aria-label') ?? ''), at.innerText, ...[...at.querySelectorAll('[title], [aria-label]')].flatMap((one) => [one.title, one.getAttribute('aria-label')])].join(' ')))); }

        return rounds.get(at);
    }

    for (const piece of spoken) { piece.words = wordsOf(piece.text); if (!piece.drawn && hasWords(piece.words)) inside(saidIn, piece.el, piece); }
    const isHidden = (el) => el.closest('[aria-hidden="true"]') !== null;
    const drawings = new Map();
    for (const piece of spoken) {
        // The letters of a drawing are its scale. What it says stands in its name and in the table behind it.
        if (piece.drawn) { const svg = piece.el.closest('svg'); drawings.set(svg, [...(drawings.get(svg) ?? []), piece.text]); continue; }
        const control = piece.el.closest('button, a[href], summary, [role="tab"], [role="button"], label, option');
        const { found, words } = taken(piece.text);
        const about = found.length > 0 ? near(piece) : [];
        const unit = /(?<![\p{L}])[A-Z]{3}(?![\p{L}])/u.exec(piece.text)?.[0];
        for (const v of found) add('figure', piece.el, { v, n: cut(about[0] ?? headOf(piece.el), 90), round: round(piece.el), ...(unit ? { unit } : {}), ...(isHidden(piece.el) ? { drawn: true } : {}), ...(about.length > 1 ? { also: about.slice(1, 5).map((one) => cut(one, 90)) } : {}) });
        // What names something to press is told with it, and a column with its table.
        if (hasWords(words) && !isUnit(wordsOf(piece.text)) && !control && !piece.el.closest('thead')) add('word', piece.el, { n: cut(words, 400), ...(isHidden(piece.el) ? { drawn: true } : {}) });
    }

    /* ── What waits behind a mark ───────────────────────────────────────────────────────── */

    const noted = (el, text) => {
        const { found, words } = taken(clean(text));
        for (const v of found) add('figure', el, { v, n: cut(wordsOf(text) || headOf(el), 90), round: round(el), note: true });
        if (hasWords(words)) add('note', el, { n: cut(words, 400) });
    };
    for (const el of document.querySelectorAll('[title], [aria-description], [aria-describedby]')) {
        if (!shown(el)) continue;
        const words = clean(el.textContent);
        for (const text of [el.title, el.getAttribute('aria-description'), ...(el.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean).map((id) => document.getElementById(id)).filter((one) => one && !shown(one)).map((one) => one.textContent)]) {
            if (clean(text) !== '' && clean(text) !== words && clean(text) !== nameOf(el)) noted(el, text);
        }
    }
    for (const el of document.querySelectorAll('body *')) if (styleOf(el).opacity === '0' && heard(el) && shown(el.parentElement) && !el.closest('[aria-hidden="true"]') && /[\p{L}\p{N}]/u.test(el.textContent)) noted(el, wordsWithin(el));
    // A name that holds more than the words it stands on is read by whoever listens.
    for (const el of document.querySelectorAll('[aria-label]')) {
        if (!shown(el) || el.matches('button, a, input, select, textarea, summary, nav, main, table, svg, [role="tab"], [role="dialog"], [role="tablist"], [role="img"]') || clean(el.getAttribute('aria-label')) === clean(el.textContent)) continue;
        noted(el, el.getAttribute('aria-label'));
    }

    /* ── What leads somewhere, what can be pressed, what can be filled in ───────────────── */

    const isOff = (el) => el.matches(':disabled, [aria-disabled="true"]');
    for (const el of document.querySelectorAll('a[href]')) {
        if (!shown(el)) continue;
        const to = new URL(el.href, location.href);
        add('link', el, { n: cut(nameOf(el), 120), to: to.origin === location.origin ? to.pathname + to.search + to.hash : to.href });
    }
    const ROLES = '[role="button"], [role="tab"], [role="menuitem"], [role="option"], [role="radio"], [role="switch"], [role="checkbox"], [role="menuitemradio"], [role="menuitemcheckbox"]';
    for (const el of document.querySelectorAll(`button, summary, input[type="button"], input[type="submit"], input[type="checkbox"], input[type="radio"], ${ROLES}`)) {
        if (!shown(el) && !(el.matches('input') && el.closest('label') && shown(el.closest('label')))) continue;
        const isOn = el.checked ?? (el.getAttribute('aria-selected') ?? el.getAttribute('aria-checked') ?? el.getAttribute('aria-pressed'));
        add('act', el, { n: cut(nameOf(el), 160), role: roleOf(el), ...(isOff(el) ? { off: true } : {}), ...(String(isOn) === 'true' ? { on: true } : {}), ...(el.matches('[type="submit"]') && el.form ? { sends: true } : {}) });
    }
    const FIELDS = 'input:not([type="hidden"]):not([type="button"]):not([type="submit"]):not([type="checkbox"]):not([type="radio"]), select, textarea, [role="combobox"]:not(input):not(select), [role="slider"]:not(input), [role="spinbutton"]:not(input), [contenteditable="true"]';
    for (const el of document.querySelectorAll(FIELDS)) {
        if (!shown(el) && !(el.type === 'file' && el.closest('label, [role="button"]'))) continue;
        const kind = el.matches('select') ? 'choice' : el.matches('textarea') ? 'long text' : el.getAttribute('role') === 'combobox' ? 'choice' : el.type ?? 'text';
        const value = el.matches('select') ? clean(el.selectedOptions[0]?.textContent) : ['file', 'password'].includes(el.type) ? '' : clean(el.value ?? el.textContent);
        add('field', el, { n: cut(nameOf(el) || clean(el.placeholder), 120), type: kind, ...(value ? { v: cut(value, 120) } : {}), ...(el.matches('select') ? { choices: [...el.options].map((one) => cut(clean(one.textContent), 80)) } : {}), ...(el.required || el.getAttribute('aria-required') === 'true' ? { asked: true } : {}), ...(isOff(el) ? { off: true } : {}) });
    }

    /* ── Tables, lists and drawings ─────────────────────────────────────────────────────── */

    for (const el of document.querySelectorAll('table, [role="table"], [role="grid"], [role="treegrid"]')) {
        // A table for whoever listens alone counts like any other: it says what the drawing over it draws.
        if (!shown(el)) continue;
        const columns = [...el.querySelectorAll('thead tr:last-child > *, [role="columnheader"]')].map((one) => clean(one.textContent) || clean(one.getAttribute('aria-label')));
        const rows = [...el.querySelectorAll('tbody tr, [role="row"]')].filter((one) => shown(one) && one.querySelector('td, [role="cell"], [role="gridcell"]')).length;
        const named = clean(el.querySelector('caption')?.textContent) || clean(el.getAttribute('aria-label')) || headOf(el);
        add('table', el, { n: cut(named, 120), columns: columns.filter(Boolean), rows });
    }
    for (const el of document.querySelectorAll('ul, ol, [role="list"], [role="feed"]')) {
        if (!shown(el)) continue;
        const items = [...el.children].filter(shown).length;
        if (items > 1) add('list', el, { n: cut(clean(el.getAttribute('aria-label')) || headOf(el), 120), rows: items });
    }
    for (const el of document.querySelectorAll('svg, canvas, [role="img"]')) {
        const box = el.getBoundingClientRect();
        if (!shown(el) || box.width < 60 || box.height < 30 || el.parentElement?.closest('svg, [role="img"]')) continue;
        add('drawing', el, { n: cut(nameOf(el) || clean(el.closest('[aria-label]')?.getAttribute('aria-label')) || headOf(el), 160) });
    }

    /* ── What surfaces there are ────────────────────────────────────────────────────────── */

    const whereOf = globalThis.__whereOf ?? (() => ({ file: null }));
    const tabs = [...document.querySelectorAll('[role="tablist"]')].filter(shown).map((el) => ({
        part: partOf(el), n: clean(el.getAttribute('aria-label')) || headOf(el), file: whereOf(el).file, by: whereOf(el.parentElement ?? el).file,
        tabs: [...el.querySelectorAll('[role="tab"]')].map((one) => taken(clean(one.textContent)).words),
    }));
    const dialogs = [...document.querySelectorAll('[role="dialog"], [role="alertdialog"], dialog[open]')].filter(shown).map((el) => ({ n: nameOf(el), file: whereOf(el).file, inner: [...new Set([...el.querySelectorAll('*')].map((one) => whereOf(one).file).filter(Boolean))].slice(0, 8), form: el.querySelector('form') !== null }));
    const states = [...document.querySelectorAll('[role="status"], [role="alert"]')].filter((el) => shown(el) && partOf(el) !== 'frame').map((el) => cut(clean(el.textContent), 80)).filter(Boolean);

    return { things, opened, rounds: texts, tabs, dialogs, states, files: globalThis.__filesHere?.() ?? [], heading: clean(headings.find((one) => one.tagName === 'H1')?.textContent), window: document.title, tall: document.documentElement.scrollHeight };
}

/** `reads` as the browser is given it, with what it needs. */
export const READS = new Function('given', `return (${reads})(given ?? {}, (${apart})());`);

/** What makes two things the same thing, wherever on the page and however often they stand. */
export function keyOf(one) {
    return [one.kind, one.part === 'frame' ? 'frame' : '', one.kind === 'figure' ? one.v : one.kind === 'link' ? one.to : one.role ?? one.type ?? '', one.n, one.in, one.columns?.join('|') ?? '', one.rows ?? '', one.choices?.join('|') ?? ''].join('\u0001');
}

/** Of a reading, what was not there yet in what was read of the page before. */
export function newIn(reading, known) {
    const counts = new Map();
    const fresh = [];
    for (const one of reading.things) {
        const key = keyOf(one);
        const count = (counts.get(key) ?? 0) + 1;
        counts.set(key, count);
        if (count > (known.get(key) ?? 0)) { fresh.push(one); known.set(key, count); }
    }

    return fresh;
}

const NO_ORDER = /^(?:_|t|nonce)$/;
/** A request as two releases can be held beside each other: its address in one order, and what is sent without what is new each time. */
export function asked(method, url, body = null) {
    const { pathname, searchParams } = new URL(url, 'http://here');
    const query = [...searchParams].filter(([key]) => !NO_ORDER.test(key)).map(([key, value]) => `${key}=${value}`).sort().join('&');
    const plain = (value) => {
        if (Array.isArray(value)) return value.map(plain);
        if (value && typeof value === 'object') return Object.fromEntries(Object.keys(value).sort().map((key) => [key, plain(value[key])]));
        return typeof value === 'string' && /^[0-9a-f]{8}-[0-9a-f-]{27}$|^\d{4}-\d{2}-\d{2}T[\d:.]+(?:Z|[+-]\d\d:\d\d)$/i.test(value) ? '<new each time>' : value;
    };
    let sent = null;
    if (body) try { sent = JSON.stringify(plain(JSON.parse(body))); } catch { sent = [...body.matchAll(/name="([^"]+)"/g)].map(([, name]) => name).join(', ') || '<a file>'; }

    return { method, to: pathname.replace('/api/v1', '') + (query ? `?${query}` : ''), ...(sent ? { sent } : {}) };
}

/** What somebody would write into a field, always the same for the same field, so that two releases are given the same. */
export function fills() {
    const shown = (el) => el.checkVisibility({ visibilityProperty: true });
    const scope = [...document.querySelectorAll('[role="dialog"]')].filter(shown).at(-1) ?? document;
    const put = (el, value) => {
        const proto = el.matches('select') ? HTMLSelectElement : el.matches('textarea') ? HTMLTextAreaElement : HTMLInputElement;
        Object.getOwnPropertyDescriptor(proto.prototype, 'value').set.call(el, value);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };
    let count = 0;
    for (const el of scope.querySelectorAll('form input, form select, form textarea, [role="dialog"] input, [role="dialog"] select, [role="dialog"] textarea')) {
        if (!shown(el) || el.disabled || el.readOnly) continue;
        if (el.matches('select')) {
            if (el.value !== '') continue;
            const choice = [...el.options].find((one) => one.value !== '' && !one.disabled);
            if (choice) { put(el, choice.value); count++; }
        } else if (['checkbox', 'radio', 'file', 'hidden', 'range', 'color', 'search'].includes(el.type)) {
            if (el.required && el.type === 'checkbox' && !el.checked) { el.click(); count++; }
        } else if (el.value === '') {
            const most = el.maxLength > 0 ? el.maxLength : 200;
            put(el, { number: String(el.min || 7), date: '2026-12-29', month: '2026-12', time: '09:00', 'datetime-local': '2026-12-29T09:00', email: 'someone@example.test', url: 'https://example.test/', tel: '+96500000000', password: 'An-invented-1' }[el.type]
                ?? (el.inputMode === 'decimal' || el.inputMode === 'numeric' ? '7' : 'Written by the tour to be compared'.slice(0, most)));
            count++;
        }
    }

    return count;
}
