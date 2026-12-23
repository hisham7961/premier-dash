/*
 * A case that is under way gets a new day, or what is on record about it is put right. Either asks why, and
 * a day that was moved asks for the paper that moved it. The earlier day stays in the history.
 */
import { cases as api, legal, legalWork } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { calledApart, inLocale } from '../../../lib/bilingual.js';
import { whatChanged } from '../../../lib/formFields.js';
import { FORUMS, SIDES } from '../../../lib/legalCase.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { choices } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const HELD = [
    'hearing_on', 'action_deadline', 'filed_on', 'title', 'title_ar', 'description', 'description_ar', 'counterparty', 'reference',
    'posture', 'forum', 'forum_name', 'jurisdiction_id', 'authority_id', 'responsible_user_id',
];

export function useCaseCorrection(dialog) {
    const { t, locale } = useI18n();
    const { proof } = useChoices();
    const word = (key) => t(`legal.case.correct.${key}`);

    const isMoved = ({ kind }) => kind === 'adjourned';
    const isPutRight = ({ kind }) => kind === 'corrected';

    return (one) => dialog.ask(async () => {
        const [places, people, authorities] = await Promise.all([
            legal.jurisdictions(), legalWork.holders({ kind: 'risk_corrective_action', entity: one.legal_entity_id }), legal.authorities(),
        ]);
        const held = Object.fromEntries(HELD.map((key) => [key, one[key]]));
        const inPlace = ({ jurisdiction_id: place }) => authorities.data.filter(({ jurisdiction }) => String(jurisdiction?.id) === String(place))
            .map((row) => ({ value: row.id, label: inLocale(row, 'name', locale.value) }));

        return {
            title: word('title'),
            action: t('app.save'),
            body: word('body'),
            size: 'lg',
            fields: [
                { key: 'kind', type: 'choice', label: word('what'), options: choices(['adjourned', 'corrected'], t, 'legal.case.correct.is'), start: one.hearing_on || one.action_deadline ? 'adjourned' : 'corrected', required: true, wide: true },
                { key: 'hearing_on', type: 'date', label: t('legal.case.move.hearingOn'), hint: word('hearingHint') },
                { key: 'action_deadline', type: 'date', label: t('legal.case.form.deadline') },
                ...proof(one.legal_entity_id, { label: word('paper'), when: isMoved }),
                ...[
                    ...(one.masked ? [] : [
                        { key: 'title', type: 'both', label: t('legal.case.form.title'), required: true },
                        { key: 'description', type: 'bothLong', label: t('legal.case.form.about'), required: true },
                        { key: 'counterparty', type: 'text', label: t('legal.case.form.counterparty') },
                        { key: 'reference', type: 'text', label: t('legal.case.reference') },
                    ]),
                    { key: 'filed_on', type: 'date', label: t('legal.case.move.filedOn') },
                    { key: 'posture', type: 'choice', label: t('legal.case.side'), options: choices(SIDES, t, 'legal.risk.casePosture'), required: true },
                    { key: 'forum', type: 'choice', label: t('legal.case.form.forum'), options: choices(FORUMS, t, 'legal.risk.caseForumKind'), required: true },
                    { key: 'jurisdiction_id', type: 'choice', label: t('legal.risk.place'), options: placeOptions(places.data, locale.value) },
                    { key: 'authority_id', type: 'choice', label: t('legal.shared.authority'), hint: t('legal.shared.authorityHint'), options: inPlace, isAtAForum: true },
                    { key: 'forum_name', type: 'text', label: t('legal.case.form.forumName'), isAtAForum: true },
                    { key: 'responsible_user_id', type: 'choice', label: t('legal.risk.form.responsible'), options: people.data.map((person) => ({ value: person.id, label: calledApart(person) })), placeholder: t('legal.risk.unassigned') },
                ].map(({ isAtAForum, ...field }) => ({ ...field, when: (said) => isPutRight(said) && (!isAtAForum || said.forum !== 'between_the_parties') })),
                { key: 'reason', type: 'long', label: word('why'), hint: word('whyHint'), required: true },
            ],
            held,
            said: word('saved'),
            send({ kind, reason, kept_as: as, document_id: document, correspondence_id: letter, paper, ...body }) {
                const changed = whatChanged(body, held);
                // Settled between the two sides, it is before nobody.
                if (changed.forum === 'between_the_parties') Object.assign(changed, { forum_name: null, authority_id: null });

                return api.correct(one.legal_entity_id, one.id, { ...changed, kind, reason, document_id: document, correspondence_id: letter, paper });
            },
        };
    }, 'correct');
}
