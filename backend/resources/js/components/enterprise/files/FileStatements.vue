<script setup>
/*
 * The statements a file holds, each as a chain: the balance it opens with, what moved, the balance it closes with. The chain is
 * whole where the movements come from the one to the other, broken where they do not, and dashed where nobody could check.
 * Most of them say nothing of it: that they add up is seen, and said for whoever hears the page.
 */
import FigureText from '../../ui/FigureText.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import { formatDateRange, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ statements: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const number = (value) => formatNumber(value, { locale: locale.value });
const LOOK = { true: 'fits', false: 'fitsNot', null: 'fitsUnknown' };
/** As many places as the paper itself writes. */
const places = ({ amount }) => (String(amount).split('.')[1] ?? '').length;
</script>

<template>
  <Tile :title="word('statements')" :wide="12">
    <ol class="chains">
      <li v-for="(one, at) in statements" :key="at" class="chain" :class="`is-${LOOK[one.fits]}`">
        <div class="chain__name"><h3><bdi>{{ one.statement ?? number(at + 1) }}</bdi></h3><p v-if="one.from"><bdi>{{ formatDateRange(one.from, one.to, locale) }}</bdi></p></div>
        <div class="chain__end"><span class="chain__label">{{ word('opening') }}</span><b v-if="one.opening"><FigureText :value="one.opening.amount" :currency="one.currency" :decimals="places(one.opening)" /></b><b v-else class="chain__no">{{ word('unsaid') }}</b></div>
        <div class="chain__way">
          <p>{{ word('moved') }} <b>{{ number(one.booked) }}</b></p>
          <i aria-hidden="true" />
          <p v-if="one.pending > 0" class="chain__still">{{ isolateFigures(tn('enterprise.files.file.pending', one.pending)) }}</p>
          <span v-if="one.fits" class="sr-only">{{ word('fits') }}</span>
          <StatusChip v-else :tone="one.fits === null ? 'neutral' : 'danger'" :label="word(LOOK[one.fits])" />
        </div>
        <div class="chain__end"><span class="chain__label">{{ word('closing') }}</span><b v-if="one.closing"><FigureText :value="one.closing.amount" :currency="one.currency" :decimals="places(one.closing)" /></b><b v-else class="chain__no">{{ word('unsaid') }}</b></div>
      </li>
    </ol>
  </Tile>
</template>

<style scoped>
.chains { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.chain { --its: var(--teal-hue); display: grid; grid-template-columns: minmax(8rem, 1fr) minmax(9rem, 13rem) minmax(9rem, 2fr) minmax(9rem, 13rem); gap: var(--space-4) var(--space-5); align-items: center; }
.chain.is-fitsNot { --its: var(--coral-hue); }
.chain.is-fitsUnknown { --its: var(--text-3); }
.chain p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.chain__end { display: grid; gap: var(--space-1); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
/* Both balances stand at the thread they are the ends of. */
.chain__end:nth-child(2) { justify-items: end; text-align: end; }
.chain__way b { color: var(--text); font-weight: var(--weight-lead); }
.chain__end b { font-weight: inherit; }
.chain__end b.chain__no { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-3); }
.chain__label { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.chain__way { display: grid; justify-items: center; gap: var(--space-1); text-align: center; }
/* The thread between the two balances, a ring at each end. */
.chain__way i { position: relative; inline-size: 100%; block-size: 14px; }
.chain__way i::before { content: ''; position: absolute; inset: 5px 7px; background: var(--its); }
.chain__way i::after { content: ''; position: absolute; inset: 0; border: solid var(--its); border-width: 0; background: radial-gradient(circle 7px at 7px 50%, var(--its) 98%, transparent), radial-gradient(circle 7px at calc(100% - 7px) 50%, var(--its) 98%, transparent); }
.is-fitsNot .chain__way i::before { inset-inline: 7px; background: linear-gradient(to right, var(--its) calc(50% - 14px), transparent 0, transparent calc(50% + 14px), var(--its) 0); }
.is-fitsUnknown .chain__way i::before { background: repeating-linear-gradient(to right, var(--its) 0 8px, transparent 8px 14px); }
@media (max-width: 760px) {
    .chain { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-2) var(--space-3); }
    .chain__name, .chain__way { grid-column: 1 / -1; }
    .chain__way { order: 3; }
    .chain__end { font-size: var(--type-3); }
    .chain__end:nth-child(2) { justify-items: start; text-align: start; }
    .chain__end:last-child { justify-items: end; text-align: end; }
}
</style>
