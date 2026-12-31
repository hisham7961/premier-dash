<script setup>
/*
 * Our sites as somebody finds them: under each one a light for every visit of ours, lit where it answered, out where it did not and hatched
 * where nothing could be said. Under the lights stands how many findings are open, a mark each, the first in the hue of the worst.
 *
 *     <SiteLights :sites="[{ id, name, host, to, percent, visits, known, says, open, worst, worstName, about }]" :label />
 */
import { computed } from 'vue';
import { formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { percentOf, SEVERITY_HUES } from '../../../lib/strategy/presence.js';
import { RouterLink } from 'vue-router';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ sites: { type: Array, required: true }, label: { type: String, required: true } });
const { t, locale } = useI18n();
const MOST = 12;
const drawn = computed(() => props.sites.map((one) => {
    const answered = one.percent === null ? 0 : Math.round((Number(one.percent) * one.known) / 100);
    const all = [...Array(answered).fill('lit'), ...Array(one.known - answered).fill('out'), ...Array(Math.max(0, one.visits - one.known)).fill('open')];

    return { ...one, lights: all.slice(0, MOST), share: percentOf(one.percent, locale.value), hue: SEVERITY_HUES[one.worst] ?? 'graphite', marks: Math.min(MOST, one.open), isDown: one.percent !== null && Number(one.percent) < 50 };
}));
</script>

<template>
  <ul class="sites" :aria-label="label">
    <li v-for="one in drawn" :key="one.id" class="site" :class="{ 'is-down': one.isDown }">
      <b class="site__share num">{{ one.share ? isolateFigures(one.share) : '—' }}</b>
      <span class="site__says">{{ isolateFigures(one.says) }}</span>
      <span class="site__lights" aria-hidden="true"><i v-for="(light, n) in one.lights" :key="n" :class="`is-${light}`" /></span>
      <RouterLink class="site__name" :to="one.to"><bdi>{{ one.name }}</bdi></RouterLink>
      <span class="site__host"><bdi dir="ltr">{{ one.host }}</bdi></span>
      <span class="site__open" :class="`hue-${one.hue}`"><span aria-hidden="true"><i v-for="n in one.marks" :key="n" /></span>{{ isolateFigures(one.worst ? formatFacts([one.openSays, one.worstName], locale) : one.openSays) }}</span>
      <span class="site__about">{{ isolateFigures(one.about) }}</span>
    </li>
  </ul>
</template>

<style scoped>
.sites { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-5) var(--space-4); margin: 0; padding: 0; list-style: none; }
.site { display: grid; align-content: start; gap: 0; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.site__share { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.is-down .site__share { color: var(--coral-ink); }
.site__says, .site__host, .site__about { color: var(--text-3); overflow-wrap: anywhere; }
.site__lights { display: flex; gap: var(--space-1); align-items: end; block-size: 118px; margin-block: var(--space-3) var(--space-4); }
.site__lights i { flex: 0 1 28px; block-size: 100%; border-radius: var(--corner-pill); }
.site__lights .is-lit { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.site__lights .is-out { block-size: 28px; background: var(--coral-hue); }
.site__lights .is-open { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); }
.site__name { color: var(--text); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-decoration: none; overflow-wrap: anywhere; }
.site__name:hover { text-decoration: underline; }
.site__open { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); font-weight: var(--weight-word); }
.site__open > span { display: flex; flex-wrap: wrap; gap: var(--space-1); min-block-size: 11px; }
.site__open i { inline-size: 11px; block-size: 11px; border-radius: var(--corner-pill); background: var(--rest-lit); }
.site__open i:first-child { background: var(--hue); }
/* On a phone the lights stand beside the figure they add up to, and the site is told under both. */
@media (max-width: 560px) {
    .sites { grid-template-columns: minmax(0, 1fr); }
    .site { grid-template-columns: 6rem minmax(0, 1fr); }
    .site > :not(.site__share, .site__says, .site__lights) { grid-column: 1 / -1; }
    .site__share { align-self: end; }
    .site__says { grid-area: 2 / 1; }
    .site__lights { grid-area: 1 / 2 / 3 / 3; justify-content: end; block-size: 60px; margin-block: 0 var(--space-3); }
    .site__lights i { flex-basis: 20px; }
    .site__lights .is-out { block-size: 20px; }
}
</style>
