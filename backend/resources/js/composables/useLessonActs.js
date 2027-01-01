/*
 * What is done with a lesson: it is written, reviewed, proposed to a second person, offered to every office, ended. It
 * can begin from a result or a decision, which it then stays tied to.
 */
import { asWritten } from '../lib/bilingual.js';
import { useDialog } from './useDialog.js';
import { useI18n } from '../i18n/index.js';
import { useWorkforceApi } from './useWorkforceView.js';

/** @param {(answer: {data: object}) => unknown} after */
export function useLessonActs(after) {
    const { t, locale } = useI18n();
    const office = useWorkforceApi();
    const dialog = useDialog(after);
    const word = (key, values) => t(`workforce.academy.lessons.act.${key}`, values);
    const nameOf = (result) => result.title ?? result.first_line ?? word('noTitle', { n: result.id });
    /** The results found by a word, each with the work it belongs to. */
    const works = new Map();

    async function search(words) {
        const { data } = await office.get('/results', { words, per_page: 10 });
        data.forEach((one) => works.set(one.id, one.order_id));

        return data.filter((one) => !one.is_closed_to_you).map((one) => ({ value: one.id, label: nameOf(one) }));
    }

    const plain = (amount) => (amount ? String(Number(amount.value)) : undefined);
    /** @param {object|null} one the lesson, or null for a new one @param {{result?: number, order?: number, decision?: number}} from */
    function write(one = null, from = {}) {
        const result = one?.result_id ?? from.result ?? null;
        if (result) works.set(result, one?.order_id ?? from.order);

        return dialog.ask({
            title: one ? word('changeTitle') : t('workforce.academy.lessons.add'), body: word('addBody'), action: word('save'), said: word('saved'), size: 'lg',
            held: {
                title: one?.title, language: one?.language ?? locale.value, recommended: one?.recommended, assumed: one?.assumed.map((said) => ({ said })), deliverable_id: result ?? '', measure: one?.measure, unit: one?.unit,
                before: plain(one?.before), forecast: plain(one?.forecast), observed: plain(one?.observed), observed_on: one?.observed_on, decided: one?.decided, decided_on: one?.decided_on, came_of_it: one?.came_of_it,
            },
            fields: [
                { key: 'title', type: 'text', label: word('title'), required: true, wide: true },
                { key: 'deliverable_id', type: 'pick', label: word('result'), hint: word('resultHint'), search, options: result ? [{ value: result, label: word('noTitle', { n: result }) }] : [] },
                { key: 'recommended', type: 'long', label: word('recommended'), required: true },
                // What it is written in is the reader's own language unless they say otherwise: asked after what the lesson says.
                { key: 'language', type: 'choice', label: word('language'), required: true, options: ['ar', 'en'].map((value) => ({ value, label: t(`workforce.academy.papers.languages.${value}`) })) },
                { key: 'assumed', type: 'rows', label: word('assumed'), add: word('assumedAdd'), startsEmpty: true, of: [{ key: 'said', type: 'text', label: word('assumedOne'), required: true, wide: true }] },
                { key: 'decided', type: 'long', label: word('decided') }, { key: 'decided_on', type: 'date', label: word('decidedOn') },
                { key: 'measure', type: 'text', label: word('measure'), hint: word('measureHint') }, { key: 'unit', type: 'text', label: word('unit'), hint: word('unitHint') },
                { key: 'before', type: 'number', label: word('before') }, { key: 'forecast', type: 'number', label: word('forecast') },
                { key: 'observed', type: 'number', label: word('observed') }, { key: 'observed_on', type: 'date', label: word('observedOn') },
                { key: 'came_of_it', type: 'long', label: word('cameOfIt') },
            ],
            send: ({ assumed, ...said }) => {
                const body = {
                    ...said, assumed: (assumed ?? []).map((row) => row.said), order_id: said.deliverable_id ? works.get(Number(said.deliverable_id)) ?? null : one?.order_id ?? null,
                    decision_id: one?.decision_id ?? from.decision ?? null,
                };

                return one ? office.put(`/academy/lessons/${one.id}`, { ...body, lock_version: one.lock_version }) : office.post('/academy/lessons', body);
            },
        });
    }

    const act = (one, name) => (body) => office.post(`/academy/lessons/${one.id}/act`, { act: name, lock_version: one.lock_version, ...body });
    const forms = {
        review: (one, causes) => ({
            title: word('reviewTitle'), body: word('reviewBody'), action: word('review'), said: word('reviewed'), size: 'lg', held: { cause: one.cause?.key, cause_note: one.cause_note, better: one.better },
            fields: [
                // How sure one is decides what may be learned: it is answered from what stands there, and not out of a closed list.
                { key: 'cause', type: 'choice', cards: true, label: word('cause'), required: true, options: causes }, { key: 'cause_note', type: 'long', label: word('causeNote') }, { key: 'better', type: 'long', label: word('better'), required: true },
            ],
        }),
        propose: () => ({ title: word('proposeTitle'), body: word('proposeBody'), action: word('propose'), said: word('proposed'), fields: [{ key: 'note', type: 'long', label: word('note') }] }),
        end: () => ({ title: word('endTitle'), body: word('endBody'), action: word('end'), said: word('ended'), danger: true, fields: [{ key: 'note', type: 'long', label: word('endNote'), required: true }] }),
        offer_to_all: (one) => ({
            title: word('offerTitle'), body: word('offerBody'), action: word('offer'), said: word('offered'), size: 'lg',
            fields: [{ key: 'title', type: 'both', label: word('offerName'), required: true }, { key: 'text', type: 'bothLong', label: word('offerText'), required: true }],
            send: ({ title, title_ar: titleAr, text, text_ar: textAr }) => act(one, 'offer_to_all')({ title_en: title, title_ar: titleAr, text_en: text, text_ar: textAr }),
        }),
    };

    return { dialog, write, act: (name, one, causes = []) => dialog.ask({ about: asWritten(one.title), send: act(one, name), ...forms[name](one, causes) }) };
}
