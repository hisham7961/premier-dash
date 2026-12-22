<script setup>
/*
 * The texts recorded from one source, each with the days it applies and whether rules may quote it.
 *
 * One that was accepted is never edited. A later text is recorded beside it and replaces it.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import ReadWords from './ReadWords.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { choicesOf, daysCovered, TEXT_TONES, textFields } from '../../../lib/legalSources.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    source: { type: Object, required: true },
    /** What a text can be: `{ verification_states, version_kinds }`. */
    meta: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();

const columns = computed(() => [
    { key: 'text', label: t('legal.source.text'), primary: true, prose: true },
    { key: 'applies', label: t('legal.source.applies') },
    { key: 'status', label: t('legal.source.state'), prose: true },
    { key: 'acts', label: '', align: 'end' },
]);

const WAITING = ['draft', 'pending_review'];
function actsOn(version) {
    if (!auth.can('legal.approve_rules')) return [];
    if (WAITING.includes(version.status)) return ['accept', 'reject'];

    return version.status === 'accepted' ? ['withdraw'] : [];
}

/* ── Reading one ───────────────────────────────────────────────────────────────────────── */

const reading = ref(null);
const canBeRead = (version) => Boolean(version.original_text || version.interpretation);
const open = (version) => {
    reading.value = {
        title: version.version_label,
        words: version.original_text ?? version.interpretation,
        note: version.original_text ? null : t('legal.source.interpretationHint'),
    };
};

/* ── Deciding on one, and recording another ────────────────────────────────────────────── */

const doing = ref(null);
const FIELDS = {
    accept: () => [{ key: 'qualification', type: 'text', wide: true, label: t('legal.source.qualification'), hint: t('legal.source.qualificationHint'), required: true }, { key: 'note', type: 'long', label: t('legal.source.note') }],
    reject: () => [{ key: 'note', type: 'long', label: t('legal.source.note') }],
    withdraw: () => [{ key: 'reason', type: 'long', label: t('legal.source.why'), required: true }],
};

const form = computed(() => {
    const { act, version } = doing.value ?? {};
    if (!act) return null;

    if (act === 'record') {
        return {
            title: t('legal.source.recordText'),
            action: t('legal.source.recordText'),
            said: t('legal.source.recorded'),
            size: 'lg',
            fields: textFields({
                mayCopy: props.source.text_is_permitted,
                states: choicesOf(props.meta.verification_states, locale.value),
                kinds: choicesOf(props.meta.version_kinds, locale.value),
                earlier: props.source.versions.filter(({ status }) => status === 'accepted').map(({ id, version_label: label }) => ({ value: String(id), label })),
            }, t),
            send: (body) => api.recordText(props.source.id, body),
        };
    }

    return {
        title: t(`legal.source.${act}Of`, { name: asWritten(version.version_label) }),
        action: t(`legal.source.${act}`),
        body: act === 'reject' ? null : t(`legal.source.${act}Body`),
        danger: act === 'withdraw',
        fields: FIELDS[act](),
        send: (body) => api.decideText(props.source.id, version.id, act, body),
    };
});
</script>

<template>
  <PageSection :title="t('legal.source.texts')" :subtitle="source.versions.length === 0 ? t('legal.source.textsNone') : null" :framed="source.versions.length > 0">
    <template v-if="auth.can('legal.manage_jurisdictions')" #actions>
      <UiButton size="sm" @click="doing = { act: 'record' }">{{ t('legal.source.recordText') }}</UiButton>
    </template>
    <DataTable v-if="source.versions.length > 0" :columns="columns" :rows="source.versions">
      <template #cell-text="{ row }">
        <span class="name"><bdi>{{ row.version_label }}</bdi></span>
        <span class="under">{{ inOneLine([row.article_section && asWritten(row.article_section), said(row.worded.verification_state, locale)], locale) }}</span>
        <span v-if="!row.original_text && row.evidence_reference" class="under"><bdi>{{ row.evidence_reference }}</bdi></span>
      </template>
      <template #cell-applies="{ row }">{{ isolateFigures(daysCovered(row.effective_from, row.effective_to, { t, locale })) }}</template>
      <template #cell-status="{ row }">
        <span class="cell">
          <StatusChip :tone="TEXT_TONES[row.status] ?? 'neutral'" :label="said(row.worded.status, locale)" />
          <span v-if="row.request" class="under">{{ isolateFigures(t('legal.source.requestOpen', { name: asWritten(row.request.asked_by), date: formatDate(row.request.asked_at, locale) })) }}</span>
        </span>
      </template>
      <template #cell-acts="{ row }">
        <span class="acts">
          <UiButton v-if="canBeRead(row)" variant="ghost" size="sm" :aria-label="t('legal.source.readOf', { name: row.version_label })" @click="open(row)">{{ t('legal.source.read') }}</UiButton>
          <UiButton v-for="act in actsOn(row)" :key="act" :variant="act === 'accept' ? 'primary' : 'ghost'" size="sm" :aria-label="t(`legal.source.${act}Of`, { name: row.version_label })" @click="doing = { act, version: row }">{{ t(`legal.source.${act}`) }}</UiButton>
        </span>
      </template>
    </DataTable>
    <ReadWords :text="reading" @close="reading = null" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.name { font-weight: 600; }
.cell { display: inline-block; }
.under { display: block; margin-block-start: 2px; font-size: 12.5px; font-weight: 450; line-height: 1.6; color: var(--text-muted); }
.acts { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: 4px 8px; }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
