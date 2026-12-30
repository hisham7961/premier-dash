<script setup>
/*
 * How long each fault has been going on: a rope from the day it was first heard of to the last time, over one stretch of days that all of
 * them share, and at its end how often it happened. One that reached several people is coral, one that did not is amber; one that somebody
 * has taken on ends in an open ring.
 *
 *     <FaultLives v-model="open" :faults="[{ key, name, where, from, to, times, isWide, isHeld }]" />
 *
 * A fault is pressed to be read. The days run from left to right in both languages, and the last of them is today.
 */
import { computed } from 'vue';
import { formatDate, formatNumber } from '../../lib/format.js';
import { inOneLine } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ faults: { type: Array, required: true }, now: { type: Number, default: () => Date.now() } });
const chosen = defineModel({ type: [String, Number], default: null });
const { t, tn, locale } = useI18n();

const number = (value) => formatNumber(value, { locale: locale.value });
const start = computed(() => Math.min(...props.faults.map((one) => Date.parse(one.from)).filter(Number.isFinite), props.now - 86_400_000));
const along = (moment) => Math.min(100, Math.max(0, ((Date.parse(moment) - start.value) / (props.now - start.value)) * 100));
/** The more often, the larger the bead, by its area and between two bounds. */
const most = computed(() => Math.max(1, ...props.faults.map((one) => one.times)));
const large = (times) => 14 + Math.sqrt(times / most.value) * 18;
const ropes = computed(() => props.faults.map((one) => {
    const [from, to] = [along(one.from), along(one.to)];

    return { ...one, hue: one.isWide ? 'coral' : 'amber', style: { '--from': `${from.toFixed(2)}%`, '--long': `${(to - from).toFixed(2)}%`, '--to': `${to.toFixed(2)}%`, '--bead': `${large(one.times).toFixed(0)}px` } };
}));
const keys = computed(() => [
    { key: 'wide', hue: 'coral', is: ropes.value.some((one) => one.isWide) },
    { key: 'one', hue: 'amber', is: ropes.value.some((one) => !one.isWide) },
    { key: 'held', hue: null, is: ropes.value.some((one) => one.isHeld) },
].filter((one) => one.is));
</script>

<template>
  <div class="lives">
    <ul class="lives__all">
      <li v-for="one in ropes" :key="one.key">
        <button type="button" class="lives__one" :class="`hue-${one.hue}`" :aria-pressed="String(chosen) === String(one.key) ? 'true' : 'false'" @click="chosen = one.key">
          <span class="lives__name"><bdi dir="auto">{{ one.name }}</bdi><small>{{ one.where }}</small></span>
          <span class="lives__way" :style="one.style" aria-hidden="true"><i class="lives__rope" /><i class="lives__bead" :class="{ 'lives__bead--held': one.isHeld }" /></span>
          <span class="lives__times"><b>{{ number(one.times) }}</b><span class="sr-only">{{ inOneLine([tn('admin.errors.times', one.times), t(`admin.errors.lives.${one.isWide ? 'wide' : 'one'}`), one.isHeld ? t('admin.errors.lives.held') : null, t('admin.errors.lives.since', { from: formatDate(one.from, locale), to: formatDate(one.to, locale) })], locale) }}</span></span>
        </button>
      </li>
    </ul>
    <p class="lives__days" aria-hidden="true"><span><bdi>{{ formatDate(new Date(start).toISOString(), locale) }}</bdi></span><span>{{ t('admin.errors.lives.now') }}</span></p>
    <ul class="lives__key">
      <li v-for="one in keys" :key="one.key" :class="one.hue ? `hue-${one.hue}` : null"><i :class="{ 'is-ring': one.key === 'held' }" aria-hidden="true" />{{ t(`admin.errors.lives.${one.key}`) }}</li>
    </ul>
  </div>
</template>

<style scoped>
.lives { --names: minmax(0, 34%); --times: 44px; container-type: inline-size; display: grid; gap: var(--space-3); }
.lives__all, .lives__key { margin: 0; padding: 0; list-style: none; }
.lives__one { position: relative; display: grid; grid-template-columns: var(--names) minmax(0, 1fr) var(--times); align-items: center; gap: var(--space-4); inline-size: 100%; min-block-size: 62px; padding: var(--space-2) 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.lives__one::after { content: ''; position: absolute; inset: 0 calc(-1 * var(--space-3)); border-radius: var(--corner-inner); }
.lives__one:hover::after { background: color-mix(in srgb, var(--text) 5%, transparent); }
.lives__one[aria-pressed='true']::after { background: color-mix(in srgb, var(--text) 10%, transparent); }
.lives__one:focus-visible { outline: none; }
.lives__one:focus-visible::after { outline: 2px solid var(--text); }
.lives__name { display: grid; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); }
.lives__name bdi { display: -webkit-box; overflow: hidden; overflow-wrap: anywhere; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.lives__name small { color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-text); }
/* The days go one way in both languages. */
.lives__way { position: relative; direction: ltr; block-size: 34px; margin-inline: 0 var(--space-4); border-inline-end: 1.5px solid var(--text-3); }
.lives__way::before { content: ''; position: absolute; inset: 16px 0 auto; border-block-start: 1.5px dotted var(--text-3); opacity: 0.55; }
.lives__rope { position: absolute; inset-block-start: 12px; left: var(--from); inline-size: var(--long); min-inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: linear-gradient(90deg, color-mix(in srgb, var(--hue) 30%, transparent), var(--hue)); }
.lives__bead { position: absolute; inset-block-start: 17px; left: var(--to); inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); background: var(--hue); transform: translate(-50%, -50%); }
.lives__bead--held { box-sizing: border-box; border: 4px solid var(--hue); background: var(--tile); }
.lives__times { font-size: var(--type-4); font-weight: var(--weight-lead); text-align: end; }
.lives__days { display: flex; justify-content: space-between; direction: ltr; margin: 0; margin-inline-start: 0; padding-inline: calc(var(--times) + var(--space-4)) calc(34% + var(--space-4)); color: var(--text-3); font-size: var(--type-0); }
html:not([dir='rtl']) .lives__days { padding-inline: calc(34% + var(--space-4)) calc(var(--times) + var(--space-4)); }
.lives__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); color: var(--text-2); font-size: var(--type-1); }
.lives__key li { display: flex; align-items: center; gap: var(--space-2); }
.lives__key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--hue); }
.lives__key .is-ring { box-sizing: border-box; border: 3px solid var(--text-2); background: none; }
@container (max-width: 520px) {
  .lives__one { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); }
  .lives__way { grid-column: 1 / -1; grid-row: 2; }
  .lives__days, html:not([dir='rtl']) .lives__days { padding-inline: 0; }
}
</style>
