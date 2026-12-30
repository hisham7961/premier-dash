/*
 * The classes a product has in one market: recording one, putting a mistaken one right, and saying
 * which day was its last.
 */
import { productFiles as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

/**
 * @param {ReturnType<typeof import('../../../composables/useDialog.js').useDialog>} dialog
 * @param {import('vue').Ref<object|null>} file the answer of `/legal/product-files/{id}`
 */
export function useClassActs(dialog, file) {
    const { t } = useI18n();
    const choices = useChoices();

    const said = (key) => t(`legal.products.file.${key}`);
    const add = (body) => api.add(file.value.id, 'classifications', body);
    const change = (held, body) => api.change(file.value.id, 'classifications', held.id, body);

    /** What a class is made of. The schemes the rules here name are offered, or one letter off would leave a rule open. */
    function classFields(held = null, when = () => true) {
        const known = [...file.value.schemes_asked_for, ...file.value.classifications.map((row) => row.scheme)];
        const schemes = known.filter((scheme, at) => known.findIndex((one) => one.toLowerCase() === scheme.toLowerCase()) === at);

        return [
            { key: 'scheme', type: 'text', label: said('scheme'), options: schemes.map((scheme) => ({ value: scheme, label: scheme })), required: true, when },
            { key: 'code', type: 'text', label: said('code'), required: true, when },
            choices.acceptedText({ key: 'source_version_id', label: said('source'), options: held ? [{ value: held.source_version_id, label: held.source }] : [], required: true, when }),
            { key: 'effective_from', type: 'date', label: t('legal.shared.from'), hint: said('dayNotKnown'), when },
            { key: 'effective_to', type: 'date', label: t('legal.shared.until'), when },
        ];
    }

    const addClass = () => dialog.ask(() => ({ title: said('addClass'), body: said('addClassIntro'), fields: classFields(), send: add }));

    /** A class recorded by mistake: another took its place all along, or there never was one. */
    const correctClass = (held) => dialog.ask(() => ({
        title: said('correctClass'),
        about: `${held.scheme} ${held.code}`,
        body: said('correctClassIntro'),
        fields: [
            {
                key: 'right', type: 'choice', label: said('whatIsRight'), required: true, wide: true, start: 'another',
                options: [{ value: 'another', label: said('anotherClass') }, { value: 'none', label: said('noClass') }],
            },
            ...classFields(held, ({ right }) => right === 'another'),
            { key: 'taken_back_because', type: 'long', label: t('legal.shared.why'), required: true, when: ({ right }) => right === 'none' },
        ],
        held,
        send: ({ right, ...body }) => (right === 'none' ? change(held, body) : add({ ...body, replaces: held.id })),
    }));

    const endClass = (held) => dialog.ask({
        title: said('endClass'),
        about: `${held.scheme} ${held.code}`,
        body: t('legal.shared.endIntro'),
        action: t('legal.shared.end'),
        fields: [{ key: 'effective_to', type: 'date', label: t('legal.shared.lastDay'), start: today(), required: true, wide: true }],
        send: (body) => change(held, body),
    });

    return { addClass, correctClass, endClass };
}
