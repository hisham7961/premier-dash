/*
 * What can be recorded in one market file, each as the form that asks for it.
 *
 * A verdict and an import limit are what a rule says, so the rule is chosen and the rest follows from
 * it: the server refuses one that says something else.
 */
import { computed, reactive } from 'vue';
import { productFiles as api } from '../../../api/endpoints.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';
import { useChoices } from '../../../composables/useChoices.js';
import { inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { paperName } from '../../../lib/legalProducts.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';
import { useCaseActs } from './useCaseActs.js';
import { ROLES } from './useProductActs.js';

const RESEARCH = ['not_researched', 'researched', 'no_registration_required'];
const PAPERS = ['market_registration', 'health_licence', 'conformity_certificate'];
const PAPER_STATES = ['not_submitted', 'submitted', 'approved', 'suspended', 'expired', 'withdrawn'];
const SAFETY = ['safety_assessment', 'safety_data_sheet', 'stability_report', 'challenge_test', 'clinical_evidence', 'hazard_and_warning_data', 'product_information_file'];
const ELEMENTS = [
    'product_name', 'manufacturer', 'importer', 'authorised_representative', 'country_of_origin', 'ingredients', 'net_quantity', 'batch_number',
    'production_date', 'expiry_date', 'directions_for_use', 'warnings', 'storage_conditions', 'registration_number', 'conformity_mark', 'nutrition_facts',
    'allergens', 'age_limit', 'contact_details',
];

/**
 * @param {ReturnType<typeof import('../../../composables/useDialog.js').useDialog>} dialog
 * @param {import('vue').Ref<object|null>} file the answer of `/legal/product-files/{id}`
 */
export function useFileActs(dialog, file) {
    const { t, locale } = useI18n();
    const auth = useAuthStore();
    const choices = useChoices();
    const { giveWork } = useCaseActs(dialog);

    const said = (key) => t(`legal.products.file.${key}`);
    const named = (values, prefix) => values.map((value) => ({ value, label: t(`legal.products.${prefix}.${value}`) }));
    const id = () => file.value.id;
    const paper = (held = null) => choices.paper(file.value.legal_entity_id, {
        options: held ? [{ value: held.id, label: inLocale(held, 'title', locale.value) ?? t('legal.shared.withheld') }] : [],
    });
    const day = (key, label, more = {}) => ({ key, type: 'date', label, ...more });
    const add = (what) => (body) => api.add(id(), what, body);

    /** Somebody is asked to do something about this file. `held` is what is proposed. */
    const assign = (held = {}, name = 'task') => giveWork({ kind: 'product_file_action', record: file.value, send: add('tasks'), held, name });

    /** The next one of something that ends, by that day. A day that has gone by is no target. */
    const renew = ({ what, id: row, kind, on }, number = null) => assign({
        title: t(`legal.products.file.${what === 'safety_document' ? 'reviewAgain' : 'renewIt'}`, { paper: [paperName({ what, kind }, t), number].filter(Boolean).join(' ') }),
        target_on: on < today() ? '' : on,
    }, `renew-${what}-${row}`);

    /** The approved rules in force here about one thing, as a menu, each with what it says. */
    const rulesAbout = (subject, words) => file.value.requirements.rows
        .filter((row) => row.subject === subject)
        .map((row) => ({ value: row.rule_version_id, label: `${inLocale(row, 'title', locale.value)}: ${t(`legal.products.file.${words}.${row.requirement}`)}` }));
    const saidBy = (rule) => file.value.requirements.rows.find((row) => row.rule_version_id === Number(rule))?.requirement;

    const research = () => dialog.ask(() => ({
        title: said('updateResearch'),
        fields: [
            { key: 'research_state', type: 'choice', label: said('research'), options: named(RESEARCH, 'file.researchState'), required: true, wide: true },
            { key: 'notes', type: 'bothLong', label: said('whereRead') },
        ],
        held: { research_state: file.value.research.state, notes: file.value.research.note, notes_ar: file.value.research.note_ar },
        send: (body) => api.update(id(), body),
    }));

    /** What a class is made of. The schemes the rules here name are offered, or one letter off would leave a rule open. */
    function classFields(held = null, when = () => true) {
        const known = [...file.value.schemes_asked_for, ...file.value.classifications.map((row) => row.scheme)];
        const schemes = known.filter((scheme, at) => known.findIndex((one) => one.toLowerCase() === scheme.toLowerCase()) === at);

        return [
            { key: 'scheme', type: 'text', label: said('scheme'), options: schemes.map((scheme) => ({ value: scheme, label: scheme })), required: true, when },
            { key: 'code', type: 'text', label: said('code'), required: true, when },
            choices.acceptedText({ key: 'source_version_id', label: said('source'), options: held ? [{ value: held.source_version_id, label: held.source }] : [], required: true, when }),
            day('effective_from', t('legal.shared.from'), { hint: said('dayNotKnown'), when }),
            day('effective_to', t('legal.shared.until'), { when }),
        ];
    }

    const addClass = () => dialog.ask(() => ({ title: said('addClass'), body: said('addClassIntro'), fields: classFields(), send: add('classifications') }));

    /** A class recorded by mistake: another took its place all along, or there never was one. */
    const correctClass = (held) => dialog.ask(() => ({
        title: said('correctClass'),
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
        send: ({ right, ...body }) => (right === 'none' ? api.change(id(), 'classifications', held.id, body) : api.add(id(), 'classifications', { ...body, replaces: held.id })),
    }));

    const endClass = (held) => dialog.ask({
        title: said('endClass'),
        body: t('legal.shared.endIntro'),
        action: t('legal.shared.end'),
        fields: [day('effective_to', t('legal.shared.lastDay'), { start: today(), required: true, wide: true })],
        send: (body) => api.change(id(), 'classifications', held.id, body),
    });

    async function paperFields(more, held = null) {
        const versions = (await api.product(file.value.product_id)).data.formulations;
        const editions = Array.from({ length: file.value.label.edition ?? 0 }, (_, at) => at + 1);

        return [
            ...more,
            { key: 'number', type: 'text', label: said('number') },
            await choices.authority(file.value.market.id, { wide: true }),
            { key: 'holder_name', type: 'text', label: said('holder') },
            { key: 'standard_reference', type: 'text', label: said('standard'), when: ({ kind }) => kind === 'conformity_certificate', required: true },
            day('submitted_on', said('submittedOn')),
            day('decided_on', said('decidedOn')),
            day('effective_from', said('effectiveFrom')),
            day('expires_on', said('expiresOn')),
            {
                key: 'granted_for_formulation_id', type: 'choice', label: said('forComposition'), when: () => versions.length > 0, placeholder: said('versionNotStated'),
                options: versions.map((row) => ({ value: row.id, label: t('legal.shared.version', { v: row.version }) })),
            },
            {
                key: 'granted_for_label_version', type: 'choice', label: said('forLabel'), when: () => editions.length > 0, placeholder: said('versionNotStated'),
                options: editions.map((n) => ({ value: n, label: t('legal.products.file.edition', { n }) })),
            },
            paper(held),
        ];
    }

    const addPaper = () => dialog.ask(async () => ({
        title: said('addPaper'),
        size: 'lg',
        fields: await paperFields([
            { key: 'kind', type: 'choice', label: t('legal.shared.kind'), options: named(PAPERS, 'file.paperKind'), required: true },
            { key: 'status', type: 'choice', label: t('legal.shared.status'), options: named(PAPER_STATES, 'file.paperStatus'), required: true },
        ]),
        send: add('documents'),
    }), 'paper');

    const changePaper = (row) => dialog.ask(async () => ({
        title: t(`legal.products.file.paperKind.${row.kind}`),
        body: said('changePaperIntro'),
        size: 'lg',
        fields: await paperFields([{ key: 'status', type: 'choice', label: t('legal.shared.status'), options: named(PAPER_STATES, 'file.paperStatus'), required: true }], row.document),
        // A name this reader may not see is not one to send back.
        held: { ...row, holder_name: file.value.parties_withheld ? '' : row.holder_name, legal_document_id: row.document?.id },
        send: (body) => api.change(id(), 'documents', row.id, body),
    }), `paper-${row.id}`);

    /** Parties on this entity's record, and each of their sites, found by name. */
    async function partiesNamed(words) {
        const { data } = await api.parties({ legal_entity_id: file.value.legal_entity_id, search: words, per_page: 20 });
        const name = (thing) => (thing.withheld ? t('legal.shared.withheld') : thing.name);

        return data.flatMap((party) => [
            { value: String(party.id), label: name(party), note: countryName(party.country_code, locale.value) },
            ...party.sites.map((site) => ({ value: `${party.id}:${site.id}`, label: inOneLine([name(party), name(site)], locale.value), note: countryName(site.country_code, locale.value) })),
        ]);
    }

    const addParty = () => dialog.ask({
        title: said('addParty'),
        fields: [
            { key: 'role', type: 'choice', label: t('legal.products.roleLabel'), options: named(ROLES, 'role'), required: true, wide: true },
            { key: 'who', type: 'pick', label: said('party'), hint: said('partyHint'), search: partiesNamed, required: true },
            day('effective_from', t('legal.shared.from')),
            day('effective_to', t('legal.shared.until')),
            paper(),
        ],
        send: ({ who, ...body }) => {
            const [party, site] = String(who).split(':').map(Number);

            return api.add(id(), 'parties', { ...body, product_party_id: party, ...(site ? { product_site_id: site } : {}) });
        },
    });

    const endRole = (held) => dialog.ask({
        title: said('endRole'),
        body: t('legal.shared.endIntro'),
        action: t('legal.shared.end'),
        fields: [day('effective_to', t('legal.shared.lastDay'), { start: today(), required: true, wide: true })],
        send: (body) => api.change(id(), 'parties', held.id, body),
    });

    /** Certificates of the sites this product is made at which nobody has read for it here yet. */
    const cover = () => dialog.ask(async () => {
        const sites = new Set(file.value.parties.filter((held) => held.in_force && held.site).map((held) => held.site.id));
        const covered = new Set(file.value.site_certification.certificates.map((row) => row.id));
        const { data } = await api.parties({ legal_entity_id: file.value.legal_entity_id, per_page: 100 });
        const options = data.flatMap((party) => party.sites).filter((site) => sites.has(site.id)).flatMap((site) => site.certificates)
            .filter((row) => !covered.has(row.id))
            .map((row) => ({ value: row.id, label: inOneLine([row.standard_reference ?? t(`legal.products.parties.kind.${row.kind}`), row.number], locale.value) }));

        if (options.length === 0) {
            useUiStore().toast(said('coverNone'));

            return null;
        }

        return {
            title: said('coverCertificate'),
            body: said('coverCertificateIntro'),
            fields: [
                { key: 'product_site_certificate_id', type: 'choice', label: said('certificate'), options, required: true, wide: true },
                { key: 'note', type: 'long', label: said('whatWasRead') },
            ],
            send: add('site-certificates'),
        };
    }, 'cover');

    const addLabel = () => dialog.ask(async () => {
        const edition = file.value.label.edition ?? 0;
        const versions = (await api.product(file.value.product_id)).data.formulations;

        return {
            title: said('addLabel'),
            body: said('addLabelIntro'),
            size: 'lg',
            fields: [
                {
                    key: 'version', type: 'choice', label: said('labelEdition'), required: true, when: () => edition > 0, start: edition,
                    options: [
                        { value: edition, label: t('legal.products.file.labelSame', { n: edition }) },
                        { value: edition + 1, label: t('legal.products.file.labelNext', { n: edition + 1 }) },
                    ],
                },
                choices.language({ label: said('language'), required: true }),
                { key: 'elements', type: 'several', label: said('shows'), options: named(ELEMENTS, 'element') },
                { key: 'text', type: 'long', label: said('words') },
                {
                    key: 'product_formulation_id', type: 'choice', label: said('labelComposition'), when: () => versions.length > 0, start: file.value.formulation?.id ?? '',
                    options: versions.map((row) => ({ value: row.id, label: t('legal.shared.version', { v: row.version }) })),
                },
                paper(),
            ],
            send: add('labels'),
        };
    }, 'label');

    const addSafety = () => dialog.ask({
        title: said('addSafety'),
        body: said('addSafetyIntro'),
        fields: [
            { key: 'kind', type: 'choice', label: t('legal.shared.kind'), options: named(SAFETY, 'file.safetyKind'), required: true, wide: true },
            { key: 'title', type: 'text', label: said('docTitle'), required: true, wide: true },
            { key: 'reviewed_by', type: 'text', label: said('reviewedBy'), required: true, wide: true },
            day('reviewed_on', said('reviewedOn'), { required: true }),
            day('review_due_on', said('reviewDue')),
            { key: 'summary', type: 'long', label: said('summary') },
            paper(),
        ],
        send: add('safety-documents'),
    });

    const isQuota = (typed) => saidBy(typed.legal_rule_version_id) === 'quota';
    const addLimit = () => dialog.ask({
        title: said('addLimit'),
        body: said('ruleHint'),
        fields: [
            { key: 'legal_rule_version_id', type: 'choice', label: t('legal.shared.rule'), options: rulesAbout('import', 'limitKind'), required: true, wide: true },
            { key: 'summary', type: 'both', label: said('limitSays'), required: 'either' },
            { key: 'quota_quantity', type: 'number', label: said('quota'), when: isQuota },
            { key: 'quota_unit', type: 'text', label: said('quotaUnit'), when: isQuota },
            day('effective_from', t('legal.shared.from'), { start: today(), required: true }),
            day('effective_to', t('legal.shared.until')),
        ],
        send: (body) => api.add(id(), 'import-restrictions', { ...body, kind: saidBy(body.legal_rule_version_id) }),
    });

    const propose = (claim) => dialog.ask({
        title: said('suggest'),
        body: said('suggestIntro'),
        fields: [
            { key: 'legal_rule_version_id', type: 'choice', label: said('verdictRule'), options: rulesAbout('claim', 'verdict'), required: true, wide: true },
            { key: 'reasoning', type: 'long', label: said('reasoning') },
            paper(),
        ],
        send: (body) => api.suggestVerdict(id(), claim.claim_id, { ...body, verdict: saidBy(body.legal_rule_version_id) }),
    });

    /** One step of a decision on a verdict: asked for, carried out, or turned down. */
    const decide = (verdict, step, form, given = {}) => dialog.ask({ ...form, send: (body) => api.verdict(id(), verdict.id, step, { ...given, ...body }) });

    const rests = (subject) => computed(() => file.value?.requirements.rows.some((row) => row.subject === subject) ?? false);

    return reactive({
        mayWrite: computed(() => auth.can('legal.manage_documents')),
        mayDecide: computed(() => auth.can('legal.approve_actions')),
        mayAssign: computed(() => auth.can('legal.manage_obligations')),
        // A limit and a verdict each need a rule in force that says so.
        importRules: rests('import'),
        claimRules: rests('claim'),
        assign,
        renew,
        research,
        addClass,
        correctClass,
        endClass,
        addPaper,
        changePaper,
        addParty,
        endRole,
        cover,
        addLabel,
        addSafety,
        addLimit,
        propose,
        askVerdict: (verdict) => decide(verdict, 'decision-request', {
            title: t('legal.shared.askApproval'), body: t('legal.shared.askIntro'), action: t('legal.shared.ask'), said: t('legal.shared.asked'),
        }),
        approveVerdict: (verdict) => decide(verdict, 'approve', { title: said('approve'), body: said('approveIntro'), action: said('approve') }, { approval_id: verdict.approval.id }),
        rejectVerdict: (verdict) => decide(verdict, 'reject', {
            title: said('rejectTitle'), action: said('reject'), danger: true, fields: [{ key: 'note', type: 'long', label: t('legal.shared.why'), required: true }],
        }),
    });
}
