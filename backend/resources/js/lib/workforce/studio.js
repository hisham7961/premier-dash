/*
 * An employee as it is written down in the studio, step by step: the boxes of each step, what they open with, and
 * what is sent. The steps, their words and what is missing are the server's; here it is only said how each is asked.
 *
 * A step is asked with `fieldsOf(step, …)`, drawn by `components/workforce/studio/StepForm.vue`. What `LinesEditor`,
 * `LevelChoice` and `LookChoice` hold stands beside the boxes under the names of `BESIDE`.
 */
import { inLocale } from '../bilingual.js';
import { openWith, sendable } from '../formFields.js';

/** The terms a step holds that are no box of a form. */
export const BESIDE = { who: ['look'], duties: ['duties', 'goals'], level: ['level'], skills: ['skills', 'permissions'] };

/** Which terms are said in which step, as `Studio\\Steps` has them. */
export const TERMS_OF = {
    where: ['activities', 'brands'], duties: ['duties', 'goals'], skills: ['skills', 'sources', 'permissions'], level: ['level', 'may_begin', 'limits'],
    costs: ['budget', 'model'], rhythm: ['schedules', 'triggers'], results: ['results'], voice: ['language', 'tone', 'instructions'], training: ['training', 'review', 'escalate_to'],
};

/** The skills of the library, and those a version names that are not in it any more, by the name the server gave them. */
export const withNamed = (library, named = []) => [...library, ...named.filter(({ key }) => !library.some((one) => one.key === key)).map((one) => ({ ...one, ready: false, why: 'its_piece_is_not_there', said: null, isGone: true }))];

/** What comes on a day of the month; of a quarter it is a day of its first month. */
const ON_A_DAY = ['month', 'quarter'];

/** From this level on an employee begins work of its own, and from the second one it works on a schedule. */
export const BEGINS_FROM = 3;
/** Whether an employee in this state has terms in force, as `StaffMoves::hasTerms` says it. */
export const hasTerms = ({ state }) => ['approved', 'active', 'limited', 'suspended'].includes(state);
export const ON_A_SCHEDULE_FROM = 2;

const LIMITS = ['depth', 'children', 'attempts', 'seconds', 'pages', 'tokens'];
const AMOUNTS = ['run', 'day', 'month'];
const RISKS = ['routine', 'moderate', 'sensitive'];
const PEOPLE = ['manager', 'reviewer'];

/** A department of the office is chosen by its number and has a key as well: what a row names as its `value` counts. */
const optionsOf = (list, locale) => (list ?? []).map((one) => ({ value: one.value ?? one.key, label: inLocale(one, 'name', locale) }));

/** `u7` for somebody of the platform, `d12` for an employee: how `ChooseWho` calls them too. */
const calledIn = (place, what) => (place[`${what}_user_id`] ? `u${place[`${what}_user_id`]}` : place[`${what}_deployment_id`] ? `d${place[`${what}_deployment_id`]}` : '');
const placed = (what, said) => ({ [`${what}_user_id`]: said?.startsWith('u') ? Number(said.slice(1)) : null, [`${what}_deployment_id`]: said?.startsWith('d') ? Number(said.slice(1)) : null });

/** Whom a result goes to or who hears of difficulties: one of a few words, or a person by number. */
const orAPerson = (said) => (/^\d+$/.test(String(said)) ? Number(said) : said);

/**
 * The boxes of a step, as `lib/formFields.js` describes them.
 *
 * @param {string} step
 * @param {{word: Function, locale: string, choices: object, office?: object, held: object}} of `office` holds who and
 *   which departments there are (`{ departments, people, employees, skills }`), and what is not asked for here:
 *   `termsOnly` no place, `withoutMoney` no budget, `keepsInstructions` no instructions. `held` are the terms of the version
 */
export function fieldsOf(step, { word, locale, choices, office = {}, held = {} }) {
    const say = (key, values) => word(`fields.${key}`, values);
    const named = (list) => optionsOf(list, locale);
    const people = (office.people ?? []).map(({ id, name }) => ({ value: String(id), label: name }));
    const anybody = [...people.map(({ value, label }) => ({ value: `u${value}`, label })), ...(office.employees ?? []).map((one) => ({ value: `d${one.id}`, label: `${inLocale(one, 'name', locale)} (${say('anEmployee')})` }))];
    const more = (label) => ({ key: 'more', type: 'yes_no', label });

    switch (step) {
        case 'who': return [
            { key: 'name', type: 'both', label: say('name'), required: 'either' },
            { key: 'title', type: 'both', label: say('title'), required: 'either' },
            { key: 'about', type: 'bothLong', label: say('about') },
        ];
        case 'where': return [
            ...(office.termsOnly ? [] : [
                { key: 'department_id', type: 'choice', label: say('department'), options: named(office.departments) },
                { key: 'responsible_user_id', type: 'choice', label: say('responsible'), hint: say('responsibleHint'), options: people },
                { key: 'reviewer', type: 'choice', label: say('reviewer'), hint: say('reviewerHint'), options: anybody },
                { key: 'manager', type: 'choice', label: say('manager'), options: anybody },
            ]),
            { key: 'activities', type: 'several', label: say('activities'), hint: say('activitiesHint'), options: named(choices.activities) },
            ...(choices.brands.length > 0 ? [{ key: 'brands', type: 'several', label: say('brands'), hint: say('brandsHint'), options: named(choices.brands) }] : []),
            ...(office.termsOnly ? [] : [{ key: 'from_on', type: 'date', label: say('from') }, { key: 'until_on', type: 'date', label: say('until'), hint: say('untilHint') }]),
        ];
        case 'skills': return [{ key: 'sources', type: 'several', label: say('sources'), hint: say('sourcesHint'), options: named(choices.sources) }];
        case 'level': return [
            { key: 'at_once', type: 'number', label: mostOf(choices, 'at_once', locale), hint: say('most', { n: mostFor(choices, 'at_once') }) },
            more(say('narrower')),
            ...LIMITS.map((key) => ({ key, type: 'number', label: mostOf(choices, key, locale), hint: say('most', { n: mostFor(choices, key) }), when: ({ more: said }) => said === 'yes' })),
        ];
        case 'costs': return [
            ...(office.withoutMoney ? [] : [
                { key: 'pays', type: 'choice', label: say('pays'), hint: say('paysHint'), options: [{ value: 'no', label: say('paysNo') }, { value: 'yes', label: say('paysYes') }], placeholder: say('choose') },
                ...['month', 'day', 'run'].map((key) => ({ key, type: 'number', label: say(`budget.${key}`), when: ({ pays }) => pays === 'yes' })),
                { key: 'currency', type: 'text', label: say('currency'), when: ({ pays }) => pays === 'yes' },
            ]),
            { key: 'policy', type: 'choice', label: say('policy'), hint: say('policyHint'), options: named(choices.models), wide: true },
            ...(held.model?.allowed?.length > 0 ? [{ key: 'allowed', type: 'words', label: say('allowed') }] : []),
        ];
        case 'rhythm': return [
            {
                key: 'schedules', type: 'rows', label: say('schedules'), add: say('addSchedule'), startsEmpty: true,
                of: [
                    { key: 'key', type: 'kept' },
                    { key: 'every', type: 'choice', label: say('every'), options: named(choices.rhythms), required: true },
                    { key: 'at', type: 'text', label: say('at'), placeholder: '08:00', options: ['07:00', '08:00', '12:00', '16:00'].map((at) => ({ value: at, label: at })), required: true },
                    { key: 'weekday', type: 'choice', label: say('weekday'), options: [7, 1, 2, 3, 4, 5, 6].map((day) => ({ value: String(day), label: say(`days.${day}`) })), when: ({ every }) => every === 'week' },
                    { key: 'day', type: 'number', label: say('day'), hint: say('dayHint'), when: ({ every }) => ON_A_DAY.includes(every) },
                    { key: 'skill', type: 'choice', label: say('withSkill'), options: (held.skills ?? []).map(({ key }) => ({ value: key, label: inLocale((office.skills ?? []).find((one) => one.key === key), 'name', locale) ?? key })) },
                ],
            },
            ...(held.level < ON_A_SCHEDULE_FROM ? [] : [{ key: 'triggers', type: 'several', label: say('triggers'), hint: say('triggersHint'), options: named(choices.triggers) }]),
        ];
        case 'results': return [{
            key: 'results', type: 'rows', label: say('results'), add: say('addResult'), startsEmpty: true,
            of: [
                { key: 'kind', type: 'choice', label: say('kind'), options: named(choices.results), required: true },
                { key: 'to', type: 'choice', label: say('to'), options: [...named(choices.recipients), ...people], required: true },
            ],
        }];
        case 'voice': return [
            { key: 'language', type: 'choice', label: say('language'), options: named(choices.languages) },
            { key: 'tone', type: 'choice', label: say('tone'), options: named(choices.tones) },
            ...(office.keepsInstructions ? [] : [{ key: 'instructions', type: 'long', label: say('instructions'), hint: say('instructionsHint', { n: choices.longest_instructions }) }]),
        ];
        case 'training': return [
            ...RISKS.map((key) => ({ key, type: 'choice', label: inLocale(choices.risks.find((one) => one.key === key), 'name', locale), options: named(key === 'sensitive' ? choices.reviews.filter((one) => ['person', 'qualified'].includes(one.key)) : choices.reviews) })),
            { key: 'escalate_to', type: 'choice', label: say('escalateTo'), options: [...named(choices.recipients).filter(({ value }) => ['manager', 'responsible'].includes(value)), ...people] },
        ];
        default: return [];
    }
}

const limitOf = (choices, key) => choices.limits.find((one) => one.key === key);
const mostFor = (choices, key) => limitOf(choices, key)?.most ?? '';
const mostOf = (choices, key, locale) => inLocale(limitOf(choices, key), 'name', locale);

/**
 * What the boxes and the parts beside them open with.
 *
 * @param {{terms: object, words: object}} said a step as the server tells it
 */
export function heldIn(step, { terms = {}, words = {} }) {
    switch (step) {
        case 'who': return { name: words.name_en, name_ar: words.name_ar, title: words.title_en, title_ar: words.title_ar, about: words.about_en, about_ar: words.about_ar, look: { ...words.look } };
        case 'where': return { ...words, ...terms, responsible_user_id: words.responsible_user_id, ...Object.fromEntries(PEOPLE.map((what) => [what, calledIn(words, what)])) };
        case 'level': return { level: terms.level, may_begin: terms.may_begin, ...terms.limits, more: LIMITS.some((key) => (terms.limits?.[key] ?? null) !== null) };
        case 'costs': return { ...terms.budget, currency: terms.budget?.currency ?? 'USD', pays: AMOUNTS.some((key) => (terms.budget?.[key] ?? null) !== null) ? 'yes' : 'no', policy: terms.model?.policy, allowed: terms.model?.allowed };
        case 'rhythm': return { ...terms, schedules: (terms.schedules ?? []).map(({ on, ...one }) => ({ ...one, weekday: one.every === 'week' ? String(on) : '', day: ON_A_DAY.includes(one.every) ? String(on) : '' })) };
        case 'results': return { results: (terms.results ?? []).map(({ kind, to }) => ({ kind, to: String(to) })) };
        case 'training': return { ...terms.review, escalate_to: String(terms.escalate_to ?? '') };
        case 'skills': return { ...terms, skills: (terms.skills ?? []).map(({ key }) => key) };
        default: return { ...terms };
    }
}

/** The values a step begins with: those of its boxes, and what stands beside them. */
export const valuesOf = (step, fields, held) => ({ ...openWith(fields, held), ...Object.fromEntries([...(BESIDE[step] ?? []), ...(step === 'level' ? ['may_begin'] : [])].map((key) => [key, JSON.parse(JSON.stringify(held[key] ?? null))])) });

const whole = (said) => (said === undefined || said === null || said === '' ? null : Number(said));

/** Names for the moments of a schedule that have none, beside those there are. */
function keyed(rows) {
    const taken = new Set(rows.map(({ key }) => key).filter(Boolean));

    return rows.map((row) => {
        if (row.key) return row;
        const key = Array.from({ length: rows.length + 1 }, (_, n) => `at_${n + 1}`).find((one) => !taken.has(one));
        taken.add(key);

        return { ...row, key };
    });
}

/**
 * What is sent for a step: `{ terms, words, place }`, each only where the step has something of it.
 *
 * @param {object} held what it opened with: an amount or a limit that was emptied is sent as none
 */
export function saidIn(step, fields, values, held = {}) {
    const body = sendable(fields, values, held);

    switch (step) {
        case 'who': return { words: { name_en: body.name ?? null, name_ar: body.name_ar ?? null, title_en: body.title ?? null, title_ar: body.title_ar ?? null, about_en: body.about ?? null, about_ar: body.about_ar ?? null, ...(values.look?.cast ? { look: values.look } : {}) } };
        case 'where': return {
            ...(fields.some(({ key }) => key === 'department_id') ? { place: { department_id: whole(body.department_id), responsible_user_id: whole(body.responsible_user_id), ...placed('manager', body.manager), ...placed('reviewer', body.reviewer), from_on: body.from_on ?? null, until_on: body.until_on ?? null } } : {}),
            terms: { activities: body.activities ?? [], brands: (body.brands ?? held.brands ?? []).map(Number) },
        };
        case 'duties': return { terms: { duties: values.duties, goals: values.goals } };
        case 'skills': return { terms: { skills: values.skills.map((key) => ({ key })), permissions: values.permissions, sources: body.sources ?? [] } };
        case 'level': return { terms: {
            level: values.level, may_begin: values.level >= BEGINS_FROM ? values.may_begin ?? [] : [],
            limits: { at_once: whole(body.at_once) ?? 1, ...Object.fromEntries(LIMITS.map((key) => [key, whole(body[key])])) },
            // Below the second level nothing begins by itself, and a schedule would be refused.
            ...(values.level < ON_A_SCHEDULE_FROM ? { schedules: [], triggers: [] } : {}),
        } };
        case 'costs': return { terms: {
            ...(fields.some(({ key }) => key === 'pays') ? { budget: values.pays === 'yes' ? { ...Object.fromEntries(AMOUNTS.map((key) => [key, body[key] ?? null])), currency: (body.currency ?? '').toUpperCase() || null } : { run: null, day: null, month: null, currency: null } } : {}),
            model: { policy: body.policy ?? held.policy, allowed: (fields.some(({ key }) => key === 'allowed') ? body.allowed : held.allowed) ?? [] },
        } };
        case 'rhythm': return { terms: {
            schedules: keyed(body.schedules ?? []).map(({ key, every, at, weekday, day, skill }) => ({ key, every, at, on: every === 'week' ? whole(weekday) : ON_A_DAY.includes(every) ? whole(day) : null, skill: skill ?? null })),
            triggers: (fields.some(({ key }) => key === 'triggers') ? body.triggers : held.triggers) ?? [],
        } };
        case 'results': return { terms: { results: (body.results ?? []).map(({ kind, to }) => ({ kind, to: orAPerson(to) })) } };
        case 'voice': return { terms: { language: body.language, tone: body.tone, ...(fields.some(({ key }) => key === 'instructions') ? { instructions: body.instructions ?? null } : {}) } };
        case 'training': return { terms: { review: Object.fromEntries(RISKS.map((key) => [key, body[key]])), escalate_to: orAPerson(body.escalate_to) } };
        default: return {};
    }
}

/**
 * What a step says, in a few words, for whoever reads and does not write it.
 *
 * @param {object} said the step
 * @param {object} of `{ word, locale, choices, names, office }`, `names` the lists of the terms in words
 * @returns {string[]} nothing where nothing is said
 */
export function toldIn({ key, terms = {}, words = {} }, { word, locale, choices, names = {}, office = {} }) {
    const own = (row, what = 'name') => inLocale(row, what, locale);
    const all = (list) => (names[list] ?? []).map((one) => own(one)).filter(Boolean);
    const one = (list, value) => own((choices[list] ?? []).find((row) => String(row.key) === String(value)));
    const line = (row) => (locale === 'ar' ? row.ar ?? row.en : row.en ?? row.ar);
    const person = (id) => (office.people ?? []).find((somebody) => somebody.id === id)?.name ?? null;
    const employee = (id) => own((office.employees ?? []).find((somebody) => somebody.id === id));
    const whom = (what) => (words[`${what}_user_id`] ? person(words[`${what}_user_id`]) : employee(words[`${what}_deployment_id`]));
    const says = (label, value) => (value ? word(`told.${label}`, { value }) : null);
    const listed = (values) => values.join(locale === 'ar' ? '، ' : ', ');

    return ({
        who: () => [own({ name: words.name_en, name_ar: words.name_ar }), own({ name: words.title_en, name_ar: words.title_ar }), own({ name: words.about_en, name_ar: words.about_ar })],
        where: () => [says('department', own((office.departments ?? []).find((row) => row.value === words.department_id))), says('responsible', person(words.responsible_user_id)), says('reviewer', whom('reviewer')), says('manager', whom('manager')), says('activities', listed(all('activities'))), says('brands', listed(all('brands')))],
        duties: () => [...(terms.duties ?? []).map(line), ...(terms.goals ?? []).map((goal) => says('goal', line(goal)))],
        skills: () => [listed(all('skills')), says('permissions', listed(all('permissions'))), says('sources', listed(all('sources')))],
        level: () => [one('levels', terms.level), own((choices.levels ?? []).find((row) => row.key === terms.level), 'says'), says('mayBegin', listed(all('may_begin')))],
        costs: () => [
            ...(AMOUNTS.some((what) => (terms.budget?.[what] ?? null) !== null) ? AMOUNTS.filter((what) => (terms.budget[what] ?? null) !== null).map((what) => word(`told.budget.${what}`, { value: `${terms.budget[what]} ${terms.budget.currency}` })) : [word('told.budget.none')]),
            says('model', one('models', terms.model?.policy)),
        ],
        rhythm: () => (all('schedules').length > 0 ? all('schedules') : [word('told.noSchedule')]),
        results: () => all('results'),
        voice: () => [says('language', one('languages', terms.language)), says('tone', one('tones', terms.tone)), terms.instructions],
        training: () => [...RISKS.map((risk) => word('told.review', { what: own((choices.risks ?? []).find((row) => row.key === risk)), how: one('reviews', terms.review?.[risk]) })), says('escalateTo', one('recipients', terms.escalate_to) ?? person(terms.escalate_to))],
    }[key]?.() ?? []).filter(Boolean);
}

/** The step what is missing belongs to, by the code of the server, so that it can be opened from there. */
export const stepOf = (steps, code) => steps.find(({ missing, thoughts }) => [...missing, ...thoughts].some((one) => one.key === code))?.key ?? null;

/** Everybody of the studio's answers as `shared/WhoLine` takes them. */
export const whoIs = (employee) => (employee ? {
    id: `d${employee.id}`, being: 'ai', name: employee.name, name_ar: employee.name_ar, title: employee.title, title_ar: employee.title_ar,
    department: employee.department?.name, department_ar: employee.department?.name_ar, look: employee.look, to: `/workforce/employees/${employee.id}`,
} : null);
