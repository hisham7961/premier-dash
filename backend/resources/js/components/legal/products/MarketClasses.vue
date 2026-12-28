<script setup>
/*
 * How a market classes a product, one class for each scheme on any day, with the text it was read in.
 *
 * Nothing is written over: what the product was before stays under what it is now, and so does a class
 * that was recorded by mistake, with what became of it in place of its days.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { holdsFor, schemesWithoutAClass } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
});
const { t, locale } = useI18n();

const columns = computed(() => [
    { key: 'scheme', label: t('legal.products.file.scheme'), primary: true },
    { key: 'code', label: t('legal.products.file.code') },
    { key: 'source', label: t('legal.products.file.readIn'), prose: true },
    { key: 'since', label: t('legal.products.file.holds'), prose: true },
    ...(props.acts.mayWrite ? [{ key: 'act', label: '', align: 'end' }] : []),
]);
const asked = computed(() => schemesWithoutAClass(props.file).map((scheme) => t('legal.products.file.classAsked', { scheme: asWritten(scheme) })));

const counts = ({ standing }) => !['put_right', 'taken_back'].includes(standing);

function since(row) {
    if (counts(row)) return holdsFor(row, { t, locale: locale.value });
    if (row.standing === 'put_right') return t('legal.products.file.classPutRight');

    return row.taken_back_because ? t('legal.products.file.classTakenBecause', { why: asWritten(row.taken_back_because) }) : t('legal.products.file.classTaken');
}
</script>

<template>
  <PageSection :title="t('legal.products.file.classes')" :framed="file.classifications.length > 0">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" @click="acts.addClass()">{{ t('legal.products.file.addClass') }}</UiButton>
    </template>
    <NothingYet v-if="file.classifications.length === 0" :text="t('legal.products.file.classesNone')" />
    <DataTable v-else :columns="columns" :rows="file.classifications">
      <template #cell-source="{ row }">
        <a v-if="row.source_url" class="source" :href="row.source_url" target="_blank" rel="noopener noreferrer"><bdi>{{ row.source }}</bdi></a>
        <bdi v-else>{{ row.source ?? t('legal.shared.notRecorded') }}</bdi>
      </template>
      <template #cell-since="{ row }">
        <span :class="{ quiet: row.standing !== 'now' }">{{ isolateFigures(since(row)) }}</span>
      </template>
      <template #cell-act="{ row }">
        <span class="acts">
          <UiButton v-if="counts(row)" size="sm" variant="ghost" @click="acts.correctClass(row)">{{ t('legal.shared.correct') }}</UiButton>
          <UiButton v-if="counts(row) && !row.effective_to" size="sm" variant="ghost" @click="acts.endClass(row)">{{ t('legal.shared.end') }}</UiButton>
        </span>
      </template>
    </DataTable>
  </PageSection>
  <ListNotes :notes="asked" />
</template>

<style scoped>
.source { color: var(--brand-ink); text-decoration-line: underline; }
.source:hover { text-decoration: underline; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.acts { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1); }
</style>
