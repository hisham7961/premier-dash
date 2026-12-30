<script setup>
/*
 * What an analysis wants next, on lime where this reader may do it: the first suggestion the figures gave, to keep or to leave out, with the others as a
 * count that opens them by name; where none waits, to look into the figures; and where there is nothing to look into, what it still lacks, said once
 * for all its places and place by place at a press. The shape of its kind stands where the words leave room.
 */
import { computed, ref } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import KindShape from '../../marks/KindShape.vue';
import PointBody from './PointBody.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { textOf } from '../../../lib/strategy/analyses.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    /** `() => Promise` asks the figures; null where they cannot be asked for this kind or by this reader. */
    look: { type: Function, default: null },
    /** What it lacks, sentence by sentence, and `() => void` that begins to write it. */
    lacks: { type: Array, default: () => [] },
    /** What the first point takes, in the server's own sentences. */
    needs: { type: Array, default: () => [] },
    /** What each of several empty places wants, by its name: `[{ key, name, says }]`. */
    byPlace: { type: Array, default: () => [] },
    add: { type: Function, default: null },
    /** When the figures were last looked at, as a sentence. */
    looked: { type: String, default: null },
    mayDecide: Boolean,
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.study.${key}`, values);
const pressed = ref(null);
const all = computed(() => props.analysis.suggestions);
const first = computed(() => all.value.find(({ id }) => id === pressed.value) ?? all.value[0] ?? null);
const others = computed(() => all.value.filter((one) => one !== first.value));
</script>

<template>
  <Tile v-if="first" v-bind="onSignal(mayDecide)" class="wait" :title="word('suggestions')" :period="formatNumber(all.length, { locale })" :wide="12" :grips="grips">
    <PointBody :key="first.id" :analysis="analysis" :point="first" waits placed @done="emit('done')" />
    <FoldedPart v-if="others.length > 0" :label="tn('strategy.plans.study.more', others.length)" class="wait__more"><ul :aria-label="word('allSuggestions')"><li v-for="one in others" :key="one.id"><button type="button" @click="pressed = one.id">{{ isolateFigures(textOf(one, locale)) }}</button></li></ul></FoldedPart>
    <p>{{ word('suggestionsNote') }}</p>
    <DecisionBar v-if="look" class="wait__again" :acts="[{ key: 'look', label: word('look'), said: word('looked') }]" :act="look" @done="emit('done')" />
  </Tile>
  <Tile v-else v-bind="onSignal(look !== null || add !== null)" class="wait" :title="word('next')" :wide="12" :grips="grips">
    <template v-if="look"><p class="wait__says">{{ word('noSuggestions') }}</p><p v-if="looked">{{ isolateFigures(looked) }}</p></template>
    <p v-for="line in look ? [] : lacks" :key="line" class="wait__says">{{ isolateFigures(line) }}</p>
    <SaidLines v-if="needs.length > 0" class="wait__needs" :said="needs" />
    <FoldedPart v-if="!look && byPlace.length > 0" :label="word('byPlace')" class="wait__more"><dl><div v-for="one in byPlace" :key="one.key"><dt>{{ one.name }}</dt><dd>{{ isolateFigures(one.says) }}</dd></div></dl></FoldedPart>
    <div class="wait__act">
      <DecisionBar v-if="look" :acts="[{ key: 'look', label: word('look'), main: true, said: word('looked') }]" :act="look" @done="emit('done')" />
      <UiButton v-else-if="add" variant="primary" @click="add">{{ t('strategy.plans.points.add') }}</UiButton>
      <KindShape v-if="analysis.items.length === 0 && needs.length === 0" :kind="analysis.kind.value" is-open />
    </div>
  </Tile>
</template>

<style scoped>
.wait p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.wait .wait__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-wrap: pretty; }
.wait .wait__says + p { margin-block-start: var(--space-2); }
.wait__act { --shape: 112px; display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-3); margin-block-start: auto; padding-block-start: var(--space-5); }
.wait__needs, .wait__more { margin-block-start: var(--space-3); }
.wait dl { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.wait dt { font-weight: var(--weight-name); }
.wait dd { margin: 0; }
.wait__again { margin-block-start: var(--space-3); }
.wait ul { margin: 0 0 var(--space-3); padding: 0; list-style: none; border-block-start: 1px solid var(--line); }
.wait li { border-block-end: 1px solid var(--line); }
.wait li button { inline-size: 100%; min-block-size: 44px; padding: var(--space-2) 0; border: 0; background: none; font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); text-align: start; color: inherit; cursor: pointer; }
.wait li button:hover { text-decoration: underline; text-underline-offset: 0.3em; }
</style>
