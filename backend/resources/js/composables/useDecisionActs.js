/*
 * What a person may do with a decision, each as the form it opens: write it, ask a second person to
 * put it on record, enter what an authority did about it, and take either back.
 *
 * Asking and carrying out are two acts by two people. Nothing here lets one stand for the other.
 */
import { useRouter } from 'vue-router';
import { entityRecord, legal as api } from '../api/endpoints.js';
import { detailBoxes, detailsOpened, draftBody, isReplaced } from '../lib/decisionForms.js';
import { titleOfAct } from '../lib/decisionWords.js';
import { formatDate } from '../lib/format.js';
import { inLanguage } from '../lib/legalRisk.js';
import { nameOf, percentage, textOf } from '../lib/entityWords.js';
import { useEntityRecord } from './useEntityRecord.js';
import { useI18n } from '../i18n/index.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';

/** The kind that ends an authority to sign or to act. It names the one it ends. */
export const REVOCATION = 'authority_revocation';

/** @param {object} [given] the record, for the page that provides it */
export function useDecisionActs(given = null) {
    const record = given ?? useEntityRecord();
    const directory = useLegalEntityStore();
    const router = useRouter();
    const { catalogue, dialog, entityId, facts } = record;
    const { t, locale } = useI18n();

    const choices = (group, keys) => (keys ?? []).map((value) => ({ value, label: t(`legal.${group}.${value}`) }));
    const kindOf = (key) => catalogue.decisionKinds.find((kind) => kind.key === key);
    const ready = () => Promise.all([record.ready(), catalogue.needDecisions()]);

    const holders = () => (facts.data.value?.data ?? [])
        .filter((fact) => fact.fact_key === 'shareholder' && fact.state === 'in_force' && !fact.masked)
        .map((fact) => ({ value: String(fact.id), label: [fact.value.name, percentage(fact.value.percentage)].filter(Boolean).join(' ') }));
    const known = () => ({
        t, locale: locale.value, places: catalogue.placeRows, currencies: directory.rows.map((row) => row.functional_currency),
        holders: holders(), paper: record.paper,
    });

    /** What the reader has to know about something that was done all the same. */
    function noticed(title, answer) {
        const { applied, reasons } = answer?.meta ?? {};
        // Whether what was registered changed the company's own record, and why where it did not.
        const said = [applied, ...(applied?.reasons ?? []), ...(reasons ?? [])].filter((one) => one?.text).map((one) => textOf(one, locale.value));

        record.changed();
        if (said.length > 0) dialog.tell(title, said);
    }

    /** The decision an act is done to, and what an authority answered about it, as its form names them. */
    const which = (act) => ({ about: titleOfAct(act, record.words.value), note: t(`legal.governance.kind.${act.kind}`) });
    const answered = (proof) => ({
        about: proof.external_party,
        note: [t(`legal.decision.outcome.${proof.outcome}`), formatDate(proof.registered_on ?? proof.filed_on, locale.value)].join(locale.value === 'ar' ? '، ' : ', '),
    });

    /** Something a second person has to agree to first. */
    const askFor = (form) => ({ action: t('legal.shared.askApproval'), said: t('legal.shared.asked'), after: (answer) => noticed(form.title, answer), ...form });

    /* ── Writing one ───────────────────────────────────────────────────────────────────── */

    /** @param {(values: object) => boolean} ends whether what is written ends an authority, which has no term */
    const common = (ends) => [
        // The register needs it in English.
        { key: 'title', type: 'both', label: t('legal.decision.form.title'), required: 'english' },
        { key: 'decided_by_body', type: 'choice', label: t('legal.governance.decidedBy'), required: true, options: choices('governance.body', catalogue.decisionLists.bodies) },
        { key: 'decision_mode', type: 'choice', label: t('legal.decision.form.mode'), required: true, options: choices('decision.mode', catalogue.decisionLists.decision_modes) },
        { key: 'decided_on', type: 'date', label: t('legal.governance.decidedOn'), required: true },
        { key: 'minute_reference', type: 'text', label: t('legal.decision.form.minutes') },
        { key: 'operative_from', type: 'date', label: t('legal.decision.form.from'), when: (values) => !ends(values) },
        { key: 'operative_to', type: 'date', label: t('legal.decision.form.to'), when: (values) => !ends(values) },
        { key: 'operative_from', type: 'date', label: t('legal.decision.form.endsFrom'), required: true, when: ends },
    ];

    /** Which authority a decision ends, from those that still run. */
    const authority = (rows) => ({
        key: 'supersedes_act_id', type: 'choice', label: t('legal.decision.whichAuthority'), required: true, wide: true, when: ({ kind }) => kind === REVOCATION,
        options: rows.map((one) => ({
            value: String(one.act_id),
            label: [one.masked ? t('legal.record.nameWithheld') : one.holder, t(`legal.decision.gives.${one.kind}`), one.from ? formatDate(one.from, locale.value) : null]
                .filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        })),
    });

    /**
     * Write a decision down. It opens on its own page, as a draft that decides nothing yet.
     *
     * @param {string[]|null} kinds the kinds offered, or every one of them
     * @param {object} held what is already known: a kind, a meeting it was taken at, an authority it ends
     */
    const draft = (kinds = null, held = {}) => dialog.ask(async () => {
        const mayEnd = kinds === null || kinds.includes(REVOCATION);
        const [given] = await Promise.all([mayEnd ? entityRecord.authorities(entityId.value) : null, ready()]);
        const running = (given?.data ?? []).filter(({ state }) => ['in_force', 'not_yet'].includes(state));
        const offered = catalogue.decisionKinds.filter(({ key }) => (kinds === null || kinds.includes(key)) && (key !== REVOCATION || running.length > 0));
        const lists = catalogue.decisionLists;
        const own = offered.flatMap((kind) => detailBoxes(kind, lists, known()).map((box) => ({
            ...box, when: (values) => values.kind === kind.key && (!box.when || box.when(values)),
        })));

        return {
            title: t('legal.decision.write'), body: t('legal.decision.writeBody'), action: t('legal.decision.saveDraft'), size: 'lg', said: t('legal.decision.saved'),
            fields: [
                { key: 'kind', type: 'choice', label: t('legal.governance.kindFilter'), required: true, wide: true, options: choices('governance.kind', offered.map(({ key }) => key)).sort((a, b) => a.label.localeCompare(b.label, locale.value)) },
                authority(running),
                ...common(({ kind }) => kind === REVOCATION).map((field) => ({ ...field, when: (values) => Boolean(values.kind) && (field.when?.(values) ?? true) })),
                ...own,
            ],
            held: {
                ...(offered.length === 1 ? { kind: offered[0].key } : {}),
                // A planned company has no standing to change yet.
                ...(record.company.value?.kind === 'registered' ? { from_status: record.company.value.status } : {}),
                ...held,
            },
            send: ({ kind, ...sent }) => {
                const named = Object.fromEntries(['authorising_act_id', 'supersedes_act_id'].map((key) => [key, Number(sent[key] ?? held[key])]).filter(([, id]) => id));

                return api.draftGovernanceAct(entityId.value, { ...draftBody(kindOf(kind), lists, sent), ...named });
            },
            after: ({ data }) => { record.changed(); router.push({ name: 'legal.decision', params: { act: data.id }, query: { entity: entityId.value } }); },
        };
    }, 'draft');

    const revise = (act) => dialog.ask(async () => {
        await ready();
        const kind = kindOf(act.kind);
        const lists = catalogue.decisionLists;

        return {
            title: t(`legal.governance.kind.${act.kind}`), action: t('app.save'), size: 'lg',
            fields: [...common(() => act.kind === REVOCATION), ...detailBoxes(kind, lists, known())],
            held: { ...act, ...detailsOpened(kind, lists, act.particulars) },
            send: (sent) => api.reviseGovernanceAct(entityId.value, act.id, {
                ...draftBody(kind, lists, sent, act.particulars), authorising_act_id: act.authorised_by?.id ?? null, supersedes_act_id: act.supersedes?.id ?? null,
            }),
        };
    }, 'revise');

    const discard = (act) => dialog.ask({
        title: t('legal.decision.discard'), ...which(act), body: t('legal.decision.discardBody'), action: t('legal.decision.discard'), danger: true, said: t('legal.decision.discarded'),
        send: () => api.discardGovernanceAct(entityId.value, act.id),
        after: () => router.push({ name: 'legal.governance', query: { entity: entityId.value } }),
    });

    /* ── Putting it on record ──────────────────────────────────────────────────────────── */

    const askToRecord = (act) => dialog.ask(askFor({
        title: t('legal.decision.askTitle'), ...which(act), body: t('legal.decision.askBody'),
        send: () => api.requestGovernanceRecording(entityId.value, act.id),
    }));
    const putOnRecord = (act) => dialog.ask({
        title: t('legal.decision.recordTitle'), ...which(act), body: t('legal.decision.recordBody'), action: t('legal.decision.record'),
        send: () => api.recordGovernanceAct(entityId.value, act.id, { approval_id: act.asked.approval_id }),
    });

    /* ── What an authority did ─────────────────────────────────────────────────────────── */

    const HAPPENED = ['filed', 'registered', 'refused', 'withdrawn'];
    const askToAttest = (act) => dialog.ask(async () => {
        await ready();
        const lists = catalogue.decisionLists;
        const registered = ({ outcome }) => outcome === 'registered';
        const standing = act.registrations.filter((proof) => proof.standing && !isReplaced(proof, act.registrations));

        return askFor({
            title: t('legal.decision.proof.title'), ...which(act), body: t('legal.decision.proof.body'), size: 'lg',
            fields: [
                { key: 'outcome', type: 'choice', label: t('legal.decision.proof.outcome'), required: true, wide: true, options: choices('decision.outcome', HAPPENED) },
                { key: 'external_party', type: 'text', label: t('legal.decision.proof.party'), required: true, wide: true },
                { key: 'filed_on', type: 'date', label: t('legal.decision.proof.filed'), required: true },
                { key: 'registered_on', type: 'date', label: t('legal.decision.proof.registered'), required: true, when: registered },
                { key: 'authority_reference', type: 'text', label: t('legal.decision.proof.reference'), required: true, when: registered },
                { key: 'instrument_kind', type: 'choice', label: t('legal.decision.proof.instrument'), required: true, options: choices('decision.instrument', lists.instruments), when: registered },
                {
                    key: 'supersedes_registration_id', type: 'choice', label: t('legal.decision.proof.replaces'), hint: t('legal.decision.proof.replacesHint'), wide: true,
                    options: standing.map((proof) => ({ value: String(proof.id), label: [proof.external_party, proof.authority_reference].join(locale.value === 'ar' ? '، ' : ', ') })),
                    when: (values) => registered(values) && standing.length > 0,
                },
                { key: 'requirement', type: 'choice', label: t('legal.decision.proof.requirement'), required: true, start: act.default_requirement, options: choices('governance.requirement', lists.requirements), wide: true },
                { key: 'requirement_basis', type: 'text', label: t('legal.decision.proof.basis'), hint: t('legal.decision.proof.basisHint'), required: true, wide: true, when: ({ requirement }) => requirement === 'not_required' },
                record.paper(),
            ],
            send: ({ evidence_document_id: paper, supersedes_registration_id: replaced, ...sent }) => api.requestGovernanceAttestation(entityId.value, act.id, {
                ...sent, ...(paper ? { evidence_document_id: Number(paper) } : {}), ...(replaced ? { supersedes_registration_id: Number(replaced) } : {}),
            }),
        });
    }, 'attest');

    /* ── Taking one back ───────────────────────────────────────────────────────────────── */

    const why = () => [{ key: 'reason', type: 'long', label: t('legal.shared.why'), required: true }];
    const askToWithdraw = (act) => dialog.ask(askFor({
        title: t('legal.decision.back.title'), ...which(act), body: t('legal.decision.back.body'), fields: why(),
        send: (sent) => api.requestGovernanceWithdrawal(entityId.value, act.id, sent),
    }));
    const askToWithdrawProof = (act, proof) => dialog.ask(askFor({
        title: t('legal.decision.back.proof'), ...answered(proof), body: t('legal.decision.back.proofBody'), fields: why(),
        send: (sent) => api.requestGovernanceProofWithdrawal(entityId.value, act.id, proof.id, sent),
    }));

    /** Do what a second person agreed to. The request holds the words, so nothing is typed again. */
    const CARRY_OUT = {
        attest: (act, asked) => api.attestGovernanceAct(entityId.value, act.id, asked),
        withdraw: (act, asked) => api.withdrawGovernanceAct(entityId.value, act.id, asked),
        withdraw_proof: (act, asked, request) => api.withdrawGovernanceProof(entityId.value, act.id, request.registration_id, asked),
    };
    const agreedOn = (act, { does, says, registration_id: of }) => {
        const proof = does === 'attest' ? says : act.registrations.find(({ id }) => id === of);

        return does !== 'withdraw' && proof ? answered(proof) : which(act);
    };
    const carryOut = (act, request) => dialog.ask({
        title: t(`legal.decision.request.${request.does}`), ...agreedOn(act, request), body: t(`legal.decision.carryOut.${request.does}`), action: t(`legal.decision.request.${request.does}`), danger: request.does !== 'attest',
        send: () => CARRY_OUT[request.does](act, { approval_id: request.approval_id }, request),
        after: (answer) => noticed(t(`legal.decision.request.${request.does}`), answer),
    });

    /** One decision takes the place of another once it is on record itself, and has to say so when it is written. */
    const replace = (act) => draft([act.kind], { ...act, id: undefined, supersedes_act_id: act.id, ...detailsOpened(kindOf(act.kind) ?? { fields: [] }, catalogue.decisionLists, act.particulars) });
    const markReplaced = (act) => dialog.ask({
        title: t('legal.decision.replaced.title'), ...which(act.supersedes), body: t('legal.decision.replaced.body'), action: t('legal.decision.replaced.action'), fields: why(),
        send: ({ reason }) => api.supersedeGovernanceAct(entityId.value, act.supersedes.id, { successor_act_id: act.id, reason }),
    });

    /** Name the one thing a decision to expand led to: a planned company, a place or a registration. */
    const ledTo = (act) => dialog.ask(async () => {
        const [places, registrations] = await Promise.all([
            entityRecord.establishments(entityId.value, { history: 1 }), entityRecord.registrations(entityId.value, { history: 1 }),
        ]);
        const of = (vehicle, rows) => rows.map(([id, label]) => ({ value: `${vehicle}:${id}`, label }));

        return {
            title: t('legal.decision.led.title'), ...which(act), body: t('legal.decision.led.body'), action: t('app.save'),
            fields: [{
                key: 'outcome', type: 'choice', label: t('legal.decision.led.what'), required: true, wide: true,
                options: [
                    ...of('planned_entity', directory.rows.filter(({ kind }) => kind === 'planned').map((row) => [row.id, nameOf(row, locale.value)])),
                    ...of('establishment', places.data.map((row) => [row.id, inLanguage(locale.value, row.name, row.name_ar)])),
                    ...of('registration', registrations.data.map((row) => [row.id, [nameOf(row.kind_name, locale.value), row.number].filter(Boolean).join(' ')])),
                ],
            }],
            send: ({ outcome }) => {
                const [vehicle, id] = outcome.split(':');

                return entityRecord.ledTo(entityId.value, act.id, { vehicle, id: Number(id) });
            },
        };
    }, 'led');

    return { dialog, draft, revise, discard, askToRecord, putOnRecord, askToAttest, askToWithdraw, askToWithdrawProof, carryOut, replace, markReplaced, ledTo };
}
