<script setup>
/*
 * One place's law subject by subject: what stands, the version behind it, the rules in it, and when
 * they were last read against their texts. A subject with nothing on record is not in this table.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { amidLine, asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { lastRead, SUBJECT_TONES, versionLine } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Rows of the coverage of a place. */
    subjects: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const words = computed(() => ({ t, tn, locale: locale.value }));

/** What waits for somebody first, then what is no longer or not yet the law, then the rest as they are arranged. */
const place = (subject) => (subject.waiting ? 0 : subject.standing.code === 'in_force' ? 2 : 1);
const rows = computed(() => props.subjects.map((subject) => ({ ...subject, id: subject.topic })).sort((a, b) => place(a) - place(b)));
const columns = computed(() => [
    { key: 'name', label: t('legal.place.subject'), primary: true, prose: true },
    { key: 'standing', label: t('legal.place.standing') },
    { key: 'rules', label: t('legal.place.rules'), prose: true },
    { key: 'read', label: t('legal.place.behind'), prose: true },
]);
const addressOf = (row) => ({ name: 'legal.pack', params: { pack: row.pack_id }, query: row.waiting ? { version: row.waiting.version_id } : {} });

/** "3 in force, 1 draft". */
const rulesOf = (row) => formatList(row.rules.map((one) => t('legal.place.rulesOf', { n: formatNumber(one.count, { locale: locale.value }), standing: amidLine(said(one, locale.value)) })), locale.value);
/** The texts behind it by name, each once however many of its passages were taken, and past the first few how many more. */
const FEW = 3;
const sourcesOf = (row) => {
    const names = [...new Set(row.sources.map((source) => inLocale(source, 'name', locale.value)))];
    const more = names.length - FEW;

    return formatList([...names.slice(0, more > 1 ? FEW : names.length).map(asWritten), more > 1 && tn('legal.place.moreTexts', more)].filter(Boolean), locale.value);
};
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :most="8" :row-to="addressOf">
    <template #cell-name="{ row }">
      <OpenableName :to="addressOf(row)" class="name" @click.stop><bdi>{{ said(row.name, locale) }}</bdi></OpenableName>
      <span v-if="row.test_only" class="under">{{ t('legal.law.invented') }}</span>
    </template>
    <template #cell-standing="{ row }">
      <span class="cell">
        <StatusChip :tone="SUBJECT_TONES[row.standing.code] ?? 'neutral'" :label="said(row.standing, locale)" />
        <span v-if="row.version_label" class="under">{{ isolateFigures(versionLine(row, words)) }}</span>
        <span v-if="row.waiting" class="under">{{ t('legal.place.waiting', { name: asWritten(row.waiting.version_label), standing: said(row.waiting.standing, locale) }) }}</span>
      </span>
    </template>
    <template #cell-rules="{ row }">
      <span v-if="row.rules.length > 0">{{ isolateFigures(rulesOf(row)) }}</span>
      <span v-else class="quiet">{{ t('legal.place.noRules') }}</span>
      <span v-if="row.proposed_by_a_model > 0" class="under">{{ isolateFigures(tn('legal.place.byModel', row.proposed_by_a_model)) }}</span>
    </template>
    <template #cell-read="{ row }">
      <span v-if="row.sources.length > 0">{{ sourcesOf(row) }}</span>
      <span v-if="lastRead(row, words)" :class="row.sources.length > 0 ? 'under' : 'quiet'">{{ isolateFigures(lastRead(row, words)) }}</span>
    </template>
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
