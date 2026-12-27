<script setup>
/* Changed texts, one to a row: what moved in it, from which day, whom it concerns and who has it. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { howItDiffers, placeName } from '../../../lib/legalSources.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    changes: { type: Array, required: true },
    /** They are all of one source, so a row is named by the day it was found on. */
    ofOne: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const columns = computed(() => [
    { key: 'text', label: t(props.ofOne ? 'legal.change.change' : 'legal.change.text'), primary: true, prose: true },
    { key: 'what', label: t('legal.change.what') },
    { key: 'takes_effect_on', label: t('legal.change.from'), nowrap: true },
    { key: 'whom', label: t('legal.change.whom') },
    { key: 'with', label: t('legal.change.with') },
]);

const addressOf = (row) => ({ name: 'legal.change', params: { change: row.id } });
const day = (value) => formatDate(value, locale.value);
const found = (row) => t('legal.change.foundOn', { date: day(row.detected_at) });

/** Who has it now, or who settled it and how. */
function heldBy(row) {
    if (row.state.code !== 'open') {
        return t(`legal.change.${row.state.code}By`, { name: asWritten(row.decided_by), date: day(row.decided_at) });
    }
    const { assignee, target_on: by } = row.task ?? {};
    if (!assignee) return t('legal.source.nobody');

    return by ? t('legal.change.byDay', { name: asWritten(assignee.name), date: day(by) }) : asWritten(assignee.name);
}
</script>

<template>
  <DataTable :columns="columns" :rows="changes" :row-to="addressOf">
    <template #cell-text="{ row }">
      <OpenableName :to="addressOf(row)" class="name" @click.stop>{{ ofOne ? isolateFigures(found(row)) : inLocale(row.source, 'name', locale) }}</OpenableName>
      <StatusChip v-if="!ofOne && row.source.review_state?.code === 'observed'" tone="info" :label="t('legal.lawSearch.found.states.observed')" />
      <span v-if="!ofOne" class="under">{{ isolateFigures(inOneLine([placeName(row.source, locale), found(row)], locale)) }}</span>
    </template>
    <template #cell-what="{ row }">
      <span class="cell">
        {{ isolateFigures(howItDiffers(row.size, { t, tn, locale })) }}
        <span class="under">{{ said(row.kind, locale) }}</span>
      </span>
    </template>
    <template #cell-takes_effect_on="{ value }">
      <bdi v-if="value">{{ day(value) }}</bdi>
      <span v-else class="quiet">{{ t('legal.change.noDay') }}</span>
    </template>
    <template #cell-whom="{ row }">{{ row.entities_concerned === 0 ? t('legal.change.noEntity') : isolateFigures(tn('legal.change.entities', row.entities_concerned)) }}</template>
    <template #cell-with="{ row }">{{ isolateFigures(heldBy(row)) }}</template>
  </DataTable>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.cell { display: inline-block; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
