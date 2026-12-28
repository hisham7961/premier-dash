<script setup>
/* Every time this source was read or could not be, the latest first. */
import { computed, ref } from 'vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ looks: { type: Object, required: true } });

const { t, locale } = useI18n();
const FIRST = 5;
const all = ref(false);
const rows = computed(() => props.looks.data.value?.data ?? []);
const shown = computed(() => (all.value ? rows.value : rows.value.slice(0, FIRST)));
</script>

<template>
  <ResourceState :resource="looks" :rows="3">
    <ol v-if="rows.length > 0" class="looks">
      <li v-for="look in shown" :key="look.id">
        <time :datetime="look.checked_at"><bdi>{{ formatDateTime(look.checked_at, locale) }}</bdi></time>
        <span>{{ said(look.said, locale) }}</span>
      </li>
    </ol>
    <p v-else class="none">{{ t('legal.source.looksNone') }}</p>
    <UiButton v-if="rows.length > shown.length" variant="ghost" size="sm" @click="all = true">{{ isolateFigures(t('legal.source.looksAll', { n: formatNumber(rows.length, { locale }) })) }}</UiButton>
  </ResourceState>
</template>

<style scoped>
.looks { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.looks li { display: grid; gap: 0 var(--space-4); padding: var(--space-3) var(--space-4); }
.looks li + li { border-block-start: 1px solid var(--border); }
.looks time { font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 720px) {
    .looks li { grid-template-columns: 13rem minmax(0, 1fr); align-items: baseline; }
}
</style>
