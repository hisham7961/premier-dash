<script setup>
/*
 * For each country and place: what is on record, how much of it a person compared with the official
 * text, and who signed for it.
 *
 * Adding a source certifies nothing. A place with nothing on record is unknown, and says so.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    places: { type: Array, required: true },
    maySign: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();

const columns = computed(() => [
    { key: 'place', label: t('legal.source.place'), primary: true },
    { key: 'on', label: t('legal.source.onRecord') },
    { key: 'compared', label: t('legal.source.compared') },
    { key: 'signature', label: t('legal.source.signature') },
    { key: 'acts', label: '', align: 'end' },
]);
const TONES = { certified: 'positive', lapsed: 'warning', uncertified: 'neutral', unknown: 'neutral' };

const nameOf = (row) => inLocale(row.jurisdiction, 'name', locale.value);
const count = (n) => formatNumber(n, { locale: locale.value });
const onRecord = ({ sources }) => formatList([
    sources.total === 0 ? t('legal.source.noSource') : tn('legal.source.sourcesOf', sources.total),
    sources.stale > 0 ? tn('legal.source.lateOf', sources.stale) : null,
], locale.value);
const textsOf = ({ texts }) => Object.values(texts).reduce((sum, n) => sum + n, 0);

/** Who signed, and who is asking for the next signature. */
const aboutIt = ({ certification: signed, request }) => [
    signed && t('legal.source.signedBy', { name: asWritten(signed.by), qualification: asWritten(signed.qualification), date: formatDate(signed.at, locale.value) }),
    request && t('legal.source.signAskedBy', { name: asWritten(request.asked_by), date: formatDate(request.asked_at, locale.value) }),
].filter(Boolean);

/** A signature is for texts that were accepted. Where there is none, there is nothing to sign for. */
const mayBeSigned = (row) => props.maySign && ['uncertified', 'lapsed'].includes(row.state.code) && textsOf(row) > row.texts.unknown;

const doing = ref(null);
const form = computed(() => {
    const { act, row } = doing.value ?? {};
    if (!act) return null;

    const note = { key: 'note', type: 'long', label: t('legal.source.note') };

    return act === 'sign' ? {
        title: t('legal.source.signFor', { place: asWritten(nameOf(row)) }),
        action: t('legal.source.sign'),
        body: t('legal.source.signBody'),
        said: t('legal.source.signed'),
        fields: [{ key: 'qualification', type: 'text', wide: true, label: t('legal.source.qualification'), hint: t('legal.source.qualificationHint'), required: true }, note],
        send: (body) => api.sign(row.jurisdiction.id, body),
    } : {
        title: t('legal.source.askToSignFor', { place: asWritten(nameOf(row)) }),
        action: t('legal.source.askToSign'),
        said: t('legal.source.askedToSign'),
        fields: [note],
        send: (body) => api.askToSign(row.jurisdiction.id, body),
    };
});
</script>

<template>
  <PageSection :title="t('legal.source.places')" :subtitle="t('legal.source.placesIntro')" framed>
    <DataTable :columns="columns" :rows="places.map((row) => ({ ...row, id: row.jurisdiction.id }))">
      <template #cell-place="{ row }"><bdi>{{ nameOf(row) }}</bdi></template>
      <template #cell-on="{ row }">{{ isolateFigures(onRecord(row)) }}</template>
      <template #cell-compared="{ row }">
        <template v-if="textsOf(row) > 0">{{ isolateFigures(t('legal.source.comparedOf', { n: count(row.texts.human_verified), total: count(textsOf(row)) })) }}</template>
        <span v-else class="quiet">{{ t('legal.source.noTexts') }}</span>
      </template>
      <template #cell-signature="{ row }">
        <span class="cell">
          <StatusChip :tone="TONES[row.state.code] ?? 'neutral'" :label="said(row.worded.state, locale)" />
          <span v-for="line in aboutIt(row)" :key="line" class="under">{{ isolateFigures(line) }}</span>
        </span>
      </template>
      <template #cell-acts="{ row }">
        <span class="acts">
          <UiButton v-if="mayBeSigned(row) && !row.request" variant="ghost" size="sm" :aria-label="t('legal.source.askToSignFor', { place: nameOf(row) })" @click="doing = { act: 'ask', row }">{{ t('legal.source.askToSign') }}</UiButton>
          <UiButton v-if="mayBeSigned(row)" size="sm" :aria-label="t('legal.source.signFor', { place: nameOf(row) })" @click="doing = { act: 'sign', row }">{{ t('legal.source.sign') }}</UiButton>
        </span>
      </template>
    </DataTable>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.cell { display: inline-block; }
.under { display: block; margin-block-start: 4px; font-size: 12.5px; font-weight: 450; line-height: 1.6; color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.acts { display: inline-flex; justify-content: flex-end; gap: 4px 8px; white-space: nowrap; }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
