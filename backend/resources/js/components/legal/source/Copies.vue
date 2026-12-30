<script setup>
/*
 * Every copy of a source's text that came in, however it came. A copy puts nothing in force: it is
 * what a text on record is compared with.
 */
import { computed, ref } from 'vue';
import BringText from './BringText.vue';
import DataTable from '../../DataTable.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ReadWords from './ReadWords.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    source: { type: Object, required: true },
    /** The copies, from `useResource()`. */
    copies: { type: Object, required: true },
    mayBring: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const rows = computed(() => props.copies.data.value?.data ?? []);

const columns = computed(() => [
    { key: 'obtained_at', label: t('legal.source.cameOn'), nowrap: true, primary: true },
    { key: 'from', label: t('legal.source.cameHow'), prose: true },
    { key: 'acts', label: '', align: 'end' },
]);

const bringing = ref(null);
const reading = ref(null);
const when = (row) => formatDateTime(row.obtained_at, locale.value);
const canBeRead = (row) => row.state.code === 'read' && row.is_intact;
const open = (row) => { reading.value = { title: inOneLine([inLocale(props.source, 'name', locale.value), when(row)], locale.value), source: props.source.id, copy: row.id }; };
</script>

<template>
  <SheetPart :title="t('legal.source.copiesIn')" :note="!source.text_is_permitted ? t('legal.source.copyNotAllowed') : null" :flush="rows.length > 0" :beside="rows.length === 0">
    <template v-if="mayBring && source.text_is_permitted" #acts>
      <UiButton size="sm" @click="bringing = source">{{ t('legal.source.bring') }}</UiButton>
    </template>
    <ResourceState :resource="copies" :rows="3">
      <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
        <template #cell-obtained_at="{ row }"><bdi>{{ when(row) }}</bdi></template>
        <template #cell-from="{ row }">
          {{ said(row.from, locale) }}
          <span v-if="row.original_name" class="under"><bdi>{{ row.original_name }}</bdi></span>
          <span v-if="!canBeRead(row)" class="under">{{ row.is_intact ? said(row.state, locale) : t('legal.source.altered') }}</span>
          <span v-if="row.addresses_an_assistant" class="flag"><StatusChip tone="warning" :label="t('legal.source.aimedShort')" /></span>
        </template>
        <template #cell-acts="{ row }">
          <span><UiButton v-if="canBeRead(row)" variant="ghost" size="sm" :aria-label="calledBy(t('legal.source.read'), t('legal.source.readOf', { name: when(row) }), when(row))" @click="open(row)">{{ t('legal.source.read') }}</UiButton></span>
        </template>
      </DataTable>
      <p v-else-if="source.text_is_permitted" class="none">{{ t('legal.source.copiesNone') }}</p>
    </ResourceState>
    <ReadWords :text="reading" @close="reading = null" />
    <BringText :source="bringing" @close="bringing = null" @brought="emit('changed')" />
  </SheetPart>
</template>

<style scoped>
.under { display: block; font-size: var(--type-0); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.flag { display: block; margin-block-start: var(--space-1); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
