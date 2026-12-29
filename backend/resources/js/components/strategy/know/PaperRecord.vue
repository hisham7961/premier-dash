<script setup>
/* One paper: the words that were read in it, and the barcodes in them with the product that has each here. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenedRecord from './OpenedRecord.vue';
import PageSection from '../../PageSection.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
defineEmits(['back']);
const { t, locale } = useI18n();
const word = (key, more) => t(`strategy.know.papers.${key}`, more);
const paper = useStrategyResource((ask) => ask(`/papers/${props.id}`), { also: () => props.id });
const columns = computed(() => [{ key: 'gtin', label: word('gtin'), mono: true, nowrap: true }, { key: 'line', label: word('line'), primary: true, prose: true }, { key: 'offer_id', label: t('strategy.know.papers.offer') }]);
</script>

<template>
  <OpenedRecord v-slot="{ one }" :resource="paper" :back="word('back')" @back="$emit('back')">
    <Tile rank="lead" :title="isolateFigures(formatFacts([asWritten(one.file_name), formatDateTime(one.brought_at, locale)], locale))" :wide="12"><h3 class="name"><bdi>{{ one.title ?? one.file_name }}</bdi></h3></Tile>
    <NothingYet v-if="!one.has_been_read" :text="word('notReadYet')"><UiButton size="sm" @click="paper.load()">{{ word('again') }}</UiButton></NothingYet>
    <template v-else>
      <PageSection v-if="one.numbers.length > 0" :title="word('numbers')" :subtitle="word('numbersNote')">
        <DataTable :columns="columns" :rows="one.numbers" row-key="gtin" :most="10">
          <template #cell-offer_id="{ row }"><router-link v-if="row.offer_id" :to="`/strategy/brands?tab=offers&offer=${row.offer_id}`">{{ word('openOffer') }}</router-link><template v-else>{{ word('notHere') }}</template></template>
        </DataTable>
      </PageSection>
      <PageSection :title="word('words')" :subtitle="one.is_cut ? word('isCut') : null">
        <pre v-if="one.text" class="words" dir="auto" tabindex="0">{{ one.text }}</pre>
        <NothingYet v-else :text="word('noWords')" />
      </PageSection>
    </template>
  </OpenedRecord>
</template>

<style scoped>
.words { max-height: 32rem; margin: 0; padding: var(--space-4); overflow: auto; font: inherit; font-size: var(--type-1); line-height: var(--leading-read); white-space: pre-wrap; overflow-wrap: anywhere; color: var(--text); background: var(--tile); border-radius: var(--corner-tile); }
.name { margin: auto 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
</style>
