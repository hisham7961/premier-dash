<script setup>
/*
 * What is watched, as rounds about one middle: a ring for each rhythm, the most frequent innermost and named at its top, a bead on it
 * for each subject. A bead that found something carries how many findings; one that found nothing is small and whole; a bare ring has
 * not been looked at; a cross did not finish, and a dashed edge could not see everything. A bead opens its subject.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, beads: [{ key, name, look, found, says, to }] }]`; look: found | nothing | never | stopped | running, and `blind`. */
    rings: { type: Array, required: true },
    label: { type: String, required: true },
});
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();

/** Of the whole box. The name of a ring stands at its top, so the beads keep clear of it. */
const FIRST = 12, LAST = 46, CLEAR = 42;
/** Half of what a name takes of the ring it stands on, by the same measure, and the angle that opens for it. */
const ROOM = 8.5;
const laid = computed(() => props.rings.map((ring, at) => {
    const radius = props.rings.length < 2 ? (FIRST + LAST) / 2 : FIRST + ((LAST - FIRST) * at) / (props.rings.length - 1);
    const clear = CLEAR + (props.rings.length - at) * 6, step = (360 - clear * 2) / ring.beads.length;

    // Each ring begins a little further round than the one inside it, so that the beads never stand in rows.
    const turn = (((at * 0.38) % 1) - 0.4) * step * 0.9;

    return { ...ring, radius, open: Number(((Math.asin(Math.min(1, ROOM / radius)) * 180) / Math.PI).toFixed(1)), beads: ring.beads.map((bead, i) => {
        const angle = ((clear + step * (i + 0.5) + turn - 90) * Math.PI) / 180;

        return { ...bead, x: 50 + radius * Math.cos(angle), y: 50 + radius * Math.sin(angle) };
    }) };
}));
const pointed = computed(() => laid.value.flatMap(({ beads }) => beads).find(({ key }) => key === near.value) ?? null);
</script>

<template>
  <figure class="rounds" role="group" :aria-label="label">
    <div class="rounds__field" @pointerleave="near = null">
      <template v-for="ring in laid" :key="ring.key">
        <svg class="rounds__ring" aria-hidden="true" :style="{ inlineSize: `${ring.radius * 2}%`, blockSize: `${ring.radius * 2}%` }"><circle cx="50%" cy="50%" r="50%" pathLength="360" :stroke-dasharray="`0 ${ring.open} ${360 - 2 * ring.open} ${ring.open}`" /></svg>
        <span class="rounds__name" :style="{ 'inset-block-start': `${50 - ring.radius}%` }">{{ ring.name }}</span>
        <router-link
          v-for="bead in ring.beads" :key="bead.key" :to="bead.to" class="bead" :class="[`bead--${bead.look}`, { 'bead--blind': bead.blind, 'bead--near': near === bead.key }]"
          :style="{ left: `${bead.x}%`, top: `${bead.y}%` }" :title="`${bead.name}: ${bead.says}`" @pointerenter="near = bead.key" @focus="near = bead.key" @blur="near = null"
        ><i aria-hidden="true"><template v-if="bead.look === 'found'">{{ formatNumber(bead.found, { locale }) }}</template></i><span class="sr-only">{{ bead.name }}: {{ isolateFigures(bead.says) }}</span></router-link>
      </template>
    </div>
    <figcaption class="rounds__near" aria-hidden="true"><template v-if="pointed"><b>{{ pointed.name }}</b> {{ isolateFigures(pointed.says) }}</template></figcaption>
  </figure>
</template>

<style scoped>
.rounds { display: grid; justify-items: center; gap: var(--space-2); margin: 0; }
.rounds__field { position: relative; inline-size: 100%; max-inline-size: 24rem; aspect-ratio: 1; }
/* Opened at the top, where its name stands. */
.rounds__ring { position: absolute; inset: 0; margin: auto; overflow: visible; fill: none; stroke: color-mix(in srgb, currentColor 32%, transparent); stroke-width: 1; transform: rotate(-90deg); }
.rounds__name { position: absolute; inset-inline: 0; justify-self: center; inline-size: fit-content; margin-inline: auto; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-tight); white-space: nowrap; transform: translateY(-50%); }
.bead { position: absolute; z-index: 1; display: grid; place-items: center; inline-size: 34px; block-size: 34px; color: inherit; text-decoration: none; transform: translate(-50%, -50%); }
.bead i { box-sizing: border-box; display: grid; place-items: center; inline-size: 14px; block-size: 14px; font-style: normal; border-radius: 50%; background: currentColor; transition: transform var(--time-quick) var(--spring); }
.bead--found i { inline-size: 28px; block-size: 28px; font-size: var(--type-1); font-weight: var(--weight-figure); }
.bead--found i, .bead--stopped i { background: var(--on); color: var(--fill-a); }
.bead--never i { background: var(--fill-a); border: 2px solid currentColor; }
.bead--running i { position: relative; overflow: hidden; background: var(--fill-a); border: 2px solid currentColor; }
.bead--running i::before { content: ''; position: absolute; inset: 0 50% 0 0; background: currentColor; }
.bead--stopped i { inline-size: 24px; block-size: 24px; font-size: var(--type-2); }
.bead--stopped i::before { content: '×'; font-weight: var(--weight-lead); }
.bead--blind i { outline: 2px dashed currentColor; outline-offset: 2px; }
.bead--near i { transform: scale(1.25); }
.rounds__near { min-block-size: 2.6em; font-size: var(--type-1); line-height: var(--leading-head); text-align: center; }
</style>
