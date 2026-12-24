/*
 * What somebody makes of a brief, on its own page, on the page of the day and in the meeting: a task or a
 * question for the people who decide, and a file of it among their reports.
 *
 *     const work = useBriefWork(() => brief);
 *     <UiButton @click="work.followUp(fact)" /> <LegalDialog :dialog="work.dialog" />
 */
import { computed } from 'vue';
import { DECISIONS } from '../lib/strategy/office.js';
import { exportsApi } from '../api/endpoints.js';
import { sentenceOf } from '../lib/strategy/words.js';
import { useAuthStore } from '../stores/auth.js';
import { useDialog } from './useDialog.js';
import { useDownload } from './useDownload.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

export function useBriefWork(brief) {
    const { t, locale } = useI18n();
    const auth = useAuthStore();
    const center = useStrategyApi();
    const dialog = useDialog();
    const { fetching, download } = useDownload();
    const word = (key, values) => t(`strategy.office.acts.${key}`, values);
    const at = (path) => `/office/briefs/${brief().id}${path}`;

    const mayFollowUp = computed(() => auth.can('strategy.prepare'));
    const mayTakeAlong = computed(() => auth.can('strategy.export') && auth.can('reports.export'));

    /** @param {object|null} fact the point it comes out of, or null for the brief as a whole */
    const followUp = (fact = null) => dialog.ask(async () => {
        const { data: people } = await center.get('/office/people');
        const said = fact ? sentenceOf(fact.said, locale.value) : null;
        const isTask = ({ how }) => how === 'task';
        const isDecision = ({ how }) => how === 'decision';

        return {
            title: word('followUpTitle'),
            body: said,
            action: word('send'),
            said: word('sent'),
            fields: [
                { key: 'how', type: 'choice', label: word('how'), required: true, wide: true, options: ['task', 'decision'].map((value) => ({ value, label: word(value) })) },
                { key: 'title', type: 'text', label: word('what'), required: true, wide: true, when: isTask },
                { key: 'detail', type: 'long', label: word('detail'), wide: true, when: isTask },
                { key: 'for', type: 'choice', label: word('for'), when: isTask, placeholder: word('forAnybody'), options: people.map(({ id, name }) => ({ value: id, label: name })) },
                { key: 'target_on', type: 'date', label: word('until'), when: isTask },
                ...(fact ? [] : [{ key: 'question', type: 'long', label: word('question'), required: true, wide: true, when: isDecision }]),
                { key: 'kind', type: 'choice', label: word('about'), required: true, when: isDecision, options: DECISIONS.map((value) => ({ value, label: word(`kinds.${value}`) })) },
                { key: 'decide_by', type: 'date', label: word('decideBy'), when: isDecision },
            ],
            send: ({ how, ...body }) => (how === 'task'
                ? center.post(at('/tasks'), { ...body, detail: [said, body.detail].filter(Boolean).join('\n\n') || undefined })
                : center.post(at('/decisions'), { ...body, ...(fact ? { fact: fact.key } : {}) })),
        };
    }, fact?.key ?? 'whole');

    /** The brief as one of the reader's reports. `made` hears of it before it is fetched. */
    const takeAlong = (format, made = () => {}) => download(async () => {
        const { data } = await center.post(at('/report'), { format });
        await made(data);

        return exportsApi.download(data.download_url.split('/').at(-1));
    }, `${sentenceOf(brief().title, locale.value)}.${format}`, format);

    return { dialog, mayFollowUp, mayTakeAlong, followUp, takeAlong, fetching };
}
