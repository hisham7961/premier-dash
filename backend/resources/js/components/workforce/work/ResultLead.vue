<script setup>
/*
 * How a result opens: who made it, the figure that leads with what it was before and one drawing of its rows, and the lines no figure tells;
 * beside it whether it counts, with the checks it held as dots and the way to its review; under that what is not known, each reason once.
 * Of one that was refused or sent back, the words of whoever looked at it stand under its state, before the checks it had held.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResultOpens from './ResultOpens.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import Untold from '../../ui/Untold.vue';
import WayTo from '../shared/WayTo.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    result: { type: Object, required: true },
    /** The first known figure with what it `was`, or null. */
    leading: { type: Object, default: null },
    lines: { type: Array, required: true },
    /** `drawnOf`, or null where no table can stand on one scale. */
    drawn: { type: Object, default: null },
    untold: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const why = computed(() => (typeof props.result.why === 'string' ? props.result.why : inLocale(props.result.why, 'text', locale.value)));
/** The look is due, and this reader may be the one who takes it. */
const isYours = computed(() => props.result.state === 'in_review' && Boolean(props.result.to_review) && useAuthStore().can('workforce.review'));
const look = computed(() => (isYours.value ? onSignal(true) : { hue: props.result.is_final ? 'teal' : 'graphite' }));
const checks = computed(() => props.result.checks ?? []);
const held = computed(() => checks.value.filter(({ passed }) => passed === true).length);
const n = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <Gripping form="step" stacked :rows="[224, 200]" class="opens">
    <template #lead="{ grips }">
      <Tile rank="lead" :wide="12" :title="word('answer')" :grips="grips">
        <ResultOpens :result="result" :leading="leading" :lines="lines" :drawn="drawn" />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile v-bind="look" :title="word('counts')" :grips="grips">
        <div class="counts">
          <p class="counts__state"><StateMark of="result" :state="result.state" /></p>
          <p v-if="why">{{ isolateFigures(why) }}</p>
          <p v-if="result.note && !result.is_final" class="counts__note" dir="auto">{{ isolateFigures(result.note) }}</p>
          <p v-if="!result.is_final">{{ word('draft') }}</p>
          <p v-if="result.is_of_a_former_aim">{{ word('former') }}</p>
          <div v-if="checks.length > 0" class="counts__checks"><DotCount :count="held" :of="checks.length" hue="chalk" :large="!result.note || result.is_final" :most="48" /><p>{{ isolateFigures(word('held', { n: n(held), of: n(checks.length) })) }}</p></div>
          <div class="counts__ways">
            <WayTo v-if="result.to_review" class="counts__act" :to="result.to_review">{{ word('review') }}</WayTo>
            <OpenableLink :to="result.to_order">{{ word('toWork') }}</OpenableLink>
            <OpenableLink :to="`/workforce/lessons?result=${result.id}&of=${result.order_id}`">{{ t('workforce.academy.lessons.fromResult') }}</OpenableLink>
          </div>
        </div>
      </Tile>
    </template>
    <Tile v-if="untold.length > 0" :title="word('unknown')"><Untold :groups="untold" /></Tile>
    <slot v-else name="under" />
  </Gripping>
</template>

<style scoped>
.counts p { margin: 0; overflow-wrap: anywhere; }
/* What is not known is as high as its words, and whether it counts takes the rest, with its ways at the foot. */
.opens.is-gripping { grid-template-rows: minmax(224px, 1fr) auto; }
.counts { display: flex; flex-direction: column; gap: var(--space-3); flex: 1 1 auto; font-size: var(--type-1); line-height: var(--leading-body); }
.counts__state :deep(.chip) { white-space: normal; padding: 0; min-height: 0; border: 0; color: inherit; background: none; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.counts .counts__note { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); white-space: pre-line; }
.counts__checks { display: grid; gap: var(--space-2); margin-block: auto; }
.counts__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin-block-start: auto; }
.counts__ways a:not(.counts__act) { display: inline-flex; align-items: center; min-height: 40px; color: inherit; font-weight: var(--weight-name); }
.counts__ways .counts__act { color: var(--on-bone); background: var(--bone); }
</style>
