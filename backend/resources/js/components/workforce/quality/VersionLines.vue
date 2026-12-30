<script setup>
/* The versions of one employee, the latest first: how each stands and how many results it made, with a line as long as its share of them. */
import { computed } from 'vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ versions: { type: Array, required: true } });

const { t, locale } = useI18n();
const count = (value) => formatNumber(value, { locale: locale.value });
const most = computed(() => Math.max(1, ...props.versions.map(({ results }) => results)));
</script>

<template>
  <ul class="versions">
    <li v-for="one in versions" :key="one.id">
      <p><strong>{{ isolateFigures(t('workforce.quality.employee.version', { n: count(one.number) })) }}</strong> <span>{{ t(`workforce.quality.versionStates.${one.state}`) }}</span></p>
      <p><span>{{ t('workforce.quality.employee.results') }}</span> <strong class="figures">{{ count(one.results) }}</strong></p>
      <i v-if="versions.length > 1" aria-hidden="true"><b :style="{ inlineSize: `${(one.results / most) * 100}%` }" /></i>
    </li>
  </ul>
</template>

<style scoped>
.versions { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.versions li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.versions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.versions strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.versions span { color: var(--text-2); }
.versions i { flex: 1 0 100%; block-size: 8px; border-radius: var(--corner-pill); background: var(--rest); }
.versions b { display: block; block-size: 100%; border-radius: inherit; background: var(--teal-fill); }
</style>
