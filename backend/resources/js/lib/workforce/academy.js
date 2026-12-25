/*
 * How the academy of an office is told: a mark for each state of the server, whose word comes with the answer, and
 * where an employee stands by what it passed. Nothing here judges a trial.
 */
import { inLocale } from '../bilingual.js';

const [good, waits, bad, busy, quiet] = ['positive', 'warning', 'danger', 'info', 'neutral'];

const MARKS = {
    verdict: {
        passed: [good, 'check'], passed_in_part: [waits, 'sliders'], not_passed: [bad, 'close'], asked: [quiet, 'pending'], running: [busy, 'running'],
        // What was not run did neither pass nor fail.
        not_run: [quiet, 'unknown'], some_were_right: [good, 'check'], some_were_not_right: [waits, 'alert'],
    },
    answer: { right: [good, 'check'], wrong: [bad, 'close'], not_run: [quiet, 'unknown'] },
    state: { draft: [quiet, 'free'], read: [busy, 'audit'], approved: [good, 'check'], coming: [quiet, 'pending'], ran_out: [waits, 'alert'], ended: [quiet, 'close'] },
    feedback: { open: [waits, 'pending'], accepted: [good, 'check'], rejected: [quiet, 'close'] },
    said: { useful: [good, 'check'], not_useful: [waits, 'alert'], wrong: [bad, 'close'], incomplete: [waits, 'alert'] },
    lesson: { draft: [quiet, 'free'], reviewed: [busy, 'audit'], proposed: [waits, 'pending'], adopted: [good, 'check'], refused: [bad, 'close'], ended: [quiet, 'close'] },
};

/** A state of the server as `StateMark` takes it: `<StateMark :told="markOf('verdict', trial.verdict)" />`. */
export function markOf(of, said) {
    const [tone, icon] = MARKS[of][said?.key] ?? [quiet, 'unknown'];

    return { tone, icon, en: said?.en ?? '', ar: said?.ar ?? '' };
}

export const isUnderWay = (trial) => ['asked', 'running'].includes(trial?.state.key);

/** Where somebody stands by the last trial of all its exercises: `shown`, `partly` or `notYet`. */
export function standsBy({ trial }) {
    if (!trial || trial.state.key !== 'ended' || trial.ran_out) return 'notYet';

    return trial.passed ? 'shown' : trial.covers.length > 0 ? 'partly' : 'notYet';
}

/** For whom a paper, an exercise or a curriculum is, in words; null where it is for everybody. */
export const forWhom = ({ department, role, employee }, locale) => inLocale(department, 'name', locale) ?? role?.name[locale] ?? inLocale(employee, 'name', locale);

/** The body of whose something is. `whose` is a word of the form and none of the server's. */
export function whoseOf({ whose, ...body }) {
    const keys = { department: 'department_id', role: 'role', employee: 'deployment_id' };

    // What was chosen before another kind of reader was, is not sent.
    return { ...Object.fromEntries(Object.entries(body).filter(([key]) => !Object.values(keys).includes(key) || key === keys[whose])) };
}

/** What `whoseOf` is asked with again when a form opens over something that is there. */
export const whoseIs = ({ department, role, employee }) => ({
    whose: department ? 'department' : role ? 'role' : employee ? 'employee' : 'all', department_id: department?.id ?? '', role: role?.key ?? '', deployment_id: employee?.id ?? '',
});

const LAST = { from: '@last.from', to: '@last.to' };
const BEFORE = { from: '@before.from', to: '@before.to' };

/** What an exercise asks its skill with, out of the boxes of the form. A month moves with the calendar, as the books do. */
export function inputFrom(body, asks, held = {}) {
    const input = {};

    for (const { key, type } of asks) {
        const said = body[`asks_${key}`];
        if (said === undefined || said === null || said === '') continue;
        if (type === 'month') Object.assign(input, said === 'last' ? LAST : said === 'before' ? BEFORE : { from: held.from, to: held.to });
        else input[key] = type === 'number' ? Number(said) : said;
    }

    return input;
}

/** The boxes a kept exercise opens with. */
export const boxesFrom = (input, asks) => Object.fromEntries(asks.filter(({ key }) => input[key] !== undefined).map(({ key, type }) => [
    `asks_${key}`, type !== 'month' ? String(input[key]) : input.from === LAST.from ? 'last' : input.from === BEFORE.from ? 'before' : 'asIs',
]));

/** Whether an amount is above or below nothing, for the sign beside its word. */
export const signOf = (value) => Math.sign(Number(value));

/** An amount of a lesson without the noughts nobody wrote: `950.500000` in KWD is `950.500`. */
export function amountOf(one) {
    if (!one) return null;
    const [whole, rest = ''] = String(one.value).split('.');
    const kept = rest.replace(/0+$/, '');
    const least = ['KWD', 'BHD', 'OMR'].includes(one.unit) ? 3 : /^[A-Z]{3}$/.test(one.unit ?? '') ? 2 : 0;
    const digits = kept.padEnd(least, '0');
    const [sign, plain] = whole.startsWith('-') ? ['−', whole.slice(1)] : ['', whole];

    return `${sign}${plain.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${digits ? `.${digits}` : ''}${one.unit ? ` ${one.unit}` : ''}`;
}
