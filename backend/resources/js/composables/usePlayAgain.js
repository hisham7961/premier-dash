/*
 * Events played again: the server first says what would come of it, and the form opens with that. Who, why and what came
 * of it stays with each event. Where nothing would happen, that is told and nothing is asked.
 */
import { aboutOf, say } from '../lib/enterprise/hub.js';
import { inOneLine } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

export function usePlayAgain(after) {
    const { t, tn, locale } = useI18n();
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const word = (key) => t(`enterprise.hub.${key}`);

    /** @param {{id: number, type: object, about: object|null, about_key: string|null}[]} events @param {{code: string}[]} hearers */
    async function play(events, hearers) {
        const ids = events.map(({ id }) => id);

        await dialog.ask(async () => {
            const { data } = await api.post('/events/foresee', { events: ids });
            const title = tn('enterprise.hub.againTitle', ids.length);
            // One event is named under the title; of several the list says which are chosen.
            const about = events.length === 1 && events[0].type ? inOneLine([say(events[0].type, locale.value), aboutOf(events[0], locale.value)], locale.value) : null;
            // Each effect that would come of it by who has it, and only those are offered.
            const can = hearers.filter(({ code }) => data.each.some(({ hearer, what }) => hearer.code === code && ['heard_again', 'heard_first'].includes(what.code)));
            if (data.happens === 0) return { title, about, tells: [word('foreseenNone')] };

            return {
                title, about, action: word('again'), said: word('againDone'), body: `${tn('enterprise.hub.foreseen', data.happens)} ${word('foreseenNote')}`, held: { hearer: '' },
                fields: [
                    ...(can.length > 1 ? [{ key: 'hearer', type: 'choice', label: word('who'), placeholder: word('all'), options: can.map((one) => ({ value: one.code, label: say(one, locale.value) })) }] : []),
                    { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
                ],
                send: ({ hearer, why }) => api.post('/events/again', { events: ids, why, hearer: hearer || null }),
            };
        }, 'again');
    }

    return { dialog, play };
}
