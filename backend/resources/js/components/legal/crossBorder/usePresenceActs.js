/* What can be recorded about people and premises in another country, and what is concluded from them. */
import { crossBorder as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDatedRecordActs } from '../../../composables/useDatedRecordActs.js';
import { useUiStore } from '../../../stores/ui.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { asWritten } from '../../../lib/bilingual.js';
import { choices as listed, today } from '../../../lib/legalRisk.js';
import { PRESENCE_KINDS } from '../../../lib/crossBorder.js';
import { useI18n } from '../../../i18n/index.js';

const RECORDED = ['kind', 'description', 'has_premises', 'personnel_count', 'days_present', 'agent_concludes_contracts'];

export function usePresenceActs(dialog, entity) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const dated = useDatedRecordActs(dialog);

    const words = () => [
        { key: 'conclusion', type: 'choice', label: t('legal.crossBorder.presence.conclusionLabel'), options: listed(['not_established', 'established'], t, 'legal.crossBorder.presence.conclusion'), required: true, wide: true },
        { key: 'why', type: 'long', label: t('legal.crossBorder.presence.reasons'), required: true },
    ];

    return {
        /** @param {object|null} held the record a correction takes the place of */
        record: (held = null) => dialog.ask(async () => ({
            title: t(held ? 'legal.crossBorder.presence.correct' : 'legal.crossBorder.presence.record'),
            body: t('legal.crossBorder.presence.recordIntro'),
            size: 'lg',
            held: { effective_from: held?.effective_from ?? today(), jurisdiction_id: held ? String(held.jurisdiction_id) : '', ...Object.fromEntries(RECORDED.map((key) => [key, held?.[key]])) },
            fields: [
                await choices.place({ label: t('legal.shared.country'), required: true }),
                { key: 'kind', type: 'choice', label: t('legal.crossBorder.presence.kindLabel'), options: listed(PRESENCE_KINDS, t, 'legal.crossBorder.presence.kind'), required: true },
                { key: 'description', type: 'text', label: t('legal.crossBorder.presence.what'), wide: true },
                { key: 'personnel_count', type: 'number', label: t('legal.crossBorder.field.personnel_count') },
                { key: 'days_present', type: 'number', label: t('legal.crossBorder.field.days_present') },
                { key: 'has_premises', type: 'yes_no', label: t('legal.crossBorder.field.has_premises') },
                { key: 'agent_concludes_contracts', type: 'yes_no', label: t('legal.crossBorder.field.agent_concludes_contracts') },
                { key: 'effective_from', type: 'date', label: t('legal.crossBorder.supply.since'), required: true },
                { key: 'checked_against', type: 'text', label: t('legal.shared.checkedAgainst'), hint: t('legal.industries.form.againstHint'), wide: true },
            ],
            send: (body) => api.recordPresence(entity.value, { ...body, ...(held ? { replaces_id: held.id } : {}) }),
        }), 'presence'),

        confirm: (presence) => dated.confirm((body) => api.confirmPresence(entity.value, presence.id, body), presence.says),
        end: (presence) => dated.end((body) => api.endPresence(entity.value, presence.id, body), presence.says),
        refuse: (presence) => dated.refuse(presence, (body) => api.endPresence(entity.value, presence.id, body), presence.says),

        /** @param {string} country the name of the country the answer is about, which lies under the window */
        askConclusion: (answer, country) => dialog.ask({
            title: t('legal.crossBorder.presence.askConclusion'),
            about: country,
            body: t('legal.crossBorder.presence.askConclusionIntro'),
            action: t('legal.shared.ask'),
            fields: words(),
            send: (body) => api.askConclusion(entity.value, answer.id, body),
            said: t('legal.shared.asked'),
        }),

        /* The approval is for certain words, so those are the ones recorded and nobody types them again. */
        conclude: (answer, country) => {
            const { id, asked } = answer.approval;

            return dialog.ask({
                title: t('legal.crossBorder.presence.conclude'),
                about: country,
                body: t('legal.crossBorder.presence.concludeIntro', { what: t(`legal.crossBorder.presence.conclusion.${asked.conclusion}`), why: asWritten(asked.why) }),
                action: t('legal.crossBorder.presence.conclude'),
                send: () => api.conclude(entity.value, answer.id, { ...asked, approval_id: id }),
            });
        },

        ask: async (country, after) => {
            const ui = useUiStore();
            try {
                await api.askPresence(entity.value, { jurisdiction_id: country });
                ui.toast(t('legal.crossBorder.answer.asked'), 'positive');
                await after();
            } catch (error) {
                ui.toast(refusalsOf(error, t, locale.value)[0], 'danger');
            }
        },
    };
}
