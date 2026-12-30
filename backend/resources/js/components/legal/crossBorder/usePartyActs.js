/*
 * Who is related to an entity, what is known about them, which rows of two ledgers are one movement,
 * and the links that let two of the owner's entities be read side by side.
 */
import { crossBorder as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDatedRecordActs } from '../../../composables/useDatedRecordActs.js';
import { useAuthStore } from '../../../stores/auth.js';
import { choices as listed, today } from '../../../lib/legalRisk.js';
import { PARTY_BASES, PARTY_FACTS } from '../../../lib/crossBorder.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

export function usePartyActs(dialog, entity) {
    const { t, locale } = useI18n();
    const auth = useAuthStore();
    const choices = useChoices();
    const dated = useDatedRecordActs(dialog);

    const against = () => ({ key: 'checked_against', type: 'text', label: t('legal.shared.checkedAgainst'), hint: t('legal.industries.form.againstHint'), wide: true });
    const since = () => ({ key: 'effective_from', type: 'date', label: t('legal.crossBorder.supply.since'), required: true });
    /* Every entity of the owner that this person holds, and not only those of the companies selected. */
    const ours = async () => (await api.links()).meta.entities.map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }));
    const others = async () => (await ours()).filter((one) => one.value !== String(entity.value));

    /* A contact is found by name, so only somebody who may see the names is asked for one. */
    const contact = (held) => ({
        key: 'partner_id',
        type: 'pick',
        label: t('legal.crossBorder.party.contact'),
        hint: t('legal.crossBorder.party.contactHint'),
        options: held?.counterparty ? [{ value: held.counterparty.id, label: held.counterparty.name }] : [],
        search: async (words) => (words.length < 2 ? [] : (await api.counterparties(entity.value, { search: words })).data
            .map((row) => ({ value: row.id, label: row.name, note: row.country_code ? countryName(row.country_code, locale.value) : null }))),
    });

    const line = (row) => [
        asWritten(row.name),
        formatDate(row.on, locale.value),
        row.amount ? `${formatDecimal(row.amount.amount, { decimals: row.amount.decimals, locale: locale.value })}\u00a0${row.amount.currency}` : null,
    ].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

    /** Which two companies a link opens to each other, and what for. */
    const between = ({ entities, purpose }) => {
        const [one, other] = entities.map((entity) => asWritten(inLocale(entity, 'name', locale.value)));

        return { about: t('legal.crossBorder.link.between', { one, other }), note: asWritten(purpose) };
    };

    return {
        /** @param {object|null} held the entry a correction takes the place of */
        declare: (held = null) => dialog.ask(async () => ({
            title: t(held ? 'legal.crossBorder.party.correct' : 'legal.crossBorder.party.declare'),
            body: t('legal.crossBorder.party.declareIntro'),
            size: 'lg',
            held: held === null ? { effective_from: today() } : {
                ...held,
                partner_id: held.counterparty?.id ?? '',
                counterparty_legal_entity_id: held.entity ? String(held.entity.id) : '',
            },
            fields: [
                { key: 'name', type: 'text', label: t('legal.crossBorder.party.theirName'), required: true, wide: true },
                ...(auth.can('legal.view_sensitive_parties') ? [contact(held)] : []),
                { key: 'counterparty_legal_entity_id', type: 'choice', label: t('legal.crossBorder.party.entity'), options: await others(), wide: true },
                { key: 'basis', type: 'choice', label: t('legal.crossBorder.party.why'), options: listed(PARTY_BASES, t, 'legal.crossBorder.party.basis'), required: true },
                since(),
                { key: 'basis_note', type: 'text', label: t('legal.crossBorder.party.basisNote'), wide: true },
                choices.paper(entity.value),
                against(),
            ],
            send: (body) => api.recordParty(entity.value, { ...body, ...(held ? { replaces_id: held.id } : {}) }),
        }), 'party'),

        confirm: (party) => dated.confirm((body) => api.confirmParty(entity.value, party.id, body), asWritten(party.name)),
        end: (party) => dated.end((body) => api.endParty(entity.value, party.id, body), asWritten(party.name)),
        refuse: (party) => dated.refuse(party, (body) => api.endParty(entity.value, party.id, body), asWritten(party.name)),

        learn: (party) => dialog.ask({
            title: t('legal.crossBorder.party.addFact'),
            body: t('legal.crossBorder.party.factsNote'),
            held: { effective_from: today(), kind: PARTY_FACTS[0] },
            fields: [
                { key: 'kind', type: 'choice', label: t('legal.shared.kind'), options: listed(PARTY_FACTS, t, 'legal.crossBorder.party.factKind'), required: true, wide: true },
                choices.country({ required: true, wide: true, when: ({ kind }) => kind !== 'beneficial_owner' }),
                { key: 'holds', type: 'yes_no', label: t('legal.crossBorder.party.itsOwn'), required: true, wide: true, when: ({ kind }) => kind === 'beneficial_owner' },
                since(),
                choices.paper(entity.value),
                against(),
            ],
            send: (body) => api.recordPartyFact(entity.value, party.id, body),
        }),
        confirmFact: (party, fact) => dated.confirm((body) => api.confirmPartyFact(entity.value, party.id, fact.id, body), fact.says, asWritten(party.name)),
        endFact: (party, fact) => dated.end((body) => api.endPartyFact(entity.value, party.id, fact.id, body), fact.says, asWritten(party.name)),

        /**
         * @param {object} row one of the rows of a flow, with one side missing or two that a person reads otherwise
         * @param {Array<object>} open the rows of the same flow that miss the side this one has
         */
        pair: (party, row, open) => {
            const mine = row.ours ?? row.theirs;
            const [here, there] = row.ours ? ['ours', 'theirs'] : ['theirs', 'ours'];

            return dialog.ask({
                title: t('legal.crossBorder.ledger.pairTitle'),
                about: line(mine),
                body: t('legal.crossBorder.ledger.pairIntro'),
                action: t('legal.crossBorder.ledger.pair'),
                fields: [
                    { key: 'other', type: 'choice', label: t('legal.crossBorder.ledger.otherEnd'), options: open.map((one) => ({ value: String(one[there].id), label: line(one[there]) })), required: true, wide: true },
                    { key: 'note', type: 'text', label: t('legal.shared.note'), wide: true },
                ],
                send: ({ other, ...body }) => api.pair(entity.value, party.id, { ...body, what: mine.what, [here]: mine.id, [there]: Number(other) }),
            });
        },
        unpair: (party, row) => dialog.ask({
            title: t('legal.crossBorder.ledger.unpair'),
            about: [row.ours, row.theirs].filter(Boolean).map(line),
            body: t('legal.crossBorder.ledger.unpairIntro'),
            action: t('legal.crossBorder.ledger.unpair'),
            send: () => api.unpair(entity.value, party.id, row.link_id),
        }),

        askLink: () => dialog.ask(async () => {
            const entities = await ours();

            return {
                title: t('legal.crossBorder.link.ask'),
                body: t('legal.crossBorder.link.askIntro'),
                action: t('legal.shared.ask'),
                held: { legal_entity_id: String(entity.value) },
                fields: [
                    { key: 'legal_entity_id', type: 'choice', label: t('legal.crossBorder.link.one'), options: entities, required: true, wide: true },
                    { key: 'counterparty_legal_entity_id', type: 'choice', label: t('legal.crossBorder.link.other'), options: entities, required: true, wide: true },
                    { key: 'purpose', type: 'text', label: t('legal.crossBorder.link.purpose'), required: true, wide: true },
                ],
                send: (body) => api.askLink(body),
                said: t('legal.shared.asked'),
            };
        }, 'link'),
        approveLink: (link) => dialog.ask({
            title: t('legal.crossBorder.link.approve'),
            ...between(link),
            body: t('legal.crossBorder.link.approveIntro'),
            action: t('legal.crossBorder.link.approve'),
            send: () => api.approveLink(link.id, { approval_id: link.approval.id }),
        }),
        revokeLink: (link) => dialog.ask({
            title: t('legal.crossBorder.link.revoke'),
            ...between(link),
            body: t('legal.crossBorder.link.revokeIntro'),
            action: t('legal.crossBorder.link.revoke'),
            danger: true,
            fields: [{ key: 'because', type: 'text', label: t('legal.crossBorder.link.because'), required: true, wide: true }],
            send: (body) => api.revokeLink(link.id, body),
        }),
    };
}

