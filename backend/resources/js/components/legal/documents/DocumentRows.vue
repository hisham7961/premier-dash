<script setup>
/*
 * Papers, a row each: what it is, when it ends, whether its file was read, and how much of it still
 * waits for somebody.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { endsIn, fileKey, inLanguage, isShut, kindText, nameOf, titleOf } from '../../../lib/legalWords.js';
import { companyOf, withCompany } from '../../../lib/everyCompany.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useQuietColumns } from '../../../composables/useQuietColumns.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** The papers are of several companies, so each row names its own. */
    several: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const words = useLegalVocabulary();
const route = useRoute();

/** An audit report has no end date to be missing, nor has a contract nobody signed, so their rows do not say that they lack one. */
const mayEnd = (row) => row.expiry?.expires_on || (row.state !== 'draft' && (words.read('documents')?.expirable_categories ?? []).includes(row.classification));
const hasEnd = (row) => Boolean(!row.withheld && mayEnd(row));

const isRead = (row) => fileKey(row) === 'extracted';
/** A file that was read and has nothing else to say for itself. */
const usual = (row) => isRead(row) && !isShut(row) && !row.is_privileged && !row.legal_hold && !row.content_flags?.length && row.state === 'active';
/** What became of its file. That most were read is said once beneath, and the marks stand alone; the column stays while a row has one. */
const fileWord = (row) => t(`legal.document.file.${fileKey(row)}`);
const sharedWord = (row) => (isRead(row) && (usual(row) || !props.rows.every(isRead)) ? fileWord(row) : `${row.id}`);
const { columns, same, isUsual } = useQuietColumns(() => withCompany([
    { key: 'title', label: t('legal.document.column.name'), primary: true, prose: true },
    // Letters and reports have no end: where none of the papers in view has one, no empty column stands for it.
    props.rows.some(hasEnd) && { key: 'ends', label: t('legal.document.column.ends') },
    { key: 'file', label: t('legal.document.column.file'), of: sharedWord, usual: true },
    { key: 'to_check', label: t('legal.document.column.toCheck'), numeric: true, width: '104px' },
].filter(Boolean), props.several, t('legal.frame.company')), () => props.rows);
const isSpared = computed(() => props.rows.some((row) => isUsual('file', row)));

/** A paper this reader may not open stays where it is when its row is pressed. */
const open = (row) => (row.withheld
    ? route.fullPath
    : { name: 'legal.document', params: { document: row.id }, query: { entity: row.legal_entity_id } });

/** It stands in the place of a title that is withheld, for ten rows named "withheld" are ten times the same name. */
const kindOf = (row) => kindText(row, words.label('documents', 'category_labels', row.classification), t);

const foundIn = (row) => t('legal.document.matched', {
    places: formatList(row.matched_in.map((place) => t(`legal.document.matchedIn.${place}`)), locale.value),
});
const ending = (row) => endsIn(row.expiry, { t, tn });
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="open">
    <template #cell-title="{ row }">
      <p v-if="row.withheld" class="withheld">{{ inLanguage(locale, row.reason, row.reason_ar) }}</p>
      <template v-else>
        <OpenableName :to="open(row)" class="name" @click.stop>
          <bdi v-if="titleOf(row, locale)">{{ titleOf(row, locale) }}</bdi>
          <template v-else>{{ kindOf(row) }}</template>
        </OpenableName>
        <div class="about">
          <div>{{ titleOf(row, locale) ? kindOf(row) : t('legal.document.nameWithheld') }}</div>
          <div v-if="row.reference && !row.masked"><bdi>{{ row.reference }}</bdi></div>
          <div v-if="row.authority"><bdi>{{ nameOf(row.authority, locale) }}</bdi></div>
        </div>
        <p v-if="row.matched_in?.length" class="about">{{ foundIn(row) }}</p>
      </template>
    </template>

    <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>

    <template #cell-ends="{ row }">
      <div v-if="hasEnd(row)" class="stack">
        <div v-if="row.expiry?.expires_on" class="figures">{{ isolateFigures(formatDate(row.expiry.expires_on, locale)) }}</div>
        <div class="figures quiet" :class="ending(row).tone ? `tone--${ending(row).tone}` : null">{{ isolateFigures(ending(row).text) }}</div>
      </div>
      <span v-else class="quiet usual" />
    </template>

    <template #cell-file="{ row }">
      <span v-if="row.withheld" class="usual" />
      <div v-else class="stack" :class="{ usual: usual(row) }">
        <StatusChip v-if="row.extraction_state === 'quarantined'" tone="danger" :label="t('legal.document.file.quarantined')" />
        <StatusChip v-else-if="row.scan_state === 'waiting'" tone="warning" :label="t('legal.document.file.unscanned')" />
        <div v-else :class="{ quiet: isRead(row), 'sr-only': isSpared && isRead(row) }">{{ fileWord(row) }}</div>
        <StatusChip v-if="row.is_privileged" tone="info" :label="t('legal.document.privileged.chip')" />
        <StatusChip v-if="row.legal_hold" tone="info" :label="t('legal.document.file.held')" />
        <StatusChip v-if="row.content_flags?.length" tone="warning" :label="t('legal.document.file.instructions')" />
        <StatusChip v-if="row.state !== 'active'" :label="t(`legal.document.state.${row.state}`)" />
      </div>
    </template>

    <template #cell-to_check="{ row }">
      <span v-if="row.to_check > 0" class="tone--warning">{{ formatNumber(row.to_check, { locale }) }}</span>
      <!-- Nothing left to check is the usual, and is written only for whoever has it read aloud. -->
      <span v-else class="usual"><span v-if="!row.withheld" class="sr-only">{{ formatNumber(0, { locale }) }}</span></span>
    </template>
  </DataTable>
  <ListNotes class="shared" :notes="same" />
</template>

<style scoped>
.shared { margin-block: var(--space-2) var(--space-4); }
.name { font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.about {
    display: flex;
    flex-wrap: wrap;
    gap: 0 var(--space-3);
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    font-weight: 400;
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.withheld { margin: 0; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.stack { display: grid; justify-items: start; gap: var(--space-1); }
.quiet { color: var(--text-muted); }
.tone--danger { font-weight: var(--weight-word); color: var(--danger-text); }
.tone--warning { font-weight: var(--weight-word); color: var(--warning-text); }
@media (max-width: 640px) {
    .stack { justify-items: end; text-align: end; }
    /* A card on a phone keeps the lines that say something about this paper and not about most. */
    :deep(td:has(.usual)) { display: none; }
}
</style>
