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
