/* What the two pages of technology share: words, days, what is offered to choose from, and how a proposal and its answer are told. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { asWritten } from '../bilingual.js';
import { formatDate } from '../format.js';
import { sentenceOf } from '../strategy/words.js';
import { rowsApart, toldApart } from './ofOneName.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { holds: 'positive', proposed: 'warning' };
const SHOWS = /^(change|run|release|feature)[\s:]+(\S.*)$/i;

/** `release v2.0` as the server keeps it, or null for what names no kind. */
export const shownBy = (typed) => {
    const [, kind, which] = SHOWS.exec(typed.trim()) ?? [];

    return kind ? `${kind.toLowerCase()}:${which.trim()}` : null;
};

/** In three heaps: what waits, what holds, and what no longer does. */
export const inHeaps = (rows) => ['proposed', 'holds', 'over'].map((key) => ({ key, rows: rows.filter(({ one }) => (key === 'over' ? !['proposed', 'holds'].includes(one.state.value) : one.state.value === key)) })).filter(({ rows: some }) => some.length > 0);

export function useTechnologyWords() {
    const { t, locale } = useI18n();
    const route = useRoute();
    const word = (key, values) => t(`enterprise.tech.${key}`, values);
    const say = (one) => sentenceOf(one, locale.value);
    const day = (value) => formatDate(value, locale.value);

    return {
        t, word, say, day,
        entity: computed(() => (route.query.entity ? { entity: route.query.entity } : {})),
        named: (list) => { const nameOf = toldApart(list, t, locale.value); return (list ?? []).map(({ value, title }) => ({ value, label: typeof title === 'string' ? nameOf(value, title) : say(title) })); },
        /** Rows about a project, with those of one name told apart. */
        ofProjects: (rows, projects) => rowsApart(rows ?? [], 'project', projects, t, locale.value),
        toneOf: (one) => TONES[one.state.value] ?? 'neutral',
        /** Who proposed it and who answered, on one line. */
        signed: (one) => [word('proposedBy', { name: asWritten(one.proposed_by), day: day(one.proposed_at) }), one.decided_by ? word('decidedBy', { name: asWritten(one.decided_by), day: day(one.decided_at) }) : null].filter(Boolean).join('. '),
        shownAs: (key) => { const [kind, ...which] = key.split(':'); return `${word(`kinds.${kind}`)} ${which.join(':')}`; },
    };
}
