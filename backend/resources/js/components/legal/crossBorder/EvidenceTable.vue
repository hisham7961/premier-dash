<script setup>
/*
 * What proves an agreement, by what it proves, with each side's file beside the other's.
 *
 * Only this entity's own file counts towards what is missing: a contract the other side holds is
 * the other side's proof. A paper from a side that is not open keeps its place and says nothing.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { amountText } from '../../../lib/agreements.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    evidence: { type: Array, required: true },
    /** What this kind of agreement needs and this entity has nothing for. */
    missing: { type: Array, required: true },
    mayWrite: { type: Boolean, default: false },
});
defineEmits(['detach']);

const { t, locale } = useI18n();

const columns = computed(() => [
    { key: 'purpose', label: t('legal.crossBorder.agreement.proves'), primary: true, width: '26%' },
    { key: 'ours', label: t('legal.crossBorder.ledger.ours') },
    { key: 'theirs', label: t('legal.crossBorder.ledger.theirs') },
]);
const rows = computed(() => [...new Set([...props.missing, ...props.evidence.map((paper) => paper.purpose)])].map((purpose) => ({
    key: purpose,
    ours: props.evidence.filter((paper) => paper.purpose === purpose && paper.side === 'ours'),
    theirs: props.evidence.filter((paper) => paper.purpose === purpose && paper.side === 'theirs'),
    missing: props.missing.includes(purpose),
})));

</script>

<template>
  <DataTable :columns="columns" :rows="rows" row-key="key">
    <template #cell-purpose="{ row }">{{ t(`legal.crossBorder.agreement.purpose.${row.key}`) }}</template>
    <template v-for="side in ['ours', 'theirs']" :key="side" #[`cell-${side}`]="{ row }">
      <ul v-if="row[side].length > 0" class="papers">
        <li v-for="paper in row[side]" :key="paper.id">
          <span v-if="paper.withheld" class="under">{{ t('legal.crossBorder.agreement.theirsWithheld') }}</span>
          <template v-else>
            <bdi class="papers__name">{{ inLocale(paper, 'name', locale) }}</bdi>
            <span v-if="paper.on || paper.amount" class="under papers__facts">
              <span v-if="paper.on">{{ formatDate(paper.on, locale) }}</span>
              <span v-if="paper.amount">{{ amountText(paper.amount, locale) }}</span>
            </span>
            <span v-if="paper.note" class="under"><bdi>{{ paper.note }}</bdi></span>
          </template>
          <UiButton v-if="mayWrite" class="papers__act" size="sm" variant="ghost" @click="$emit('detach', paper)">{{ t('legal.crossBorder.agreement.detach') }}</UiButton>
        </li>
      </ul>
      <StatusChip v-else-if="side === 'ours' && row.missing" tone="warning" :label="t('legal.crossBorder.agreement.notOnFile')" />
      <span v-else class="under">{{ t('legal.crossBorder.agreement.notOnFile') }}</span>
    </template>
  </DataTable>
</template>

<style scoped>
.papers { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.papers__name { font-weight: 500; overflow-wrap: anywhere; }
.papers__act { margin-inline-start: calc(-1 * var(--space-3)); }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.papers__facts { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
</style>
