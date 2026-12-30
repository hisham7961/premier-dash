/* What a person does about one improvement: every act is a form over what they read, and is judged by the server. */
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useWorth } from './useWorth.js';

/** The kinds of record a person names by hand. A task and a decision come of what is done here. */
const RECORDS = ['case', 'leak', 'incident', 'opportunity', 'project', 'hypothesis', 'scenario'];
const OPTIONS = [0, 1, 2, 3, 4, 5];

/**
 * @param {import('vue').Ref<object>} one the improvement as it was read
 * @param {() => void} after
 */
export function useImprovementActs(one, after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.assure.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const worth = useWorth();
    const at = (what) => `/improvements/${one.value.id}/${what}`;
    const choices = async () => (await api.get('/improvements/choices')).data;
    const people = (some) => some.map(({ id, name }) => ({ value: id, label: name }));
    const others = (some) => some.filter(({ id }) => id !== one.value.id).map(({ id, title }) => ({ value: id, label: sentenceOf(title, locale.value) }));
    const pick = (keys, from) => keys.map((value) => ({ value, label: word(`${from}.${value}`) }));
    const value = (kind) => one.value.values.find((its) => its.kind === kind && its.version);
    const latest = (...kinds) => kinds.map(value).find(Boolean);
    const long = (key, label, more = {}) => ({ key, type: 'long', label, required: true, wide: true, ...more });

    /** @param {string} act its name, which is also the one of its words */
    const form = (act, to, spec, shape = (body) => body) => ({ title: word(`acts.${act}`), about: sentenceOf(one.value.title, locale.value), action: word(`acts.${act}`), body: word(`means.${spec.means ?? act}`), ...spec, send: (body) => api.post(at(to), { lock_version: one.value.lock_version, ...worth.sent(shape(body)) }) });

    const acts = {
        find: () => form('find', 'found', { held: { found: one.value.found ?? '' }, fields: [long('found', word('found'))] }),
        look_into: async () => form('look_into', 'look', { fields: [{ key: 'person', type: 'choice', label: word('person'), required: true, options: people((await choices()).people) }, { key: 'until', type: 'date', label: word('until') }, long('what', word('what'))] }),
        judge_by: async () => {
            const { figures } = await choices();

            return form('judge_by', 'judged-by', {
                held: { from: one.value.from_day, to: one.value.until_day, better: 'less' },
                fields: [{ key: 'metric', type: 'choice', label: word('figure'), required: true, wide: true, options: figures.map(({ key, name }) => ({ value: key, label: sentenceOf(name, locale.value) })) }, { key: 'better', type: 'choice', label: word('better'), required: true, options: [{ value: 'more', label: word('more') }, { value: 'less', label: word('less') }] }, { key: 'from', type: 'date', label: word('fromDay'), required: true }, { key: 'to', type: 'date', label: word('untilDay'), required: true }],
            }, ({ better, ...body }) => ({ ...body, higher_is_better: better === 'more' }));
        },
        recommend: () => {
            const its = one.value.options ?? [];
            const names = (values) => OPTIONS.filter((n) => values[`name${n}`]).map((n) => ({ value: String(n), label: values[`name${n}`] }));

            return form('recommend', 'recommend', {
                held: { ...Object.fromEntries(its.flatMap((each, n) => [[`name${n}`, each.name], [`says${n}`, each.says]])), recommended: String(one.value.recommended ?? 0), ...worth.held(value('estimated'), one.value.currency) },
                fields: [
                    ...OPTIONS.flatMap((n) => [{ key: `name${n}`, type: 'text', label: word('option', { n: n + 1 }), required: n === 0, when: (values) => n === 0 || Boolean(values[`name${n - 1}`]) }, { key: `says${n}`, type: 'text', label: word('optionSays'), required: true, when: (values) => n === 0 || Boolean(values[`name${n}`]) }]),
                    { key: 'recommended', type: 'choice', label: word('whichOne'), required: true, wide: true, options: names }, ...worth.fields(one.value.currency),
                ],
            }, (body) => {
                const given = OPTIONS.filter((n) => body[`name${n}`]);
                const rest = Object.fromEntries(Object.entries(body).filter(([key]) => key.startsWith('worth.')));

                return { ...rest, options: given.map((n) => ({ name: body[`name${n}`], says: body[`says${n}`] })), recommended: given.indexOf(Number(body.recommended)) };
            });
        },
        link: () => form('link', 'links', { body: null, fields: [{ key: 'kind', type: 'choice', label: word('record'), required: true, options: pick(RECORDS, 'links') }, { key: 'id', type: 'number', label: word('recordNumber'), hint: word('recordHint'), required: true }] }),
        hand: async () => form('hand', 'hand', { body: null, held: { person: one.value.owner?.id ?? '' }, fields: [{ key: 'person', type: 'choice', label: word('leads'), required: true, options: people((await choices()).people) }] }, (body) => ({ ...body, as: 'leads' })),
        ask: () => form('ask', 'ask', { fields: [] }, () => ({ where: 'approvals' })),
        to_board: () => form('to_board', 'ask', { fields: [] }, () => ({ where: 'board' })),
        ask_no_more: () => form('ask_no_more', 'ask-no-more', { fields: [] }),
        assign: async () => form('assign', 'hand', { held: { person: one.value.assignee?.id ?? '' }, fields: [{ key: 'person', type: 'choice', label: word('person'), required: true, options: people((await choices()).people) }, { key: 'until', type: 'date', label: word('until') }] }, (body) => ({ ...body, as: 'does' })),
        carry_out: () => form('carry_out', 'carried-out', { held: worth.held(value('approved'), one.value.currency), fields: [{ key: 'on', type: 'date', label: word('on'), required: true }, { key: 'look_on', type: 'date', label: word('lookOnField'), required: true }, long('says', word('says')), ...worth.fields(one.value.currency)] }),
        measure: () => {
            const isSaid = ({ by }) => by === 'person';

            return form('measure', 'measure', {
                held: { by: one.value.measure || one.value.kind === 'leak' ? 'platform' : 'person', from_day: one.value.done_on, ...worth.held(null, one.value.currency) },
                fields: [
                    { key: 'by', type: 'choice', label: word('by'), required: true, wide: true, options: [{ value: 'platform', label: word('byPlatform') }, { value: 'person', label: word('byPerson') }] },
                    { key: 'from_day', type: 'date', label: word('fromDay'), required: true, when: isSaid }, { key: 'until_day', type: 'date', label: word('untilDay'), required: true, when: isSaid }, ...worth.fields(one.value.currency, isSaid),
                    long('worth.note', word('note'), { when: isSaid }), long('worth.beside', word('beside'), { when: isSaid }),
                ],
            }, (body) => (body.by === 'platform' ? { by: 'platform' } : body));
        },
        verify: () => form('verify', 'verify', { held: worth.held(latest('measured'), one.value.currency), fields: [...worth.fields(one.value.currency), long('worth.note', word('note')), long('worth.beside', word('beside'), { required: !value('measured')?.beside })] }),
        say_overlap: async () => {
            const options = others((await choices()).others);

            return form('say_overlap', 'overlap', { means: 'overlap', fields: [
                { key: 'with', type: 'choice', label: word('other'), required: true, wide: true, options }, { key: 'is', type: 'choice', label: word('compares'), required: true, options: [{ value: 'shared', label: word('isShared') }, { value: 'apart', label: word('isApart') }] },
                { key: 'share', type: 'percent', label: word('share'), hint: word('shareHint'), required: true, when: ({ is }) => is === 'shared' }, long('why', word('why')),
            ] });
        },
        join: async () => form('join', 'overlap', { danger: true, fields: [{ key: 'with', type: 'choice', label: word('other'), required: true, wide: true, options: others((await choices()).others) }] }, (body) => ({ ...body, is: 'one' })),
        write_lesson: () => form('write_lesson', 'lesson', { held: { text: one.value.lesson?.text ?? '' }, fields: [long('text', word('lessonField'))] }, (body) => ({ ...body, language: locale.value === 'ar' ? 'ar' : 'en' })),
        read_lesson: () => form('read_lesson', 'lesson/read', { fields: [{ key: 'verdict', type: 'choice', label: word('verdict'), required: true, wide: true, options: [{ value: 'yes', label: word('yes') }, { value: 'no', label: word('no') }] }] }, ({ verdict }) => ({ is_yes: verdict === 'yes' })),
        drop: () => form('drop', 'drop', { danger: true, fields: [long('why', word('why'))] }),
    };

    return { dialog, act: (name) => dialog.ask(acts[name], name) };
}
