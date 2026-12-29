<script setup>
/*
 * Whether what was approved was also carried out: how many of all, over one run in which each decision has a length, full where it is done,
 * half full where it is under way, hollow where nobody has begun and hatched where it was closed without.
 *
 *     <CarriedOut :steps="[{ key: 'waits' | 'underway' | 'done' | 'dropped', name, count }]" :grips />
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ steps: { type: Array, required: true }, grips: { type: Object, default: undefined } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.account.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const there = computed(() => props.steps.filter(({ count }) => count > 0));
const all = computed(() => there.value.reduce((sum, { count }) => sum + count, 0));
const done = computed(() => props.steps.find(({ key }) => key === 'done')?.count);
</script>

<template>
  <Tile :title="word('carried')" :hue="all > 0 ? 'teal' : null" :wide="12" :grips="grips">
    <template v-if="all > 0">
      <p class="carried"><b class="num">{{ number(done) }}</b><span>{{ isolateFigures(word('doneOf', { all: number(all) })) }}</span></p>
      <span class="carried__run" aria-hidden="true"><i v-for="one in there" :key="one.key" :class="`is-${one.key}`" :style="{ flexGrow: one.count }" /></span>
      <p class="carried__names"><span v-for="one in there.filter(({ key }) => key !== 'done')" :key="one.key"><b class="num">{{ number(one.count) }}</b> {{ one.name }}</span></p>
    </template>
    <p v-else class="note">{{ word('noneApproved') }}</p>
  </Tile>
</template>

<style scoped>
.carried { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); }
.carried b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.carried__run { direction: ltr; display: flex; gap: 4px; margin-block-start: auto; padding-block-start: var(--space-3); }
.carried__run i { flex: 1 1 0; block-size: 26px; border-radius: 13px; box-shadow: inset 0 0 0 3px currentColor; }
.carried__run .is-done { background: currentColor; }
.carried__run .is-underway { background: linear-gradient(90deg, currentColor 50%, transparent 50%); }
.carried__run .is-dropped { background: repeating-linear-gradient(135deg, currentColor 0 2px, transparent 2px 6px); box-shadow: none; }
.carried__names { display: grid; gap: 2px; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-head); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
