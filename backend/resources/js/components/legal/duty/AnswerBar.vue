<script setup>
/*
 * What the rules answered, as one bar: what applies is whole, what nobody can decide is hatched, what an exemption lets go is teal,
 * what does not apply is the groove. Bars that stand under each other are measured by the longest of them (`most`), and each part
 * carries its count, so that no column of noughts stands beside it. The big one stands under its figures and carries none. An answer nobody gave is heard
 * and not drawn; where nothing was asked at all the groove is bare.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { formatNumber } from '../../../lib/format.js';
import { OTHER_ANSWERS } from '../../../lib/whatApplies.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ yes, unknown, exempt, no }`, as the server counts them. */
    counts: { type: Object, required: true },
    most: { type: Number, required: true },
    big: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const DRAWN = { yes: ['full', 'sky'], unknown: ['open', 'amber'], exempt: ['full', 'teal'], no: ['rest', 'chalk'] };
const parts = computed(() => ['yes', ...OTHER_ANSWERS].map((key) => ({ key, count: props.counts[key], look: DRAWN[key][0], hue: DRAWN[key][1], label: t(`legal.applies.columns.${key}`) })));
</script>

<template>
  <span class="answers" :class="{ 'answers--big': big }">
    <template v-for="part in parts" :key="part.key">
      <span v-if="part.count > 0" class="answers__part" :class="[`answers__part--${part.key}`, `hue-${part.hue}`]" :style="{ inlineSize: `${(part.count / most) * 100}%` }" :title="part.label">
        <Stretch :look="part.look" :hue="part.hue" :round="big ? 14 : 8" />
        <span class="sr-only">{{ part.label }}: </span><b class="num" :class="{ 'sr-only': big }">{{ formatNumber(part.count, { locale }) }}</b>
      </span>
      <span v-else class="sr-only">{{ part.label }}: {{ formatNumber(part.count, { locale }) }}</span>
    </template>
    <i v-if="parts.every(({ count }) => count === 0)" class="answers__nil" aria-hidden="true" />
  </span>
</template>

<style scoped>
.answers { display: flex; gap: var(--space-1); min-inline-size: 0; block-size: 26px; }
.answers__part { position: relative; display: grid; place-items: center; flex: 0 1 auto; min-inline-size: 26px; font-size: var(--type-1); color: var(--sky-on); }
.answers__part > .stretch { position: absolute; inset: 0; block-size: 100%; }
.answers__part b { position: relative; background: var(--hue); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.answers__part--exempt { color: var(--teal-on); }
.answers__part--unknown b { padding: var(--space-1) var(--space-2); color: var(--text); background: var(--tile); border-radius: var(--corner-pill); }
.answers__part--no b { color: var(--text); background: none; }
.answers--big { flex: 1 1 56px; min-block-size: 56px; max-block-size: 128px; }
.answers__nil { inline-size: 26px; block-size: 6px; margin-block: auto; border-radius: var(--corner-pill); background: var(--up); }
</style>
