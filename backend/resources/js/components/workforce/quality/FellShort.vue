<script setup>
/*
 * Whose work did not come out as it should have, and in what: each employee with only the measures that are not whole, in the order of the
 * departments and never of who is better. Those with nothing short stand under them as faces. What is good when it is little is amber.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { asCell, measured } from '../../../lib/workforce/quality.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Only those of whom something was counted. */
    staff: { type: Array, required: true },
    toOne: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.quality.performance.${key}`);
const all = computed(() => props.staff.map((one) => ({ one, called: inLocale(one.who, 'name', locale.value), less: one.measures.filter((measure) => measured(measure, t, locale.value) !== null).map((measure) => asCell(measure, t, locale.value)).filter(({ isAsHoped }) => !isAsHoped) })));
const short = computed(() => all.value.filter(({ less }) => less.length > 0));
const whole = computed(() => all.value.filter(({ less }) => less.length === 0));
</script>

<template>
  <Tile rank="lead" :title="word('fellShort')" :grips="grips">
    <div class="short">
      <ul v-if="short.length > 0" class="short__rows">
        <li v-for="{ one, called, less } in short" :key="one.who.id">
          <WhoFace :who="one.who" :size="44" />
          <div class="short__who"><OpenableName :to="toOne(one)"><bdi>{{ called }}</bdi></OpenableName><small>{{ inLocale(one.who, 'title', locale) }}</small></div>
          <dl><div v-for="each in less" :key="each.key" :class="{ 'is-unwanted': each.isUnwanted }"><dt>{{ each.name }}</dt><dd>{{ isolateFigures(each.said) }}</dd><span class="short__bar" aria-hidden="true"><i :style="{ inlineSize: `${each.full}%` }" /></span></div></dl>
        </li>
      </ul>
      <section v-if="whole.length > 0" class="short__whole" :class="{ 'is-all': short.length === 0 }">
        <h3>{{ word('allWhole') }}</h3>
        <ul><li v-for="{ one, called } in whole" :key="one.who.id"><WhoFace :who="one.who" :size="32" /><OpenableName :to="toOne(one)"><bdi>{{ called }}</bdi></OpenableName></li></ul>
      </section>
    </div>
  </Tile>
</template>

<style scoped>
.short { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-6); justify-content: space-between; }
.short :is(ul, dl, dd, h3) { margin: 0; padding: 0; list-style: none; }
.short__rows { display: grid; gap: var(--space-5); }
.short__rows > li { display: grid; grid-template-columns: auto minmax(0, 2fr) minmax(0, 5fr); align-items: start; gap: var(--space-3); }
.short__who { display: grid; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.short__who small { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.short :deep(a) { color: var(--text); text-decoration: none; }
.short dl { display: grid; gap: var(--space-3); }
.short dl > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.short dt { font-size: var(--type-2); color: var(--text-2); }
.short dd { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
.short__bar { grid-column: 1 / -1; overflow: hidden; block-size: 12px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--sky-hue) 24%, transparent); }
.short__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--sky-hue); }
.is-unwanted .short__bar { background: color-mix(in srgb, var(--amber-hue) 24%, transparent); }
.is-unwanted .short__bar i { background: var(--amber-hue); }
.short__whole { display: grid; gap: var(--space-3); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.short__whole h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.short__whole.is-all { border: 0; }
.short__whole.is-all h3 { font-size: var(--type-5); }
.short__whole ul { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); }
.short__whole li { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-2); }
</style>
