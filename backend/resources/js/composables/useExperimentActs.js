/* The steps of an experiment, each a form that says what it does. Nothing of it reaches a platform. */
import { MEASURES, CONTROLS } from '../lib/enterprise/experiments.js';
import { today } from '../lib/legalRisk.js';
import { useDialog } from './useDialog.js';
import { useEnterpriseApi } from './useEnterpriseView.js';
import { useI18n } from '../i18n/index.js';

export function useExperimentActs(after) {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.marketing.${key}`, values);
    const api = useEnterpriseApi();
    const dialog = useDialog(after);
    const held = (one) => ({ ...one, left_out_percent: one.left_out_percent ?? '', place: one.place ?? '' });
    const isLeftOut = ({ control }) => control === 'chosen' || control === 'chance';
    /* In the order it is thought: what to know, what is changed, what would show it, who is left out, and only then when and where. */
    const plan = () => [
        { key: 'question', type: 'long', label: word('question'), required: true, wide: true },
        { key: 'title', type: 'text', label: word('title'), required: true, wide: true },
        { key: 'changed', type: 'long', label: word('changed'), required: true, wide: true },
        { key: 'expected', type: 'long', label: word('expected'), hint: word('expectedHint'), required: true, wide: true },
        { key: 'measure', type: 'choice', label: word('measure'), required: true, wide: true, options: MEASURES.map((value) => ({ value, label: word(`measures.${value}`) })) },
        { key: 'control', type: 'choice', label: word('control'), hint: word('controlHint'), required: true, wide: true, options: CONTROLS.map((value) => ({ value, label: word(`controls.${value}`) })) },
        { key: 'control_how', type: 'long', label: word('controlHow'), hint: word('controlHowHint'), wide: true, when: isLeftOut, rest: false },
        { key: 'left_out_percent', type: 'number', label: word('leftOutPercent'), wide: true, when: ({ control }) => control === 'chance', rest: false },
        { key: 'starts_on', type: 'date', label: word('firstDay'), rest: false }, { key: 'ends_on', type: 'date', label: word('lastDay'), rest: false },
        { key: 'place', type: 'text', label: word('place'), wide: true },
    ];
    const step = (one, key, fields = [], more = {}) => dialog.ask({ title: word(`${key}.title`), about: one.title, action: word(`${key}.act`), body: word(`${key}.means`), said: word('kept'), fields, send: (typed) => api.post(`/experiments/${one.id}/${key}`, { lock_version: one.lock_version, ...typed }), ...more });
    const group = (key) => [
        { key: `${key}_name`, type: 'text', label: word(`${key}.name`), required: true, wide: true }, { key: `${key}_people`, type: 'number', label: word(`${key}.people`), required: true },
        { key: `${key}_results`, type: 'number', label: word(`${key}.results`), required: true },
    ];

    return {
        dialog,
        write: () => dialog.ask({ title: word('write.title'), action: word('write.act'), body: word('write.means'), said: word('kept'), size: 'lg', fields: plan(), held: { control: 'chance' }, send: (typed) => api.post('/experiments', { language: locale.value, ...typed }) }),
        change: (one) => dialog.ask({ title: word('change.title'), about: one.title, action: t('app.save'), said: word('kept'), size: 'lg', fields: plan(), held: held(one), send: (typed) => api.put(`/experiments/${one.id}`, { language: one.language, lock_version: one.lock_version, ...typed }) }),
        begin: (one) => step(one, 'begin'),
        end: (one) => step(one, 'end', [{ key: 'last_day', type: 'date', label: word('lastDay'), required: true }], { held: { last_day: one.ends_on > today() ? today() : one.ends_on ?? '' } }),
        board: (one) => step(one, 'board'),
        read: (one) => {
            const keys = one.control === 'none' ? ['shown'] : ['shown', 'left_out'];

            return step(one, 'read', [...keys.flatMap(group), { key: 'limits', type: 'long', label: word('limits'), hint: word('limitsHint'), required: true, wide: true }, { key: 'conclusion', type: 'long', label: word('conclusion'), wide: true, rest: false }], {
                size: 'lg', held: Object.fromEntries(keys.map((key) => [`${key}_name`, word(`${key}.usual`)])),
                send: ({ conclusion, limits, ...typed }) => api.post(`/experiments/${one.id}/read`, {
                    lock_version: one.lock_version, limits, ...(conclusion ? { conclusion } : {}), groups: keys.map((key) => ({ key, name: typed[`${key}_name`], people: typed[`${key}_people`], results: typed[`${key}_results`] })),
                }),
            });
        },
    };
}
