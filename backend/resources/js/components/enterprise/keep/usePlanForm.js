/* The form in which a plan is written: a new one, another version of it, or a change of its draft. */
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';

export function usePlanForm(dialog) {
    const { t } = useI18n();
    const word = (key, values) => t(`enterprise.keep.${key}`, values);
    const api = useEnterpriseApi();
    const { spanOf } = useSpans();
    const says = ({ papers }) => [
        {
            key: 'steps', type: 'rows', label: word('steps'), add: word('addStep'), required: true,
            of: [{ key: 'text', type: 'text', label: word('stepText'), required: true, wide: true }, { key: 'who', type: 'text', label: word('stepWho') }, { key: 'within_minutes', type: 'number', label: word('stepWithin'), reads: spanOf }],
        },
        { key: 'back_within_minutes', type: 'number', label: word('backWithin'), hint: word('aimHint'), reads: spanOf },
        { key: 'loses_at_most_minutes', type: 'number', label: word('losesAtMost'), hint: word('losesHint'), reads: spanOf, rest: true },
        { key: 'says', type: 'long', label: word('says'), hint: word('saysHint'), wide: true, rest: true },
        ...(papers.length > 0 ? [{ key: 'papers', type: 'several', label: word('papers'), wide: true, rest: true, options: papers.map(({ id, title }) => ({ value: id, label: title })) }] : []),
        { key: 'because', type: 'text', label: word('whyWritten'), required: true, wide: true },
    ];
    const choices = async () => (await api.get('/continuity/choices')).data;
    const people = (all) => all.map(({ id, name }) => ({ value: id, label: name }));

    return {
        people,
        choices,
        begin: (things, thing, after) => dialog.ask(async () => {
            const offered = await choices();

            return {
                title: word('planTitle'), action: word('keepDraft'), body: word('planMeans'), size: 'lg', after, held: { essential_id: thing },
                fields: [
                    { key: 'essential_id', type: 'choice', label: word('planFor'), required: true, wide: true, options: things }, { key: 'name', type: 'text', label: word('planName'), required: true },
                    { key: 'owner_id', type: 'choice', label: word('owner'), hint: word('ownerHint'), required: true, options: people(offered.people) }, ...says(offered),
                ],
                send: (body) => api.post('/continuity/plans', body),
            };
        }),
        /** `plan` as the server sends it: its name stands over the form. */
        write: (plan, from, isDraft) => dialog.ask(async () => ({
            about: plan.name, title: word(isDraft ? 'changeDraft' : 'newVersion'), action: word('keepDraft'), body: word('planMeans'), size: 'lg',
            held: { ...from, papers: (from?.papers ?? []).filter(({ title }) => title !== null).map(({ id }) => id), because: isDraft ? from.because : '' }, fields: says(await choices()),
            send: (body) => (isDraft ? api.put(`/continuity/plans/${plan.id}/draft`, { ...body, lock_version: from.lock_version }) : api.post(`/continuity/plans/${plan.id}/versions`, body)),
        })),
    };
}
