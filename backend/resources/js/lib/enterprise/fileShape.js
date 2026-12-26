/*
 * What the columns of a table mean, between the form a person sees and the shape the server keeps
 * (`Connect\Files\Shapes\Shape`). The person says it column by column; the shape names a column for each field.
 *
 * A meaning is one text: `key`, a field (`booked_on`), one side of an amount (`amount:in`, `amount:out`), or a field of a
 * part of the thing (`part:2:amount`, the third part the kind of table knows).
 */
const list = (from) => (Array.isArray(from) ? from : [from]).filter(Boolean);
const isFixedBy = (columns, fixed) => Object.entries(fixed ?? {}).every(([field, is]) => columns[field]?.is === is);

/** @returns the form of a proposal, or of the shape a table was read by before */
export function openShape(kind, proposal) {
    const form = { means: {}, words: {}, others: {}, always: {}, asked: [], days: proposal?.days ?? null, amounts: proposal?.amounts ?? null, currency: proposal?.currency ?? '', zone: proposal?.zone ?? null };
    const read = (columns, before) => {
        for (const [field, told] of Object.entries(columns ?? {})) {
            const meaning = `${before}${field}`;
            list(told.from).forEach((column) => { form.means[column] ??= []; form.means[column].push(meaning); });
            if (told.in) (form.means[told.in] ??= []).push(`${meaning}:in`);
            if (told.out) (form.means[told.out] ??= []).push(`${meaning}:out`);
            if (told.words && !Array.isArray(told.words)) form.words[meaning] = { ...told.words };
            if (told.else) form.others[meaning] = told.else;
            if ('is' in told && before === '') form.always[field] = told.is;
            if (told.asked) form.asked.push(field);
        }
    };

    list(proposal?.key?.from).forEach((column) => { (form.means[column] ??= []).push('key'); });
    if (proposal?.key?.asked) form.asked.push('key');
    read(proposal?.columns, '');
    (proposal?.children ?? []).forEach((child) => {
        const at = kind.parts.findIndex((part) => part.dataset === child.dataset && isFixedBy(child.columns, part.fixed));
        if (at >= 0) read(child.columns, `part:${at}:`);
    });

    return form;
}

/** @returns the shape a form says, beside what the server found of the table (`headings`, `headings_at`, `sheet`, …) */
export function writeShape(kind, proposal, form) {
    const columns = {};
    const parts = new Map();
    const key = [];

    const place = (meaning) => {
        const [, at, field] = /^part:(\d+):(\w+)$/.exec(meaning) ?? [];
        if (at === undefined) return [columns, meaning];
        if (!parts.has(Number(at))) parts.set(Number(at), Object.fromEntries(Object.entries(kind.parts[at].fixed ?? {}).map(([name, is]) => [name, { is }])));

        return [parts.get(Number(at)), field];
    };

    for (const heading of proposal.headings) {
        for (const meaning of form.means[heading] ?? []) {
            const side = /^(\w+):(in|out)$/.exec(meaning);

            if (meaning === 'key') {
                key.push(heading);
            } else if (side) {
                columns[side[1]] = { ...columns[side[1]], [side[2]]: heading };
            } else {
                const [into, field] = place(meaning);
                const words = form.words[meaning];
                into[field] = {
                    from: [...(into[field]?.from ?? []), heading],
                    ...(words && Object.keys(words).length > 0 ? { words } : {}),
                    ...(form.others[meaning] ? { else: form.others[meaning] } : {}),
                };
            }
        }
    }

    for (const [field, is] of Object.entries(form.always)) if (!columns[field] && is !== '' && is !== null) columns[field] = { is };
    for (const field of form.asked) if (field !== 'key' && !columns[field]) columns[field] = { asked: true };
    const children = [...parts].sort(([one], [other]) => one - other).map(([at, its]) => ({ dataset: kind.parts[at].dataset, columns: its }));
    for (const [field, of] of Object.entries(kind.sums ?? {})) {
        const [dataset, name] = of.split('.');
        if (!columns[field] && children.some((child) => child.dataset === dataset && child.columns[name])) columns[field] = { sum: of };
    }

    return {
        dataset: kind.dataset, headings: proposal.headings, columns, children, key: key.length > 0 ? { from: key } : (form.asked.includes('key') ? { asked: true } : null),
        days: form.days, amounts: form.amounts, currency: form.currency || null, zone: form.zone, headings_at: proposal.headings_at ?? null, sheet: proposal.sheet ?? null, letters: proposal.letters ?? null,
    };
}

/** What a column can mean for a kind of table: `[{ value, name, name_ar, of }]`, `of` the part it belongs to or null. */
export function meaningsOf(kind) {
    const own = kind.fields.filter(({ key }) => !key.includes('.'));
    const amount = kind.dataset === 'movements' ? own.find(({ key }) => key === 'amount') : null;

    return [
        { value: 'key', of: null, field: null },
        ...own.map((field) => ({ value: field.key, of: null, field })),
        ...(amount ? ['in', 'out'].map((side) => ({ value: `amount:${side}`, of: null, side, field: amount })) : []),
        ...kind.parts.flatMap((part, at) => kind.fields.filter(({ key }) => key.startsWith(`${part.dataset}.`)).map((field) => {
            const name = field.key.split('.')[1];

            return part.fixed && name in part.fixed ? null : { value: `part:${at}:${name}`, of: part, field };
        }).filter(Boolean)),
    ];
}

/** The field a meaning is about, as the kind of table describes it. */
export const fieldOf = (kind, meaning) => meaningsOf(kind).find(({ value }) => value === meaning)?.field ?? null;

/** The words of a column that nobody has explained yet, and those that were: what stands in the first lines and what is known. */
export function wordsIn(column, table, known) {
    const at = table.headings.indexOf(column);
    const there = table.rows.map((row) => String(row[at] ?? '').trim()).filter(Boolean);

    return [...new Set([...Object.keys(known ?? {}), ...there])].slice(0, 60);
}
