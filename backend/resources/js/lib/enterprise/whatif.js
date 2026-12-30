/*
 * What somebody tries over the facts of a company: a form of levers, and what is sent of it. Only what was moved is
 * sent; everything else stays what the facts say, and the server says which. Nothing is worked out here.
 */

/** Digits as they are typed on any keyboard, without the marks between thousands. */
export const typed = (value) => String(value ?? '')
    .replace(/[\u0660-\u0669]/g, (digit) => String(digit.charCodeAt(0) - 0x0660)).replace(/[\u06F0-\u06F9]/g, (digit) => String(digit.charCodeAt(0) - 0x06F0))
    .replace(/\u066B/g, '.').replace(/[\s,\u066C]/g, '');

const said = (values) => Object.fromEntries(Object.entries(values ?? {}).map(([key, value]) => [key, typed(value)]).filter(([, value]) => value !== ''));
const filled = (one) => Object.keys(one).length > 0;

const emptyCase = () => ({ whole: {}, parts: {} });

/** A form in which nothing is moved yet, or what was moved in a kept one that another try begins with. */
export function formOf(told, kept = null) {
    const moved = (values) => Object.fromEntries(Object.entries(values ?? {}).filter(([, one]) => one.value !== null && one.value !== one.was && one.by !== 'usual').map(([key, one]) => [key, one.value]));
    const before = kept?.supposed?.middle ?? null;
    const known = new Set(told.parts.map(({ key }) => key));

    return {
        whole: moved(before?.whole),
        parts: [
            ...told.parts.map(({ key, name, values }) => ({ key, name, isOwn: false, now: values, values: moved(before?.parts?.[key]?.values) })),
            ...Object.entries(before?.parts ?? {}).filter(([key]) => !known.has(key)).map(([key, part]) => ({ key, name: part.name, isOwn: true, now: {}, values: moved(part.values) })),
        ],
        careful: emptyCase(), hopeful: emptyCase(), bounds: {}, by: '',
    };
}

/** Another part that the facts do not know, such as a channel nobody advertised in yet. */
export function withPart(form, name) {
    const taken = new Set(form.parts.map(({ key }) => key));
    let at = 1;
    while (taken.has(`new${at}`)) at += 1;

    return { ...form, parts: [...form.parts, { key: `new${at}`, name, isOwn: true, now: {}, values: {} }] };
}

const caseOf = ({ whole, parts }) => {
    const its = Object.fromEntries(Object.entries(parts).map(([key, values]) => [key, said(values)]).filter(([, values]) => filled(values)));

    return { ...(filled(said(whole)) ? { whole: said(whole) } : {}), ...(filled(its) ? { parts: its } : {}) };
};

/** What is sent of a form: the question's own days, and what was moved. */
export function bodyOf(form, asked) {
    const parts = form.parts.map(({ key, name, isOwn, values }) => ({ key, isOwn, name, values: said(values) })).filter(({ isOwn, values }) => isOwn || filled(values)).map(({ key, name, values }) => ({ key, name, values }));
    const bounds = Object.fromEntries(Object.entries(form.bounds).map(([key, values]) => [key, said(values)]).filter(([, values]) => filled(values)));
    const [careful, hopeful] = [caseOf(form.careful), caseOf(form.hopeful)];

    return {
        ...asked, whole: said(form.whole), ...(parts.length > 0 ? { parts } : {}), ...(filled(careful) ? { careful } : {}), ...(filled(hopeful) ? { hopeful } : {}),
        ...(filled(bounds) ? { bounds } : {}), ...(form.by.trim() === '' ? {} : { by: form.by.trim() }),
    };
}

/** The levers somebody has to fill in before anything can be worked out: those the facts do not know and nothing usual stands for. */
export const missingIn = (levers, now, values) => levers.filter((one) => one.is_needed && one.usual === null && typed(values[one.key]) === '' && (now[one.key]?.value ?? null) === null).map(({ key }) => key);

/** Those of one question can stand beside each other, two to four of them. */
export const mayCompare = (chosen, scenarios) => {
    const these = scenarios.filter(({ id }) => chosen.includes(id));

    return these.length >= 2 && these.length <= 4 && new Set(these.map(({ model }) => model)).size === 1 && these.every((one) => one.is_open);
};

const isKnown = (metric) => metric?.value !== undefined && metric?.value !== null && metric.state !== 'unavailable';

/** How many times as long as the figure that decides another one may be, or as short, to be drawn beside it. */
const SCALE = 20;

/**
 * The answer of a question as it is drawn: the figure that decides, which is the first line of the model, and every
 * line of its unit from the careful case to the hopeful one. An amount for one piece or one order beside those of all
 * would be a dot at nought, so what is far shorter or far longer than the figure that decides stays with the table. What came is laid
 * beside it where the days are over. Null where there are no cases.
 */
export function drawnOf(blocks, came = []) {
    const lines = blocks.find(({ key }) => key === 'cases')?.questions ?? [];
    if (lines.length === 0) return null;
    const [first] = lines;
    const its = came.find(({ kind }) => kind === 'table')?.rows ?? [];
    const cameOf = (key) => its.find((row) => row.key === key)?.cells ?? null;
    const isAlike = ({ values }) => isKnown(values.middle) && (values.middle.currency ?? null) === (first.values.middle?.currency ?? null);
    const alike = (first.values.middle?.currency ? lines.filter(isAlike) : [first]).filter(({ values }) => isKnown(values.middle));
    const lengthOf = (values) => Math.max(0, ...Object.values(values).filter(isKnown).map(({ value }) => Math.abs(Number(value))));
    const deciding = lengthOf(first.values);
    const isNear = (length) => length * SCALE >= deciding && length <= deciding * SCALE;
    const rows = alike.filter(({ values }, at) => at === 0 || isNear(lengthOf(values))).map(({ key, title, values }) => {
        const ends = [values.careful, values.hopeful].filter(isKnown).map(({ value }) => value).sort((one, other) => Number(one) - Number(other));

        return { key, title, low: ends[0] ?? null, middle: values.middle.value, high: ends.at(-1) ?? null, actual: isKnown(cameOf(key)?.came) ? cameOf(key).came.value : null };
    });

    return { title: first.title, ...first.values, rows, came: cameOf(first.key) };
}

/**
 * The levers in the order of the server, and the last ones put away where nobody has to say them and no fact tells them:
 * two of them are no more than two lines, so they stay. Beside an answer (`kept` are those that were tried in it) only the first,
 * those that were tried and those that have to be said stay, and all others are put away.
 */
export function foldedOf(levers, now, values, kept = null) {
    const isAside = (one) => !one.is_needed && (now[one.key]?.value ?? null) === null && now[one.key]?.state !== 'withheld';
    let from = levers.length;
    while (from > 1 && isAside(levers[from - 1])) from -= 1;
    const isFirst = (one, at) => (kept === null ? at < from : at === 0 || kept.includes(one.key));
    const rest = levers.filter((one, at) => !isFirst(one, at));

    return rest.length < 3 ? { first: levers, rest: [], isSaid: false } : { first: levers.filter(isFirst), rest, isSaid: rest.some(({ key }) => typed(values[key]) !== '') };
}

/** The last day of the figures, where all that is known is known until the same one: it is then said once. */
export function dayOfAll(nows) {
    const days = new Set(nows.flatMap((now) => Object.values(now ?? {})).filter((one) => (one?.value ?? null) !== null && one.to).map(({ to }) => to));

    return days.size === 1 ? [...days][0] : null;
}
