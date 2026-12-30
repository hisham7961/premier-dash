<script setup>
/*
 * What a company's bodies decided, on the days they decided it, and under it what an authority did about each.
 *
 * They are two lines because they are two things: a decision stands on the upper one, whole where it is on record here and hatched
 * while it is not, and reaches the lower one only when an authority registered it. A bead opens its decision. The one that is
 * pointed at is named over the lines; until one is, that is the latest of those that wait for nothing: what waits is named beside it.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { laidInTime } from '../../../lib/decisionsInTime.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({
    /** Rows of `ActRegister`, the latest first, each with its `act` as the server gave it. */
    rows: { type: Array, required: true },
    to: { type: Function, required: true },
});

const { t } = useI18n();
const host = ref(null);
const width = useWidth(host, 640);
const near = ref(null);
const line = computed(() => laidInTime(props.rows.map(({ act }) => act), (40 / Math.max(width.value, 200)) * 100));
const rowOf = (id) => props.rows.find((row) => row.id === id);
const named = computed(() => rowOf(near.value) ?? props.rows.find(({ waits }) => !waits) ?? props.rows[0]);
const HUES = { done: 'teal', awaited: 'amber', refused: 'coral' };
</script>

<template>
  <div class="time" @pointerleave="near = null">
    <p class="time__name"><bdi>{{ named.title }}</bdi></p>
    <p class="time__about">{{ isolateFigures(named.about) }}</p>
    <p class="time__state">{{ named.chip.label }}</p>
    <div v-if="line.beads.length > 0" ref="host" class="time__lines" :style="{ '--levels': line.levels }">
      <i class="time__line time__line--here" aria-hidden="true" /><i class="time__line time__line--there" aria-hidden="true" />
      <span class="time__says time__says--here">{{ t('legal.governance.state.recorded') }}</span>
      <span class="time__says time__says--there">{{ t('legal.decision.registered') }}</span>
      <span v-for="one in line.years" :key="one.year" class="time__year" :style="{ '--at': `${one.at}%` }" aria-hidden="true">{{ String(one.year) }}</span>
      <ul>
        <li v-for="bead in line.beads" :key="bead.id" :style="{ '--at': `${bead.at}%`, '--level': bead.level }" :class="{ 'is-near': named.id === bead.id }" @pointerover="near = bead.id" @focusin="near = bead.id" @focusout="near = null">
          <i v-if="bead.authority" class="time__stem" :class="[`hue-${HUES[bead.authority]}`, `is-${bead.authority}`]" aria-hidden="true" />
          <OpenableName :to="to(bead.id)" class="bead"><i :class="{ hatched: !bead.held }" aria-hidden="true" /><span class="sr-only">{{ rowOf(bead.id).title }}</span></OpenableName>
          <i v-if="bead.authority" class="time__there" :class="[`hue-${HUES[bead.authority]}`, `is-${bead.authority}`]" aria-hidden="true" />
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.time { flex: 1 1 auto; display: flex; flex-direction: column; }
.time p { margin: 0; overflow-wrap: anywhere; }
.time__name { font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.time__about, .time__state { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.time__state { color: var(--text); font-weight: var(--weight-word); }
/* The upper line stands so high that every bead over it has its place, and the lower one near the foot with the years under it. */
.time__lines { --deep: 62px; --here: calc(var(--deep) + 74px); position: relative; margin-block-start: auto; block-size: calc(var(--here) + var(--levels) * 38px + 14px); min-block-size: 210px; }
.time__line { position: absolute; inset-inline: 0; block-size: 4px; border-radius: var(--corner-pill); }
.time__line--here { inset-block-end: var(--here); background: var(--sky); opacity: 0.55; }
.time__line--there { inset-block-end: var(--deep); background: var(--groove); }
.time__says { position: absolute; inset-inline-start: 0; font-size: var(--type-1); color: var(--text-2); }
.time__says--here { inset-block-end: calc(var(--here) - 40px); }
.time__says--there { inset-block-end: calc(var(--deep) - 34px); }
.time__year { position: absolute; inset-block-end: 0; inset-inline-start: var(--at); padding-inline-start: var(--space-2); border-inline-start: 1px solid var(--groove); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.time ul { margin: 0; padding: 0; list-style: none; }
.time__stem, .time__there, .bead { position: absolute; }
.bead { z-index: 1; display: grid; place-items: center; inline-size: 40px; block-size: 44px; inset-inline-start: calc(var(--at) - 20px); inset-block-end: calc(var(--here) - 20px + var(--level) * 38px); border-radius: var(--corner-pill); }
.bead i { inline-size: 28px; block-size: 28px; border-radius: 50%; background-color: var(--sky); transition: transform var(--time-quick) var(--spring), box-shadow var(--time-quick); }
.bead i.hatched { background-color: var(--surface); --hatch-line: var(--sky); }
.is-near .bead i { transform: scale(1.2); box-shadow: 0 0 0 4px color-mix(in srgb, var(--sky) 34%, transparent); }
.bead:focus-visible { outline: 2px solid var(--signal-ink); }
.time__stem { inset-block-end: calc(var(--deep) + 4px); block-size: calc(var(--here) - var(--deep) + var(--level) * 38px); inset-inline-start: calc(var(--at) - 2px); border-inline-start: 4px solid var(--hue); }
.time__stem.is-awaited { border-inline-start-style: dashed; }
.time__stem.is-refused { inset-block-end: calc(var(--deep) + 26px); block-size: calc(var(--here) - var(--deep) - 22px + var(--level) * 38px); }
.time__there { inset-block-end: calc(var(--deep) - 8px); inline-size: 20px; block-size: 20px; inset-inline-start: calc(var(--at) - 10px); box-sizing: border-box; border: 4px solid var(--hue); border-radius: 50%; background: var(--hue); }
.time__there.is-awaited { background: var(--surface); border-style: dashed; border-width: 2px; }
.time__there.is-refused { inset-block-end: calc(var(--deep) + 18px); inline-size: 26px; block-size: 6px; inset-inline-start: calc(var(--at) - 13px); border: 0; border-radius: var(--corner-pill); }
</style>
