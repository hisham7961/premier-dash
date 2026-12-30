<script setup>
/* Whose right an account is read with, and when it runs out: the one that ends first, beside where the account stands. The page of its rights tells all of them. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    secrets: { type: Array, required: true }, /** Where all of its rights are told. */ to: { type: Object, default: null }, grips: { type: Object, default: () => ({}) },
    /** The act that renews it, where this reader may and nothing else on the page offers it. */
    renew: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.right.${key}`, values);
const day = (moment) => formatDate(moment, locale.value);
const first = computed(() => props.secrets.filter(({ is_there: there }) => there).sort((a, b) => (a.until ?? '9').localeCompare(b.until ?? '9'))[0] ?? null);
const presses = computed(() => Boolean(first.value?.is_over || first.value?.ends_soon));
const lead = computed(() => (first.value === null ? word('none') : first.value.until === null ? word('noEnd') : word(first.value.is_over ? 'endedOn' : 'endsOn', { day: day(first.value.until) })));
</script>

<template>
  <Tile :title="word('title')" :hue="presses ? 'coral' : null" :to="to" :wide="12" :grips="grips">
    <p class="until">{{ isolateFigures(lead) }}</p>
    <p v-if="first" class="by">{{ isolateFigures(first.by ? word('since', { name: asWritten(first.by), day: day(first.since) }) : word('sinceNobody', { day: day(first.since) })) }}</p>
    <p v-if="first?.ends_soon && !first.is_over" class="by">{{ word('soon') }}</p>
    <div v-if="renew && presses" class="act"><UiButton size="sm" @click="renew.run">{{ renew.label }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.until { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.by { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--on, var(--text-2)); }
.act { margin-block-start: var(--space-4); }
</style>
