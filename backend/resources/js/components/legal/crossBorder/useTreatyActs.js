/*
 * What can be done with a treaty: record it, enter a version from its text, have the version
 * checked, put it in force on somebody else's approval, and withdraw it.
 */
import { crossBorder as api, legalChoices } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { choices as listed, today } from '../../../lib/legalRisk.js';
import { PAYMENT_KINDS, RELIEF_METHODS } from '../../../lib/crossBorder.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

export function useTreatyActs(dialog) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const word = (key) => t(`legal.crossBorder.treaty.${key}`);
    /** Which version of which treaty it is done to, under the name of the act. */
    const its = (treaty, version) => inOneLine([inLocale(treaty, 'title', locale.value), asWritten(version?.version_label)], locale.value);
    const step = (treaty, version, name, spec) => dialog.ask({ about: its(treaty, version), ...spec, send: (body) => api.versionStep(treaty.id, version.id, name, { ...body, ...(spec.with ?? {}) }) });

    const versionFields = (source) => [
        { key: 'version_label', type: 'text', label: word('label'), required: true },
        { key: 'effective_from', type: 'date', label: word('from'), required: true },
        choices.acceptedText({ label: word('source'), options: source ? [{ value: source.legal_source_version_id, label: source.name }] : [] }),
        { key: 'effective_to', type: 'date', label: word('until') },
        { key: 'relief_method', type: 'choice', label: word('reliefMethod'), options: listed(RELIEF_METHODS, t, 'legal.crossBorder.treaty.relief') },
        { key: 'relief_article', type: 'text', label: word('reliefArticle') },
        {
            key: 'rates', type: 'rows', label: word('rates'), add: word('addRate'), wide: true,
            of: [
                { key: 'payment_kind', type: 'choice', label: word('payment'), options: listed(PAYMENT_KINDS, t, 'legal.crossBorder.payment'), required: true },
                { key: 'article', type: 'text', label: word('article'), required: true },
                { key: 'rate_percent', type: 'percent', label: `${word('rate')} (%)`, required: true },
                { key: 'minimum_shareholding_percent', type: 'percent', label: `${word('holding')} (%)` },
                { key: 'requires_beneficial_owner', type: 'yes_no', label: word('owner') },
                { key: 'condition_note', type: 'text', label: word('condition') },
            ],
        },
        { key: 'notes', type: 'long', label: t('legal.shared.note') },
    ];

    return {
        record: () => dialog.ask(async () => ({
            title: word('record'),
            body: word('recordIntro'),
            size: 'lg',
            fields: [
                { key: 'title', type: 'both', label: word('name'), required: true },
                { key: 'code', type: 'text', label: word('code'), hint: word('codeHint'), required: true, wide: true },
                {
                    key: 'jurisdiction_ids', type: 'several', label: word('countries'), required: true, wide: true,
                    options: placeOptions((await legalChoices.places()).data.filter((place) => place.level === 'country'), locale.value).map(({ value, label }) => ({ value: String(value), label })),
                },
            ],
            send: ({ jurisdiction_ids: places, ...body }) => api.recordTreaty({ ...body, jurisdiction_ids: places.map(Number) }),
        }), 'treaty'),

        draft: (treaty) => dialog.ask({
            title: word('addVersion'),
            about: its(treaty),
            body: word('versionIntro'),
            size: 'lg',
            held: { effective_from: today() },
            fields: versionFields(null),
            send: (body) => api.draftVersion(treaty.id, { rates: [], ...body }),
        }),
        change: (treaty, version) => dialog.ask({
            title: word('changeVersion'),
            about: its(treaty, version),
            body: word('versionIntro'),
            size: 'lg',
            held: { ...version, legal_source_version_id: version.source?.legal_source_version_id },
            fields: versionFields(version.source),
            send: (body) => api.changeVersion(treaty.id, version.id, { rates: [], ...body }),
        }),

        verify: (treaty, version) => step(treaty, version, 'verification', { title: word('verify'), body: word('verifyIntro'), action: word('verify') }),
        ask: (treaty, version) => step(treaty, version, 'activation-request', { title: t('legal.shared.askApproval'), body: word('askIntro'), action: t('legal.shared.ask'), said: t('legal.shared.asked') }),
        activate: (treaty, version) => step(treaty, version, 'activation', { title: word('activate'), body: word('activateIntro'), action: word('activate'), with: { approval_id: version.approval.id } }),
        withdraw: (treaty, version) => step(treaty, version, 'withdrawal', {
            title: word('withdraw'),
            body: word('withdrawIntro'),
            action: word('withdraw'),
            danger: true,
            fields: [{ key: 'because', type: 'text', label: word('because'), required: true, wide: true }],
        }),
    };
}
