/* What is asked of a procedure: what it is about and who may read it, and what a version of it says. */
import { AREAS } from '../../../lib/enterprise/sitemap.js';
import { useI18n } from '../../../i18n/index.js';

export const KINDS = ['procedure', 'policy', 'rule', 'lesson', 'guide'];

export function useProcedureForm() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.keep.${key}`, values);
    const inWords = (title) => title[locale.value] ?? title.en;

    /** @param {object} offered what `/procedures/choices` answers */
    const about = (offered) => [
        { key: 'owner_id', type: 'choice', label: word('owner'), hint: word('procedureOwnerHint'), required: true, options: offered.people.map(({ id, name }) => ({ value: id, label: name })) },
        { key: 'area', type: 'choice', label: word('area'), options: AREAS.map((value) => ({ value, label: t(`enterprise.base.pages.${value}`) })) },
        ...(offered.rights.length > 0 ? [{ key: 'needs', type: 'several', label: word('needsRights'), hint: word('needsRightsHint'), wide: true, options: offered.rights.map(({ value, title }) => ({ value, label: inWords(title) })) }] : []),
        { key: 'process', type: 'text', label: word('process'), hint: word('processHint'), options: offered.processes.map(({ key }) => ({ value: key, label: key })) },
        { key: 'keeps_months', type: 'number', label: word('keepsMonths'), hint: word('keepsMonthsHint') },
    ];
    const says = (offered) => [
        { key: 'title', type: 'text', label: word('title'), required: true, wide: true }, { key: 'summary', type: 'long', label: word('summary'), hint: word('summaryHint'), wide: true },
        { key: 'text', type: 'long', label: word('text'), hint: word(offered.papers.length > 0 ? 'textOrPaper' : 'textHint'), wide: true },
        ...(offered.papers.length > 0 ? [{ key: 'legal_document_id', type: 'choice', label: word('paper'), hint: word('paperHint'), options: offered.papers.map(({ id, title }) => ({ value: id, label: title })) }] : []),
        {
            key: 'steps', type: 'rows', startsEmpty: true, label: word('stepsOptional'), hint: word('stepsHint'), add: word('addStep'),
            of: [
                { key: 'text', type: 'text', label: word('stepText'), required: true, wide: true }, { key: 'activity', type: 'text', label: word('activity'), hint: word('activityHint'), options: [...new Set(offered.processes.flatMap(({ steps }) => steps))].map((value) => ({ value, label: value })) },
                { key: 'is_must', type: 'yes_no', label: word('isMust'), start: 'yes' },
            ],
        },
        { key: 'because', type: 'text', label: word('whyWritten'), required: true, wide: true },
    ];

    return { about, says, kinds: () => KINDS.map((value) => ({ value, label: word(`procedureKinds.${value}`) })) };
}
