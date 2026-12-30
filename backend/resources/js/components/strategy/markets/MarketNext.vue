<script setup>
/*
 * What a market waits for, beside what is known of it. One that was only suggested waits for a word: why it was found, and to follow it or
 * leave it. One that is followed waits for what nobody has shown yet, and the act that writes it down. One that was left says why.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import MarketHolds from './MarketHolds.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A market, as the server answers it. */
    market: { type: Object, required: true },
    /** Follow it or leave it, as `DecisionBar` takes them. */
    acts: { type: Array, default: () => [] },
    act: { type: Function, required: true },
    mayEnter: { type: Boolean, default: false },
    isReady: { type: Boolean, default: true },
    /** The page leads with what has to hold, so here stand the few numbers there are, in the slot, and the act that adds one. */
    begins: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['enter', 'done']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.market.${key}`, values);
const isFollowed = computed(() => props.market.state.value === 'followed');
const waits = computed(() => (isFollowed.value ? props.mayEnter && (props.begins || props.market.has_to_hold.length > 0) : props.market.state.value === 'suggested' && props.acts.length > 0));
const title = computed(() => (!isFollowed.value ? labelOf(props.market.state, locale.value) : props.begins ? t('strategy.markets.numbers.title') : word('hasToHold')));
const leftOut = computed(() => (props.market.is_left_out_by_the_profile ? t('strategy.markets.list.leftOut') : props.market.left_out.length > 0 ? t('strategy.markets.list.leftOutIn', { places: formatList(props.market.left_out.map((place) => inLocale(place, 'name', locale.value)), locale.value) }) : null));
const decided = computed(() => (props.market.decided_by ? formatFacts([asWritten(props.market.decided_by), formatDateTime(props.market.decided_at, locale.value)], locale.value) : null));
</script>

<template>
  <Tile v-bind="onSignal(waits)" class="next" :title="title" :wide="12" :grips="grips">
    <p v-if="leftOut" class="next__left">{{ isolateFigures(leftOut) }}</p>
    <template v-if="isFollowed">
      <slot v-if="begins"><p class="next__says">{{ t('strategy.markets.numbers.none') }}</p></slot>
      <MarketHolds v-else :said="market.has_to_hold" />
      <div class="next__acts">
        <UiButton v-if="mayEnter" variant="primary" size="sm" :disabled="!isReady" @click="$emit('enter')">{{ t('strategy.markets.numbers.enter') }}</UiButton>
        <OpenableLink class="next__way" :to="`/strategy/gaps?of=${market.id}`">{{ isolateFigures(tn('strategy.markets.market.gaps', market.gaps)) }}</OpenableLink>
      </div>
    </template>
    <template v-else>
      <p v-if="market.decided_because" class="next__says"><bdi>{{ market.decided_because }}</bdi></p>
      <SaidLines v-else class="next__because" :said="market.because" :title="word('because')" />
      <p v-if="decided" class="next__by">{{ isolateFigures(decided) }}</p>
      <DecisionBar class="next__acts" :acts="acts" :act="act" @done="$emit('done')" />
    </template>
  </Tile>
</template>

<style scoped>
.next p { margin: 0; line-height: var(--leading-body); }
.next .next__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next .next__left { margin-block-end: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.next .next__by { margin-block-start: var(--space-2); font-size: var(--type-1); }
.next__because { font-size: var(--type-2); }
.next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-4); }
.next__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: inherit; }
</style>
