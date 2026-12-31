/* What is asked of a procedure: what it is about and who may read it, and what a version of it says. */
import { AREAS } from '../../../lib/enterprise/sitemap.js';
import { useI18n } from '../../../i18n/index.js';

export const KINDS = ['procedure', 'policy', 'rule', 'lesson', 'guide'];

export function useProcedureForm() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`enterprise.keep.${key}`, values);
    const inWords = (title) => title[locale.value] ?? title.en;

    /**
     * What it is about: who answers for it and who may read it, and folded what seldom changes.
     *
     * @param {object} offered what `/procedures/choices` answers
     */
    const about = (offered) => [
        { key: 'owner_id', type: 'choice', label: word('owner'), hint: word('procedureOwnerHint'), required: true, wide: true, options: offered.people.map(({ id, name }) => ({ value: id, label: name })) },
        ...(offered.rights.length > 0 ? [{ key: 'needs', type: 'several', label: word('needsRights'), hint: word('needsRightsHint'), wide: true, options: offered.rights.map(({ value, title }) => ({ value, label: inWords(title) })) }] : []),
        { key: 'area', type: 'choice', label: word('area'), rest: true, options: AREAS.map((value) => ({ value, label: t(`enterprise.base.pages.${value}`) })) },
        { key: 'process', type: 'text', label: word('process'), hint: word('processHint'), rest: true, options: offered.processes.map(({ key }) => ({ value: key, label: key })) },
        { key: 'keeps_months', type: 'number', label: word('keepsMonths'), hint: word('keepsMonthsHint'), rest: true },
    ];
    const name = () => [{ key: 'title', type: 'text', label: word('title'), required: true, wide: true }, { key: 'summary', type: 'long', label: word('summary'), hint: word('summaryHint'), wide: true }];
    /** Its steps, and its words: here or in a paper, and never in both. */
    const how = (offered) => [
        {
            key: 'steps', type: 'rows', startsEmpty: true, label: word('stepsOptional'), hint: word('stepsHint'), add: word('addStep'),
            of: [
                { key: 'text', type: 'text', label: word('stepText'), required: true, wide: true }, { key: 'activity', type: 'text', label: word('activity'), hint: word('activityHint'), rest: true, options: [...new Set(offered.processes.flatMap(({ steps }) => steps))].map((value) => ({ value, label: value })) },
                { key: 'is_must', type: 'yes_no', label: word('isMust'), start: 'yes', rest: true },
            ],
        },
        ...(offered.papers.length > 0 ? [
            { key: 'says_in', type: 'choice', cards: true, label: word('whereWords'), options: [{ value: 'here', label: word('wordsHere'), body: word('wordsHereSays') }, { value: 'paper', label: word('wordsPaper'), body: word('wordsPaperSays') }] },
            { key: 'legal_document_id', type: 'choice', label: word('paper'), hint: word('paperHint'), wide: true, when: ({ says_in: where }) => where === 'paper', options: offered.papers.map(({ id, title }) => ({ value: id, label: title })) },
        ] : []),
        { key: 'text', type: 'long', label: word('text'), hint: word('textHint'), wide: true, when: ({ says_in: where }) => where !== 'paper' },
    ];
    const why = () => [{ key: 'because', type: 'text', label: word('whyWritten'), required: true, wide: true }];

    return { about, name, how, why, kinds: () => KINDS.map((value) => ({ value, label: word(`procedureKinds.${value}`), body: word(`kindMeans.${value}`) })) };
}
