<script setup>
/*
 * Which use of capital wants somebody now: the one that is asked for and has no answer, with what its plan would leave (what it takes stands in
 * the drawing beside it); where none is asked for, the draft that could be next. What else waits stands under it by name and sum. Where nothing is open it says so and is quiet.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { monthOf, optionAt } from '../../../lib/strategy/group.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    options: { type: Array, required: true },
    /** Whether this reader may write and decide here. */
    isYours: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key) => t(`strategy.group.options.${key}`);
const NEAR = 3;
/** What begins first is decided first; what names no month comes after those that do. */
const soonest = (all) => [...all].sort((a, b) => (a.begins_in ?? '9999').localeCompare(b.begins_in ?? '9999'));
const asked = computed(() => soonest(props.options.filter(({ state }) => state === 'asked')));
const drafts = computed(() => soonest(props.options.filter(({ state, need }) => state === 'draft' && isAvailable(need))));
const isAsked = computed(() => asked.value.length > 0);
const first = computed(() => asked.value[0] ?? drafts.value[0] ?? null);
const others = computed(() => asked.value.slice(1, 1 + NEAR));
const act = computed(() => word(!props.isYours ? 'read' : isAsked.value ? 'decide' : 'finish'));
/** What a plan leaves is the figure of it. A sum somebody only stated brings nothing that is known. */
const left = computed(() => (isAvailable(first.value.figures?.base?.net_cash) ? first.value.figures.base.net_cash : null));
const facts = computed(() => {
    const payback = first.value.figures?.base?.payback;

    return [
        monthOf(first.value.begins_in, locale.value) ? { key: 'begins', label: word('begins'), said: monthOf(first.value.begins_in, locale.value) } : null,
        isAvailable(payback) ? { key: 'back', label: word('back'), metric: payback, kind: 'decimal' } : null,
    ].filter(Boolean);
});
</script>

<template>
  <Tile v-if="first" v-bind="onSignal(isYours)" class="waits" :title="word(isAsked ? 'waits' : 'nextToAsk')" :wide="12" :grips="grips">
    <p class="waits__name"><OpenableName :to="optionAt(first)"><bdi>{{ first.title }}</bdi></OpenableName></p>
    <p v-if="left" class="waits__sum"><small>{{ word('left') }}</small><FigureText :metric="left" tone="neutral" /></p>
    <dl v-if="facts.length > 0"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><FigureValue v-if="fact.metric" :metric="fact.metric" :kind="fact.kind" /><template v-else>{{ isolateFigures(fact.said) }}</template></dd></div></dl>
    <div v-if="others.length > 0" class="waits__also">
      <p>{{ word('alsoWaits') }}</p>
      <ul><li v-for="one in others" :key="one.id"><OpenableName :to="optionAt(one)"><bdi>{{ one.title }}</bdi></OpenableName><FigureValue :metric="one.need" /></li></ul>
    </div>
    <div class="waits__act"><UiButton variant="primary" :to="optionAt(first)" :aria-label="`${act}: ${first.title}`">{{ act }}</UiButton></div>
  </Tile>
  <Tile v-else class="waits" :title="word('waits')" :wide="12" :grips="grips"><p class="waits__none">{{ word('allSettled') }}</p></Tile>
</template>

<style scoped>
.waits p { margin: 0; }
.waits .waits__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.waits .waits__sum { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.waits__sum small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
.waits dl { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; }
.waits dl div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.waits dt { font-size: var(--type-1); line-height: var(--leading-body); }
.waits dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.waits__also { margin-block-start: var(--space-5); }
.waits__also p { font-size: var(--type-1); font-weight: var(--weight-name); }
.waits__also ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.waits__also li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); }
.waits__act { display: flex; margin-block-start: auto; padding-block-start: var(--space-5); }
.waits .waits__none { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
</style>
