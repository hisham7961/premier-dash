<script setup>
/*
 * The documents of a period at the border of one country, a parcel each: what was sent out stands beyond the line and what came in before
 * it, and what nobody has settled stands on the line itself, hatched and without its count, which the page leads with. Every heap is a way to its rows, and the heap that is read is
 * marked. A direction nothing took is named once and has no heap. Where there are too many to be seen a parcel stands for several.
 */
import { computed } from 'vue';
import { DIRECTIONS } from '../../../lib/crossBorder.js';
import { formatNumber } from '../../../lib/format.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** How many went each way, as the server counted them. */
    directions: { type: Object, required: true },
    /** The country whose border it is. */
    home: { type: String, required: true },
    /** The direction the rows are narrowed to. */
    chosen: { type: String, default: null },
    /** (direction) => the address of its rows. */
    to: { type: Function, required: true },
});
const { t, locale } = useI18n();

/** Which side of the line each stands on. */
const PLACES = [
    { key: 'inside', holds: ['import', 'domestic'] },
    { key: 'line', holds: ['undetermined'] },
    { key: 'outside', holds: ['export', 'between_other_countries'] },
];
/** The most parcels a reader still takes in. */
const MOST = 72;
const all = computed(() => DIRECTIONS.reduce((sum, key) => sum + (props.directions[key] ?? 0), 0));
const each = computed(() => [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000].find((n) => all.value / n <= MOST) ?? 1000);
const heap = (key) => ({ key, name: t(`legal.crossBorder.direction.${key}`), count: props.directions[key] ?? 0, parcels: Math.max(1, Math.round((props.directions[key] ?? 0) / each.value)) });
const places = computed(() => PLACES.map(({ key, holds }) => ({ key, heaps: holds.map(heap).filter(({ count }) => count > 0) })));
const none = computed(() => DIRECTIONS.map(heap).filter(({ count }) => count === 0).map(({ name }) => name));
</script>

<template>
  <div class="gate" :class="{ 'gate--few': all <= 30 }">
    <div class="gate__ground">
      <section v-for="place in places" :key="place.key" class="gate__place" :class="[`gate__place--${place.key}`, { 'is-empty': place.heaps.length === 0 }]">
        <p v-if="place.key !== 'line'" class="gate__where"><bdi>{{ t(`legal.crossBorder.supply.${place.key}`, { country: home }) }}</bdi></p>
        <router-link
          v-for="one in place.heaps" :key="one.key" :to="to(one.key)" class="gate__heap" :class="[`gate__heap--${one.key}`, { 'is-chosen': chosen === one.key }]"
          :aria-current="chosen === one.key ? 'true' : null"
        >
          <span class="gate__parcels" :style="{ '--across': Math.max(2, Math.ceil(Math.sqrt(one.parcels * 2.4))) }" aria-hidden="true"><i v-for="n in one.parcels" :key="n" :class="{ hatched: one.key === 'undetermined' }" /></span>
          <span class="gate__word"><b v-if="one.key !== 'undetermined'" class="num">{{ formatNumber(one.count, { locale }) }}</b> {{ one.name }}</span>
        </router-link>
      </section>
    </div>
    <p v-if="each > 1" class="gate__note">{{ t('look.dot', { n: each }) }}</p>
    <p v-if="none.length > 0" class="gate__note">{{ inOneLine(none.map((name, n) => (n === 0 ? name : amidLine(name))), locale) }}: {{ amidLine(t('legal.crossBorder.dealing.none')) }}</p>
  </div>
</template>

<style scoped>
.gate { --size: 20px; container-type: inline-size; flex: 1; display: flex; flex-direction: column; gap: var(--space-2); margin-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.gate--few { --size: 26px; }
.gate__ground { flex: 1; display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); min-block-size: 208px; border-radius: var(--corner-inner); background: var(--up); }
.gate__place { position: relative; display: flex; flex-wrap: wrap; align-items: flex-end; align-content: flex-end; gap: var(--space-3) var(--space-4); min-inline-size: 0; padding: var(--space-4); padding-block-start: var(--space-7); }
.gate__place--outside { justify-content: flex-end; }
.gate__where { position: absolute; inset-block-start: var(--space-3); inset-inline: var(--space-4); margin: 0; color: var(--text-2); }
.gate__place--outside .gate__where { text-align: end; }
/* The border itself, behind what stands on it. */
.gate__place--line { justify-content: center; align-items: center; align-content: center; min-inline-size: var(--space-6); padding: var(--space-4) 0; }
.gate__place--line::before { content: ''; position: absolute; inset-block: 0; inset-inline-start: 50%; border-inline-start: 2px dashed var(--text-3); }
.gate__heap { position: relative; display: grid; gap: var(--space-2); padding: var(--space-2) var(--space-3); border-radius: var(--corner-inner); color: var(--text); text-decoration: none; transition: background-color var(--time-quick); }
.gate__heap:hover, .gate__heap.is-chosen { background: color-mix(in oklab, var(--text) 12%, transparent); }
.gate__heap--undetermined { background: var(--up); }
.gate__parcels { display: grid; grid-template-columns: repeat(var(--across), var(--size)); gap: var(--space-1); }
.gate__parcels i { --hatch-line: var(--hatch); block-size: var(--size); border-radius: 28%; }
.gate__parcels i:not(.hatched) { background: var(--parcel, var(--rest-lit)); }
.gate__heap--export { --parcel: var(--sky); }
.gate__heap--import { --parcel: var(--orchid); }
.gate__word b { margin-inline-end: var(--space-1); font-size: var(--type-3); font-weight: var(--weight-lead); }
.gate__note { margin: 0; color: var(--text-2); }
@container (max-width: 520px) {
    .gate__place { padding-inline: var(--space-3); }
    .gate__where { inset-inline: var(--space-3); line-height: var(--leading-head); }
    .gate__place--line { padding-inline: 0; }
    .gate__parcels { grid-template-columns: repeat(min(var(--across), 5), 17px); }
    .gate__parcels i { block-size: 17px; }
    .gate__heap { padding-inline: var(--space-2); }
}
</style>
