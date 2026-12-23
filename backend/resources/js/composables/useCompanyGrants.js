/*
 * What somebody was given for named companies, as lines of a list, and the form that takes one back.
 *
 * It reads the same on a person's own permissions and on the page of who closes each company's books.
 */
import { admin as api } from '../api/endpoints.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatDate, formatList } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const TONES = { counts: 'positive', begins_later: 'info' };

/** Whether it no longer counts, and never will again. */
export const isOver = ({ state }) => ['ran_out', 'taken_back'].includes(state);

export function useCompanyGrants() {
    const { t, locale } = useI18n();
    const word = (key, slots) => t(`legal.closing.people.${key}`, slots);
    const day = (value) => formatDate(value, locale.value);
    const called = (permission) => asWritten(inLocale(permission, 'label', locale.value));

    function howItEnded({ state, ended }) {
        if (!ended) return null;

        return state === 'taken_back' && ended.by
            ? word('endedBy', { name: asWritten(ended.by), date: day(ended.at) })
            : word('ranOut', { date: day(ended.at) });
    }

    /** @param {?string} whose the name of who holds it, where the list is of more than one person */
    function rowOf(grant, whose = null) {
        const what = word('what', { what: called(grant.permission), company: asWritten(grant.company.name) });

        return {
            key: grant.id,
            grant,
            name: whose ?? what,
            about: [
                whose !== null && what,
                grant.until ? word('days', { from: day(grant.from), until: day(grant.until) }) : word('noEnd', { from: day(grant.from) }),
                word('by', { name: asWritten(grant.given_by), date: day(grant.given_at) }),
                !isOver(grant) && grant.needs.length > 0 && word('inert', { what: formatList(grant.needs.map(called), locale.value) }),
                howItEnded(grant),
                inLocale(grant.ended, 'reason', locale.value),
            ],
            quote: grant.purpose,
            state: word(`state.${grant.state}`),
            tone: TONES[grant.state] ?? 'neutral',
        };
    }

    /** @param {{id: number, name: string}} person who holds it */
    const takeBack = (grant, person) => ({
        title: word('takeBack'),
        action: word('takeBack'),
        body: word('takeBackBody', { name: asWritten(person.name), company: asWritten(grant.company.name) }),
        danger: true,
        fields: [{ key: 'reason', type: 'long', label: word('why'), required: true }],
        send: ({ reason }) => api.takeBackForCompany(person.id, grant.id, reason),
    });

    return { rowOf, takeBack };
}
