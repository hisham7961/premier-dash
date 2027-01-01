<script setup>
/*
 * What still holds, from today on: a bar for each promise, as long as it runs, the one that ends first on top. Those that end on one day
 * lie on each other, so the bars together are a stair, and each step down is a day on which something is gone. What each promises stands at
 * its end, where the room is. One without a last day runs on and fades. Today is at the left in both languages.
 */
import { computed } from 'vue';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';
import { away, toward } from '../../../lib/pointed.js';

const props = defineProps({
    /** `[{ key, name, says, hue, until: day or null }]`, in the order they end. */
    promises: { type: Array, required: true },
    /** The one that is looked at elsewhere on the page. */
    near: { type: [Number, String], default: null },
});
const emit = defineEmits(['update:near']);
const { word, locale } = useTermSays();
const daysTo = (day) => Math.max(0, (Date.parse(`${day}T00:00:00Z`) - Date.parse(`${today()}T00:00:00Z`)) / 86_400_000);
const most = computed(() => Math.max(1, ...props.promises.map(({ until }) => (until ? daysTo(until) : 0))));
const LEAST = 3;
const bars = computed(() => props.promises.map((one, at) => ({
    ...one, share: one.until ? Math.max(LEAST, (daysTo(one.until) / most.value) * 100) : 100, day: one.until ? formatDate(one.until, locale.value) : word('noLastDay'), isFirst: at === 0 || props.promises[at - 1].until !== one.until,
})));
/** The first of January of each year on the way, where its name has room. */
const years = computed(() => {
    const first = Number(today().slice(0, 4)) + 1;

    return Array.from({ length: 12 }, (_, n) => `${first + n}-01-01`).map((day) => ({ day, at: (daysTo(day) / most.value) * 100 })).filter(({ at }) => at > 14 && at < 97);
});
</script>

<template>
  <div class="stairs" v-on="away(() => { emit('update:near', null); })">
    <ol>
      <li v-for="one in bars" :key="one.key" :class="[`hue-${one.hue}`, { 'is-step': one.isFirst, 'is-far': near !== null && near !== one.key, 'is-endless': !one.until }]" v-on="toward(() => { emit('update:near', one.key); })">
        <span class="stairs__track" dir="ltr" aria-hidden="true"><i :style="{ inlineSize: `${one.share}%` }" /></span>
        <p><strong v-if="one.isFirst"><bdi>{{ one.day }}</bdi></strong><span v-else class="sr-only">{{ one.day }}</span><span class="stairs__name"><bdi>{{ one.name }}</bdi></span></p>
      </li>
    </ol>
    <div class="stairs__days" dir="ltr" aria-hidden="true"><span><b class="is-first">{{ word('today') }}</b><span v-for="year in years" :key="year.day" class="is-year" :style="{ insetInlineStart: `${year.at}%` }">{{ formatBucket(year.day, 'month', locale) }}</span></span></div>
  </div>
</template>

<style scoped>
.stairs { --words: 40%; container-type: inline-size; direction: ltr; }
.stairs ol { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.stairs li { display: grid; grid-template-columns: minmax(0, 1fr) var(--words); align-items: center; }
.stairs li.is-step:not(:first-child) { padding-block-start: 0; }
/* What is not looked at steps back in its bar. Its words stay to be read. */
.stairs__track { transition: opacity var(--time-quick); }
.stairs .is-far .stairs__track { opacity: .45; }
.stairs__track { display: block; }
.stairs__track i { display: block; block-size: 28px; background: linear-gradient(90deg, var(--hue-deep), var(--hue)); border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
.is-endless i { mask-image: linear-gradient(90deg, #000 60%, transparent); }
.stairs p { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); align-items: baseline; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
.stairs__name { grid-column: 2; overflow-wrap: anywhere; color: var(--text-2); text-align: start; }
.stairs strong { font-weight: var(--weight-name); color: var(--text); white-space: nowrap; }
.stairs__days { position: relative; block-size: 20px; margin-block-start: var(--space-2); margin-inline-end: var(--words); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.stairs__days .is-year { position: absolute; transform: translateX(-50%); white-space: nowrap; }
.stairs__days b { color: var(--text); font-weight: var(--weight-name); }
@container (max-width: 560px) {
    .stairs li { grid-template-columns: minmax(0, 1fr); gap: var(--space-1); }
    .stairs__track i { block-size: 14px; }
    .stairs p { padding-inline-start: 0; }
    .stairs li { padding-block-end: var(--space-2); }
    .stairs__days { margin-inline-end: 0; }
}
</style>
