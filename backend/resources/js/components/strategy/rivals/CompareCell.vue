<script setup>
/* One of theirs beside one of ours, as a row: whose it is and what, how far apart on the basis both share or why that cannot be said, and the recorded price, which stands in either case. */
import { computed, ref } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RivalPrice from './RivalPrice.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { distanceOf, labelOf, moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    cell: { type: Object, required: true },
    /** Whose it is. */
    name: { type: String, required: true },
    /** The research suggested them, and nobody has said yet that they compete with us. */
    isSuggested: { type: Boolean, default: false },
    /** list | offer */
    kind: { type: String, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const pair = computed(() => (props.cell.state === 'compares' ? props.cell.pair : null));
/** What limits the comparison before what merely differs. */
const mind = computed(() => [...props.cell.limits, ...props.cell.differences]);
const way = computed(() => (pair.value ? wayOf(pair.value.percent) : null));
/** How the two belong together, and that nobody has looked at it where that is so. */
const known = computed(() => [labelOf(props.cell.match.verdict, locale.value), props.cell.match.state.value === 'suggested' ? labelOf(props.cell.match.state, locale.value) : null].filter(Boolean).join('. '));
const isOpen = ref(false);
const price = computed(() => props.cell.item?.prices[props.kind] ?? null);
</script>

<template>
  <div class="cell">
    <div class="cell__who">
      <OpenableLink :to="`/strategy/competitors/${cell.party_id}`"><bdi>{{ name }}</bdi></OpenableLink><small v-if="isSuggested" class="cell__quiet"> {{ t('strategy.rivals.words.states.suggested') }}</small>
      <p v-if="cell.item" class="cell__quiet"><OpenableLink class="cell__item" :to="`/strategy/competitors/${cell.party_id}?tab=items&item=${cell.item.id}`"><bdi>{{ inLocale(cell.item, 'name', locale) }}</bdi></OpenableLink>. {{ known }}</p>
    </div>
    <div class="cell__far">
      <template v-if="pair">
        <strong :class="`is-${way}`"><UiIcon v-if="way !== 'same'" :name="way === 'below' ? 'down' : 'up'" :size="13" /> {{ isolateFigures(word(way, { share: distanceOf(pair.percent, locale) })) }}</strong>
        <p class="cell__quiet">{{ isolateFigures(word('basis', { basis: labelOf(pair.basis, locale), ours: moneyOf(pair.ours, locale), theirs: moneyOf(pair.theirs, locale) })) }}</p>
      </template>
      <SaidLines v-else :said="cell.why" />
      <p v-if="cell.is_far_off" class="cell__mind">{{ word('farOff') }}</p>
    </div>
    <RivalPrice v-if="price" class="cell__price" :price="price" />
    <UiButton v-if="mind.length > 0" class="cell__ask" size="sm" variant="ghost" :aria-expanded="isOpen" :aria-label="word('differencesOf', { what: asWritten(cell.item.name) })" @click="isOpen = !isOpen">{{ word('differences') }}</UiButton>
    <SaidLines v-if="isOpen" class="cell__more" :said="mind" />
  </div>
</template>

<style scoped>
.cell { display: grid; gap: var(--space-1) var(--space-5); min-width: 0; padding-block: var(--space-3); border-block-start: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-body); }
.cell p { margin: 0; }
.cell__ask { justify-self: start; }
.cell__who { min-inline-size: 0; display: grid; justify-items: start; }
.cell a { min-block-size: 28px; color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; overflow-wrap: anywhere; }
.cell a.cell__item { font-size: var(--type-1); font-weight: var(--weight-word); }
.cell a:hover { text-decoration: underline; }
.cell strong { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.cell strong svg { display: inline-block; vertical-align: baseline; }
.is-below svg { color: var(--coral-ink); }
.is-above svg { color: var(--teal-ink); }
.cell__quiet { color: var(--text-3); }
.cell__mind { color: var(--warning); font-weight: var(--weight-word); }
.cell__more { grid-column: 1 / -1; }
@media (max-width: 899px) { .cell__ask { margin-inline-start: calc(-1 * var(--space-4)); } }
@media (min-width: 900px) { .cell { grid-template-columns: minmax(0, 4fr) minmax(0, 5fr) minmax(0, 3fr) 11rem; align-items: start; } .cell__ask { grid-column: 4; justify-self: end; white-space: nowrap; } }
</style>
