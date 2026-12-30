/*
 * The work of forming a company or closing one: opening it, giving a step to somebody, saying how a
 * step ended and what shows it.
 *
 * None of it forms or closes anything. A company exists, and stops existing, when its registrar
 * says so.
 */
import { entityRecord as api } from '../api/endpoints.js';
import { calledApart } from '../lib/bilingual.js';
import { inLanguage, today } from '../lib/legalRisk.js';
import { nameOf, paperName, registrationName } from '../lib/entityWords.js';
import { plainBody } from '../lib/entityForms.js';
import { formatDate, formatList } from '../lib/format.js';
import { titleOfAct } from '../lib/decisionWords.js';
import { useEntityRecord } from './useEntityRecord.js';
import { useI18n } from '../i18n/index.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { useRecordActs } from './useRecordActs.js';

const isDone = ({ outcome }) => outcome === 'done';

/** A tax registration that still holds. Whether one that is withheld does is for the server to say. */
const isInForce = ({ is_tax: isTax, masked, status }) => isTax && (masked || status === 'active');

/** What a box offers, and the record it opens with, which may be offered to nobody else any more. */
const keeping = (was, offered) => (was && !offered.some(({ value }) => value === was.value) ? [was, ...offered] : offered);

export function useLifecycleActs() {
    const { dialog, entityId, may, ready, people, paper, decision, words } = useEntityRecord();
    const { places, formsHere, suggested } = useRecordActs();
    const directory = useLegalEntityStore();
    const { t, locale } = useI18n();

    const why = (more = {}) => ({ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true, ...more });
    /** One record as a box offers it, by its number and what it is called. */
    const named = (id, label) => (id ? { value: String(id), label: label || String(id) } : null);
    const idOf = (row) => (row ? String(row.id) : '');

    /** Open the work, with the steps this company needs. A step left out here can never be asked for again. */
    const open = (plan) => dialog.ask({
        title: nameOf(plan, locale.value), body: t(`legal.lifecycle.open.${plan.kind}`), action: t('legal.lifecycle.open.action'), size: 'lg',
        fields: [
            { key: 'opened_on', type: 'date', label: t('legal.lifecycle.openedOn'), start: today(), required: true },
            {
                key: 'steps', type: 'several', label: t('legal.lifecycle.steps'), hint: t('legal.lifecycle.stepsHint'), required: true,
                start: plan.steps.map(({ key }) => key), options: plan.steps.map((step) => ({ value: step.key, label: nameOf(step, locale.value) })),
            },
            { key: 'note', type: 'long', label: t('legal.shared.note') },
        ],
        send: (sent) => api.openCase(entityId.value, { ...sent, kind: plan.kind }),
    });

    const giveUp = (one) => dialog.ask({
        title: t('legal.lifecycle.giveUp'), about: nameOf(one, locale.value), body: t('legal.lifecycle.giveUpBody'), action: t('legal.lifecycle.giveUp'), danger: true, fields: [why()],
        send: (sent) => api.giveUpCase(entityId.value, one.id, sent),
    });

    const assign = (stage) => dialog.ask(async () => {
        await ready();
        const isBlocked = ({ state }) => state === 'blocked';

        return {
            title: nameOf(stage, locale.value), action: t('app.save'),
            fields: [
                {
                    key: 'owner_id', type: 'choice', label: t('legal.lifecycle.owner'), wide: true,
                    options: keeping(named(stage.task?.owner_id, stage.task?.owner), people.value.map((person) => ({ value: String(person.id), label: calledApart(person) }))),
                },
                { key: 'target_on', type: 'date', label: t('legal.lifecycle.due') },
                { key: 'state', type: 'choice', label: t('legal.lifecycle.progress'), options: ['open', 'in_progress', 'blocked'].map((value) => ({ value, label: t(`legal.lifecycle.task.${value}`) })) },
                why({ when: isBlocked }),
            ],
            held: {
                owner_id: stage.task?.owner_id ? String(stage.task.owner_id) : '', target_on: stage.task?.due_on,
                state: stage.task?.state === 'done' ? '' : stage.task?.state, reason: stage.task?.blocked_reason,
            },
            send: ({ owner_id: owner, ...sent }) => api.assignStage(entityId.value, stage.id, { ...sent, ...(owner === undefined ? {} : { owner_id: owner === null ? null : Number(owner) }) }),
        };
    }, `assign-${stage.id}`);

    /**
     * What shows that a step was done, as the field that asks for it, and `lacks` where there is
     * nothing on record that could. What a finished step already names stays among what is offered.
     */
    async function proofOf(stage) {
        const oneOf = (key, label, lacks, offered, was) => {
            const options = keeping(was, offered);

            return options.length > 0
                ? { fields: [{ key, type: 'choice', label, required: true, wide: true, options, when: isDone }], lacks: null }
                : { fields: [], lacks };
        };
        const { decision: act, registration, bank_opening: bank } = stage;

        switch (stage.needs.key) {
            case 'decision':
            case 'registered_decision': {
                const kinds = stage.needs.decisions;
                const [field] = decision(({ kind }) => kinds.length === 0 || kinds.includes(kind));

                return oneOf('legal_governance_act_id', t('legal.record.decision'), 'decision', field?.options ?? [], act && named(act.id, titleOfAct(act, words.value)));
            }
            case 'registration': {
                const { data } = await api.registrations(entityId.value);

                return oneOf('legal_entity_registration_id', t('legal.record.registration.title'), 'registration',
                    data.filter(isInForce).map((row) => named(row.id, registrationName(row, words.value))), registration && named(registration.id, registrationName(registration, words.value)));
            }
            // Which registration a step ends is known to the step and is not asked for.
            case 'ended_registration': return { fields: [], lacks: registration ? null : 'registration' };
            case 'open_account': {
                const { data } = await api.lifecycle(entityId.value);
                const label = (row) => [row.masked ? t('legal.bank.nameWithheld') : row.bank_name, row.decided_on ? formatDate(row.decided_on, locale.value) : null].filter(Boolean).join(' ');

                return oneOf('legal_bank_opening_id', t('legal.lifecycle.bankRequest'), 'account',
                    data.bank_openings.filter(({ status }) => status === 'opened').map((row) => named(row.id, label(row))), bank && named(bank.id, label(bank)));
            }
            default: return { fields: [], lacks: null };
        }
    }

    /** How a step ended, and what shows it. What was said of a finished one is only ever corrected, and a correction says why. */
    const settle = (stage) => dialog.ask(async () => {
        await ready();
        const proof = await proofOf(stage);
        const isPaper = stage.needs.key === 'paper';
        const before = stage.waits_for.map((one) => nameOf(one, locale.value));
        const outcomes = [
            ...(proof.lacks === null && before.length === 0 ? ['done'] : []), ...(stage.may_be_left_out ? ['not_needed'] : []), 'refused', ...(stage.is_settled ? ['open'] : []),
        ];
        // Where nothing shows it, the reason is all there is to go by.
        const saysWhy = (values) => stage.is_settled || (Boolean(values.outcome) && !isDone(values));

        return {
            title: nameOf(stage, locale.value), action: t('app.save'), size: 'lg',
            body: [
                `${t('legal.lifecycle.shownBy')}: ${inLanguage(locale.value, stage.needs.text, stage.needs.text_ar)}.`,
                before.length > 0 ? `${t('legal.lifecycle.waitsFor')}: ${formatList(before, locale.value)}.` : null,
                proof.lacks ? t(`legal.lifecycle.lacks.${proof.lacks}`) : null,
            ].filter(Boolean).join(' '),
            fields: [
                { key: 'outcome', type: 'choice', label: t('legal.lifecycle.outcome'), required: true, wide: true, options: outcomes.map((value) => ({ value, label: t(`legal.lifecycle.outcomes.${value}`) })) },
                { key: 'settled_on', type: 'date', label: t('legal.lifecycle.settledOn'), start: today(), required: true, when: ({ outcome }) => outcome !== 'open' },
                ...proof.fields,
                {
                    ...paper(isPaper ? { required: true, hint: t('legal.record.paperNeeded') } : {}), when: isDone,
                    options: stage.evidence ? [{ value: stage.evidence.id, label: paperName(stage.evidence, words.value) }] : [],
                },
                { key: 'note', type: 'long', label: t('legal.shared.note'), when: (values) => !saysWhy(values) },
                { key: 'note', type: 'long', label: t('legal.shared.why'), required: true, when: saysWhy },
            ],
            held: stage.is_settled ? {
                outcome: outcomes.includes(stage.outcome) ? stage.outcome : '', settled_on: stage.settled_on, evidence_document_id: stage.evidence?.id,
                legal_governance_act_id: idOf(stage.decision), legal_entity_registration_id: idOf(stage.registration), legal_bank_opening_id: idOf(stage.bank_opening),
            } : {},
            send: (sent) => api.settleStage(entityId.value, stage.id, { ...ids(sent), ...(stage.is_settled ? { correction: true } : {}) }),
        };
    }, `settle-${stage.id}`);

    const ids = ({ legal_governance_act_id: act, legal_entity_registration_id: registration, legal_bank_opening_id: bank, ...sent }) => ({
        ...plainBody(sent),
        ...(act ? { legal_governance_act_id: Number(act) } : {}),
        ...(registration ? { legal_entity_registration_id: Number(registration) } : {}),
        ...(bank ? { legal_bank_opening_id: Number(bank) } : {}),
    });

    /** The planned company is on a register now: the registrar's paper is on file and a second person agreed. */
    const promote = (company, proof) => dialog.ask(async () => {
        await ready();

        return {
            title: t('legal.lifecycle.promote.title'), body: t('legal.lifecycle.promote.body'), action: t('legal.lifecycle.promote.action'), size: 'lg',
            fields: [
                { key: 'registration_number', type: 'text', label: t('legal.record.particulars.registration_number'), required: true },
                { key: 'formation_date', type: 'date', label: t('legal.record.particulars.formation_date'), start: proof?.registered_on ?? '', required: true },
                ...(may.taxNumber ? [{ key: 'tax_identification_number', type: 'text', label: t('legal.record.particulars.tax_identification_number') }] : []),
                { key: 'entity_form', type: 'text', label: t('legal.record.particulars.entity_form'), start: company.entity_form ?? '', ...suggested(await formsHere()) },
                ...(company.jurisdiction_id === null ? [{ key: 'jurisdiction_id', type: 'choice', label: t('legal.record.particulars.within'), options: places(company.country_code) }] : []),
                { key: 'source_note', type: 'text', label: t('legal.record.source'), wide: true },
            ],
            send: (sent) => api.promote(entityId.value, plainBody(sent)),
        };
    }, 'promote');

    /* ── Taking over another company, or being taken over ──────────────────────────────── */

    /** @param {() => void} write opens the form of the decision it needs, where none is on record */
    const succeed = (structures, write) => dialog.ask(async () => {
        await ready();
        const decided = decision(({ kind }) => kind === 'reorganisation', { required: true });

        if (decided.length === 0) {
            return { title: t('legal.succession.add'), body: t('legal.succession.decideFirst'), action: t('legal.decision.write'), said: '', send: () => null, after: () => queueMicrotask(write) };
        }

        return {
            title: t('legal.succession.add'), body: t('legal.succession.addBody'), action: t('app.save'), size: 'lg',
            fields: [
                { key: 'side', type: 'choice', label: t('legal.succession.side'), required: true, wide: true, options: ['predecessor_id', 'successor_id'].map((value) => ({ value, label: t(`legal.succession.sides.${value}`) })) },
                { key: 'other', type: 'choice', label: t('legal.succession.other'), required: true, options: directory.rows.filter(({ id }) => id !== entityId.value).map((row) => ({ value: String(row.id), label: nameOf(row, locale.value) })) },
                { key: 'structure', type: 'choice', label: t('legal.succession.structure'), required: true, options: structures.map((one) => ({ value: one.key, label: nameOf(one, locale.value) })) },
                { key: 'effective_on', type: 'date', label: t('legal.record.trueFrom'), required: true },
                ...decided,
            ],
            send: ({ side, other, ...sent }) => api.succeed(entityId.value, { ...plainBody(sent), [side]: Number(other) }),
        };
    }, 'succeed');

    const withdrawSuccession = (row, name) => dialog.ask({
        title: t('legal.record.never.title'), about: name, body: t('legal.record.never.body'), action: t('legal.record.never.action'), danger: true, fields: [why()],
        send: (sent) => api.withdrawSuccession(entityId.value, row.id, sent),
    });

    return { dialog, open, giveUp, assign, settle, promote, succeed, withdrawSuccession };
}
