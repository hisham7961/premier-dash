<script setup>
/*
 * Entries of two ledgers, each with what stands opposite it, and why the two do not agree.
 *
 * Where the other side is closed to the reader an entry stands alone and says nothing about it. Where
 * it is open and cannot be read, what stands opposite is not known.
 */
import MoneyText from '../../MoneyText.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asFigure } from '../../../lib/crossBorder.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The server's rows, each with the `flow` it belongs to. */
    rows: { type: Array, required: true },
    /** Whether the other side is open to this reader. */
    open: { type: Boolean, required: true },
    mayPair: { type: Boolean, default: false },
    /** Every row of every flow, to choose the other end of one from. */
    among: { type: Array, default: () => [] },
});
defineEmits(['pair', 'unpair']);

const { t, locale } = useI18n();

const sides = props.open ? ['ours', 'theirs'] : ['ours'];
const keyOf = (row) => `${row.flow}-${row.ours?.id ?? 'none'}-${row.theirs?.id ?? 'none'}`;

/** The entries of the same kind that miss the side this one has. */
const ends = (row) => {
    const [here, there] = row.ours ? ['ours', 'theirs'] : ['theirs', 'ours'];

    return row[there] ? [] : props.among.filter((one) => one.flow === row.flow && one[here] === null && one[there] !== null);
};
</script>

<template>
  <ul class="pairs">
    <li v-for="row in rows" :key="keyOf(row)">
      <h3>{{ t(`legal.crossBorder.ledger.flow.${row.flow}`) }}</h3>
      <div class="pairs__sides" :class="{ 'pairs__sides--one': !open }">
        <div v-for="side in sides" :key="side">
          <span v-if="open" class="pairs__who">{{ t(`legal.crossBorder.ledger.${side}`) }}</span>
          <template v-if="row[side]">
            <span class="pairs__name"><bdi>{{ row[side].name }}</bdi></span>
            <span class="pairs__when">{{ formatDate(row[side].on, locale) }}</span>
            <MoneyText v-if="row[side].amount" class="pairs__amount" :metric="asFigure(row[side].amount)" />
            <StatusChip v-if="row[side].state !== 'posted'" tone="warning" :label="t(`legal.crossBorder.ledger.state.${row[side].state}`)" />
          </template>
          <span v-else class="pairs__none">{{ t(row.why.length > 0 ? 'legal.crossBorder.ledger.notThere' : 'legal.crossBorder.supply.notSaid') }}</span>
        </div>
      </div>
      <p v-for="why in row.why" :key="why" class="pairs__why">{{ t(`legal.crossBorder.ledger.why.${why}`) }}</p>
      <p v-if="row.basis" class="pairs__basis">{{ t(`legal.crossBorder.ledger.basis.${row.basis}`) }}</p>
      <div v-if="mayPair" class="pairs__acts">
        <UiButton v-if="row.link_id" size="sm" variant="ghost" @click="$emit('unpair', row)">{{ t('legal.crossBorder.ledger.unpair') }}</UiButton>
        <UiButton v-else-if="ends(row).length > 0" size="sm" @click="$emit('pair', row, ends(row))">{{ t('legal.crossBorder.ledger.pair') }}</UiButton>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.pairs {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.pairs > li { padding: var(--space-3) var(--space-4); }
.pairs > li + li { border-block-start: 1px solid var(--border); }
h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.pairs__sides { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1) var(--space-4); }
.pairs__sides > div { min-width: 0; }
.pairs__sides--one { grid-template-columns: minmax(0, 1fr); }
.pairs__who { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.pairs__name { display: block; overflow-wrap: anywhere; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.pairs__when, .pairs__none { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.pairs__amount { display: inline-block; margin-inline-end: var(--space-2); font-size: var(--type-1); font-weight: 500; }
.pairs__why { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.pairs__why + .pairs__why { margin-block-start: 0; }
.pairs__basis { margin: var(--space-1) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.pairs__acts { margin-block-start: var(--space-2); }
.pairs__acts:empty { display: none; }
@container (min-width: 46rem) {
    /* On one line each: name, day, amount. */
    .pairs__sides > div { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: baseline; gap: 0 var(--space-3); }
    .pairs__who { grid-column: 1 / -1; }
    .pairs__amount { margin: 0; }
}
</style>
