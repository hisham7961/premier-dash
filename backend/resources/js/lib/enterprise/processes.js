/* What the page of processes and its pieces share: words, who said what, and how a process is drawn from what was agreed on it. */
import { WHOLE } from './agreedWork.js';
import { amidLine } from '../bilingual.js';
import { formatDate } from '../format.js';
import { sentenceOf } from '../strategy/words.js';
import { useI18n } from '../../i18n/index.js';

/** The lines the server puts an agreement into. */
const LINES = ['steps', 'begins_with', 'ends_with', 'may_be_left_out', 'agreed_times', 'waiting_or_work', 'teams', 'costs_a_month'];

export function useProcessWords() {
    const { t, tn, locale } = useI18n();
    const word = (key, values) => t(`enterprise.ops.${key}`, values);
    const say = (one) => sentenceOf(one, locale.value);
    const day = (at) => formatDate(at, locale.value);

    return {
        t, tn, word, say, day, locale,
        lineNamed: (label) => (LINES.includes(label) ? word(`lines.${label}`) : label),
        signedAs({ proposed_by: by, proposed_at: at, approved_by: also, approved_at: since }) {
            return also ? word('byBoth', { by: by ?? word('somebody'), also, day: day(since) }) : word('proposedBy', { by: by ?? word('somebody'), day: day(at) });
        },
        /**
         * The steps, what passes between them and the agreed times, as `AgreedWay` draws them. Without an agreement they are the steps its
         * cases show, and nothing is said of what may pass.
         */
        drawnFrom(process, version) {
            const its = version?.definition ?? {};
            const names = new Map(process.steps.map(({ key, title }) => [key, say(title)]));
            const keys = (its.steps?.length > 0 ? its.steps : process.steps.map(({ key }) => key));
            const ends = (its.ends ?? []).flat();
            const roles = (key) => ['starts', 'ends', 'exits', 'fails', 'optional'].filter((role) => (role === 'ends' ? ends : its[role] ?? []).includes(key));
            const LOOKS = { starts: 'edge', ends: 'edge', exits: 'over', fails: 'over', optional: 'left' };
            const hours = ({ hours: n, in: by }) => [tn('enterprise.ground.unit.hours', Number(n), { n }), by === 'working_hours' ? amidLine(word('agree.by.working_hours')) : null].filter(Boolean).join(' ');
            const at = (key) => keys.indexOf(key);

            return {
                steps: keys.map((key) => { const [role] = roles(key); return { key, name: names.get(key) ?? key, look: LOOKS[role] ?? 'usual', says: role ? word(`roles.${role}`) : null }; }),
                between: keys.slice(0, -1).map((key, n) => its.is?.[`${key}>${keys[n + 1]}`] ?? null),
                times: (its.agreed ?? []).map((one, n) => ({ key: n, from: one.from === WHOLE ? 0 : at(one.from), to: one.from === WHOLE || one.to === WHOLE ? keys.length - 1 : at(one.to), says: hours(one) }))
                    .filter(({ from, to }) => from >= 0 && to >= 0).sort((a, b) => Math.abs(a.to - a.from) - Math.abs(b.to - b.from)),
            };
        },
    };
}
