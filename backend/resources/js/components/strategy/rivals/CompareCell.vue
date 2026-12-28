<script setup>
/* One of theirs beside one of ours: how far apart on the basis both share, or why that cannot be said. The recorded price stands in either case. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RivalPrice from './RivalPrice.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { distanceOf, labelOf, moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    cell: { type: Object, required: true },
    /** list | offer */
    kind: { type: String, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const pair = computed(() => (props.cell.state === 'compares' ? props.cell.pair : null));
/** What limits the comparison before what merely differs. */
const mind = computed(() => [...props.cell.limits, ...props.cell.differences]);
const price = computed(() => props.cell.item?.prices[props.kind] ?? null);
</script>

<template>
  <div class="cell">
    <p v-if="pair" class="cell__far"><strong>{{ isolateFigures(word(wayOf(pair.percent), { share: distanceOf(pair.percent, locale) })) }}</strong></p>
    <p v-if="pair" class="cell__basis">{{ isolateFigures(word('basis', { basis: labelOf(pair.basis, locale), ours: moneyOf(pair.ours, locale), theirs: moneyOf(pair.theirs, locale) })) }}</p>
    <SaidLines v-else :said="cell.why" />
    <template v-if="cell.item">
      <OpenableLink class="cell__item" :to="`/strategy/competitors/${cell.party_id}?tab=items&item=${cell.item.id}`"><bdi>{{ inLocale(cell.item, 'name', locale) }}</bdi></OpenableLink>
      <div class="cell__chips"><StatusChip :label="labelOf(cell.match.verdict, locale)" /><StatusChip v-if="cell.match.state.value === 'suggested'" tone="warning" :label="labelOf(cell.match.state, locale)" /></div>
      <RivalPrice v-if="price" :price="price" />
      <StatusChip v-if="cell.is_far_off" tone="warning" :label="word('farOff')" />
      <details v-if="mind.length > 0" class="cell__more"><summary :aria-label="word('differencesOf', { what: asWritten(cell.item.name) })">{{ word('differences') }}</summary><SaidLines :said="mind" /></details>
    </template>
  </div>
</template>

<style scoped>
.cell { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.cell p { margin: 0; }
.cell__far { font-size: var(--type-2); }
.cell__basis { color: var(--text-muted); }
.cell__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.cell__item { color: var(--brand-ink); overflow-wrap: anywhere; }
.cell__more summary { width: fit-content; padding-block: var(--space-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
</style>
