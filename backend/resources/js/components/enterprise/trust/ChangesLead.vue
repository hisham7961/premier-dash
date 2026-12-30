<script setup>
/* What the sources told otherwise than usual, along its days, with how many of them wait. What is pointed at is read in words at its foot. */
import { computed } from 'vue';
import AgainstUsual from '../../marks/AgainstUsual.vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { dayIn, formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `bySource` gives them. */
    groups: { type: Array, required: true },
    total: { type: Number, required: true },
    /** How many records contradict each other, or null while nobody has said. */
    conflicts: { type: Number, default: null },
    isSettled: Boolean,
    grips: { type: Object, default: () => ({}) },
});
const near = defineModel('near', { type: Array, default: () => [] });
defineEmits(['choose']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
/** A lane is what is counted there: its kind of data and its unit. */
const drawn = computed(() => props.groups.map((group) => ({ key: group.source, name: group.source, lanes: group.lanes.map((lane) => ({ ...lane, name: inOneLine([say(lane.dataset), lane.items[0].found === null ? say(lane.kind) : lane.items[0].currency ?? word('records')], locale.value) })) })));
const measured = computed(() => props.groups.some(({ lanes }) => lanes.some(({ items }) => items.some(({ found }) => found !== null))));
const nearest = computed(() => props.groups.flatMap(({ drifts }) => drifts).find(({ id }) => near.value.includes(id)) ?? null);
const today = dayIn(new Date());
</script>

<template>
  <Tile rank="lead" :title="word('drifts')" :wide="12" :grips="grips">
    <dl class="sums">
      <div class="is-first"><dt>{{ word(isSettled ? 'settled' : 'waitingFact') }}</dt><dd><FigureText :value="total" kind="count" /></dd></div>
      <div v-if="conflicts !== null"><dt>{{ word('conflicts') }}</dt><dd><FigureText v-if="conflicts > 0" :value="conflicts" kind="count" /><span v-else class="sums__none">{{ word('noConflicts') }}</span></dd></div>
    </dl>
    <ul v-if="measured" class="key"><li><i class="key__usual" aria-hidden="true" />{{ word('upToUsual') }}</li><li class="hue-amber"><i aria-hidden="true" />{{ word('overUsual') }}</li><li class="hue-coral"><i class="key__less" aria-hidden="true" />{{ word('underUsual') }}</li></ul>
    <AgainstUsual v-model:near="near" :class="{ 'is-alone': !measured }" :groups="drawn" :until="today" :day-name="day" @choose="(key) => $emit('choose', key)" />
    <p class="told">{{ isolateFigures(nearest ? inOneLine([day(nearest.day), say(nearest.says)], locale) : measured ? word('eachItsOwn') : '') }}</p>
  </Tile>
</template>

<style scoped>
.sums { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; }
.sums dt { font-size: var(--type-1); color: var(--text-2); }
.sums dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.sums .is-first dd { font-size: var(--type-6); }
.sums .sums__none { font-size: var(--type-2); font-weight: var(--weight-text); line-height: var(--leading-body); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0 var(--space-5); padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.key i.key__usual { background: var(--text-3); }
.key i.key__less { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 4px); }
.is-alone { margin-block-start: var(--space-5); }
.told { min-block-size: 1.7em; margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
