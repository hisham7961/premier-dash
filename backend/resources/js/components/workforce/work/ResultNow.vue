<script setup>
/*
 * What was asked of a piece of work, and what came of it last: what it says first, whether it counts yet, and the way to it and to whoever looks at it.
 * While nothing came of it, how it was given stands here as well: when it is due and who looks at it is what is waited for.
 */
import { computed } from 'vue';
import AimPart from './AimPart.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import WayTo from '../shared/WayTo.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The work; what it was asked for is there where its reader may see it. */
    order: { type: Object, required: true },
    /** The newest line of its results, or null where nothing came of it yet. */
    result: { type: Object, default: null },
    withheld: { type: Number, default: 0 },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.work.${key}`, values);
const says = computed(() => (props.result?.is_closed_to_you ? word('results.closed') : inLocale(props.result?.first_line, 'text', locale.value)));
const asked = computed(() => [{ label: word('aim.purpose'), value: props.order.purpose }, { label: word('aim.result'), value: props.order.expects?.result }].filter(({ value }) => value));
</script>

<template>
  <Tile :title="word(order.is_closed_to_you ? 'order.results' : 'order.aim')" :hue="result ? 'sky' : 'graphite'" :grips="grips">
    <div class="came">
      <dl v-if="asked.length > 0" class="came__asked"><div v-for="one in asked" :key="one.label"><dt>{{ one.label }}</dt><dd dir="auto">{{ isolateFigures(one.value) }}</dd></div></dl>
      <template v-if="!result">
        <p class="came__none">{{ withheld > 0 ? isolateFigures(tn('workforce.work.results.withheld', withheld)) : word('order.noResults') }}</p>
        <section v-if="!order.is_closed_to_you" class="came__given"><h3>{{ word('order.stated') }}</h3><AimPart :order="order" /></section>
      </template>
      <div v-else class="came__of">
        <p class="came__name">{{ word('results.number', { n: result.number }) }}</p>
        <p v-if="says" class="came__says">{{ isolateFigures(says) }}</p>
        <p class="came__about"><StateMark of="result" :state="result.state" /><span>{{ t(`workforce.work.form.${result.form}`, {}, '') }}</span><span v-if="result.is_of_a_former_aim">{{ word('results.former') }}</span><SinceWhen v-if="result.at" :on="result.at" /></p>
        <p v-if="inLocale(result.why, 'text', locale)">{{ isolateFigures(inLocale(result.why, 'text', locale)) }}</p>
        <div v-if="!result.is_closed_to_you" class="came__ways">
          <WayTo v-if="result.to_review" :to="result.to_review">{{ word('result.review') }}</WayTo>
          <OpenableLink v-if="result.to" :to="result.to">{{ word('result.open') }}</OpenableLink>
        </div>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.came { display: grid; gap: var(--space-5); }
.came__of { display: grid; gap: var(--space-3); padding-block-start: var(--space-4); border-block-start: 2px solid currentcolor; }
.came .came__name { margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.came__asked { display: grid; gap: var(--space-3); margin: 0; }
.came__asked dt { font-size: var(--type-1); }
.came__asked dd { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; white-space: pre-line; }
.came__given h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.came p, .came__none { margin: 0; overflow-wrap: anywhere; }
.came__says { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.came__about, .came__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); font-size: var(--type-1); }
.came__ways a { color: inherit; font-weight: var(--weight-name); }
</style>
