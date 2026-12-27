<script setup>
/*
 * Forms of company side by side, and what the rules ask of each.
 *
 * What no rule says is written as not said, because an empty box reads as a form without a limit. A
 * matter no rule here speaks of at all is named once beneath, in place of a column of nothing.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { VERSION_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the server describes them, for a place on a day or in one version of a pack. */
    forms: { type: Array, required: true },
    /** The place they are read for: one that comes of the law around it says so. */
    placeId: { type: Number, default: null },
    /** Whether they are the ones in force. The forms of a version that is still being written say how far each is. */
    inForce: { type: Boolean, default: true },
});

const { t, tn, locale } = useI18n();

const rows = computed(() => props.forms.map((form) => ({
    ...form,
    id: form.rule?.rule_version_id ?? form.version_id,
    asked: Object.fromEntries(form.limits.map(({ field, value }) => [field, value])),
})));

/** Every matter by the name the server gives it, in its order, and whether any form here is asked it. */
const matters = computed(() => {
    const named = new Map();
    for (const form of props.forms) {
        for (const { field, label } of form.limits) named.set(field, { field, label, isAsked: true });
        for (const { field, ...label } of form.not_said) if (!named.has(field)) named.set(field, { field, label, isAsked: false });
    }

    return [...named.values()];
});
const asked = computed(() => matters.value.filter(({ isAsked }) => isAsked));
const unsaid = computed(() => matters.value.filter(({ isAsked }) => !isAsked).map(({ label }) => said(label, locale.value)));

const columns = computed(() => [
    { key: 'name', label: t('legal.place.form.one'), primary: true, prose: true },
    ...asked.value.map(({ field, label }) => ({ key: field, label: said(label, locale.value) })),
    { key: 'texts', label: t('legal.place.behind'), prose: true },
]);

const addressOf = (row) => ({ name: 'legal.rule', params: { version: row.id } });
const textName = (text) => [asWritten(inLocale(text, 'name', locale.value)), asWritten(text.article)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
</script>

<template>
  <DataTable :columns="columns" :rows="rows">
    <template #cell-name="{ row }">
      <OpenableName :to="addressOf(row)" class="name"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></OpenableName>
      <span v-if="row.place && placeId !== null && row.place.id !== placeId" class="under">{{ t('legal.place.form.lawOf', { place: inLocale(row.place, 'name', locale) }) }}</span>
      <span v-if="row.only_where" class="under">{{ t('legal.place.form.onlySome') }}</span>
      <StatusChip v-if="!inForce" :tone="VERSION_TONES[row.standing.code] ?? 'neutral'" :label="said(row.standing, locale)" />
    </template>
    <template v-for="{ field } in asked" :key="field" #[`cell-${field}`]="{ row }">
      <template v-if="row.asked[field]">{{ isolateFigures(said(row.asked[field], locale)) }}</template>
      <span v-else class="unsaid">{{ t('legal.place.form.notSaid') }}</span>
    </template>
    <template #cell-texts="{ row }">
      <template v-if="row.sources">
        <OpenableName v-for="text in row.sources" :key="text.source_version_id" :to="text.to" class="text"><bdi>{{ textName(text) }}</bdi></OpenableName>
      </template>
      <template v-else-if="row.cites > 0">{{ isolateFigures(tn('legal.place.form.cites', row.cites)) }}</template>
      <span v-if="row.sources?.length === 0 || row.cites === 0" class="unsaid">{{ t('legal.place.noSource') }}</span>
    </template>
  </DataTable>
  <p v-if="unsaid.length > 0" class="more">{{ t('legal.place.form.noneSays', { fields: formatList(unsaid, locale) }) }}</p>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.unsaid { color: var(--text-muted); }
.text { display: block; color: var(--brand-ink); overflow-wrap: anywhere; }
.more { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
