<script setup>
/*
 * Who did something when, written like a score: a line for everybody who did, a dot for each act on it, in the order in
 * which it was done, from left to right, and the days under it. It is drawn of the entries that stand under it, which
 * say each of them in words; the one that is pointed at there is lit here. A press on a name keeps the acts of that one.
 */
import { computed } from 'vue';
import WhoFace from '../shared/WhoFace.vue';

const props = defineProps({
    /** The entries in the order they are listed, the newest first, each with `id`, `at`, `day`, `short` (the day on a line) and `who: { key, name, face }`. */
    entries: { type: Array, required: true },
    /** The entry that is looked at under it. */
    lit: { type: Number, default: null },
    /** Whose acts are kept, by `who.key`. */
    chosen: { type: String, default: '' },
});
defineEmits(['choose']);

const acts = computed(() => [...props.entries].reverse());
const lanes = computed(() => [...Map.groupBy(acts.value.map((one, at) => ({ ...one, at: at + 1 })), ({ who }) => who.key).values()].map((some) => ({ who: some[0].who, some })).sort((one, other) => other.some.length - one.some.length));
/** The days share the line under the acts, each as wide as what was done on it. */
const days = computed(() => [...Map.groupBy(acts.value, ({ day }) => day).entries()].map(([day, some]) => ({ day, short: some[0].short, many: some.length })));
</script>

<template>
  <div class="score" :class="{ 'is-lit': lit !== null }" :style="{ '--acts': entries.length }">
    <div v-for="lane in lanes" :key="lane.who.key" class="score__lane">
      <component
        :is="lane.who.id ? 'button' : 'span'" class="score__who" :type="lane.who.id ? 'button' : null" :aria-pressed="lane.who.id ? String(chosen === lane.who.key) : null"
        @click="lane.who.id && $emit('choose', chosen === lane.who.key ? '' : lane.who.key)"
      ><WhoFace v-if="lane.who.face" :who="lane.who.face" :size="32" /><bdi>{{ lane.who.name }}</bdi></component>
      <span class="score__line" aria-hidden="true"><i v-for="one in lane.some" :key="one.id" :class="{ 'is-lit': one.id === lit }" :style="{ gridColumn: one.at }" /></span>
    </div>
    <div class="score__lane score__foot" aria-hidden="true"><div class="score__days"><span v-for="one in days" :key="one.day" :class="{ 'is-narrow': one.many * 12 < entries.length, 'is-short': one.many * 6 < entries.length }" :style="{ flexGrow: one.many }"><bdi>{{ one.short }}</bdi></span></div></div>
  </div>
</template>

<style scoped>
.score { display: grid; gap: var(--space-2); min-width: 0; }
.score__lane { display: grid; grid-template-columns: 172px minmax(0, 1fr); align-items: center; gap: var(--space-4); }
.score__who { display: inline-flex; align-items: center; gap: var(--space-2); min-width: 0; min-height: 32px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; font: inherit; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-head); text-align: start; color: inherit; }
.score__who bdi { overflow-wrap: anywhere; }
button.score__who { cursor: pointer; }
button.score__who:hover bdi, .score__who[aria-pressed='true'] bdi { text-decoration: underline; text-underline-offset: 4px; }
.score__line { direction: ltr; display: grid; grid-template-columns: repeat(var(--acts), minmax(0, 1fr)); align-items: center; justify-items: center; block-size: 24px; background: linear-gradient(var(--line), var(--line)) center / 100% 1px no-repeat; }
.score__line i { inline-size: min(100%, 16px); aspect-ratio: 1; border-radius: var(--corner-pill); background: var(--orchid-hue); transition: opacity var(--time-quick) var(--spring), scale var(--time-quick) var(--spring); }
.score__lane:not(:has(button)) .score__line i { background: var(--graphite-hue); }
.score.is-lit .score__line i:not(.is-lit) { opacity: 0.35; }
.score__line i.is-lit { scale: 1.3; }
.score__days { direction: ltr; display: flex; grid-column: 2; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.score__days > span { flex: 1 1 0; min-width: 0; padding-inline-start: var(--space-1); overflow: hidden; border-inline-start: 1px solid var(--line); white-space: nowrap; }
.score__days > .is-narrow bdi { visibility: hidden; }
@media (max-width: 760px) {
    .score__lane { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .score__line { block-size: 16px; }
    .score__days { grid-column: 1; }
    .score__days > span { overflow: visible; }
    .score__days > .is-short bdi { visibility: hidden; }
}
</style>
