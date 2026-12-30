<script setup>
/*
 * What the engine found, on a dashboard somebody arranged: how many matters wait, and the first of them by name. It says; the piece it
 * stands in opens the page where each is read and decided. It tells its piece how many wait, so that the signal ground is worn only
 * while something does.
 */
import { computed, watch } from 'vue';
import ResourceState from '../ResourceState.vue';
import { isolateFigures } from '../figureText.js';
import { insights } from '../../api/endpoints.js';
import { formatNumber } from '../../lib/format.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const props = defineProps({
    /** The companies the dashboard is about, as the server held them against this reader. Without them, those of the page. */
    companies: { type: Array, default: null },
});
const emit = defineEmits(['waits']);

const { t, tn, locale } = useI18n();
const filters = useFilterStore();
const read = useResource((signal) => insights.list(props.companies ? { ...filters.query, companies: props.companies } : filters.query, signal), { immediate: true });
const rows = computed(() => read.data.value?.data ?? []);
const FIRST = 3;

watch(() => [filters.query, props.companies], () => read.load(), { deep: true });
watch(() => (read.data.value ? rows.value.length : null), (many) => emit('waits', many), { immediate: true });
</script>

<template>
  <ResourceState :resource="read" :rows="2">
    <div class="waits">
      <p v-if="!rows.length" class="waits__none">{{ t(Object.keys(read.data.value?.meta?.unavailable ?? {}).length ? 'insights.quietPartialTitle' : 'insights.clean') }}</p>
      <template v-else>
        <p class="waits__many"><b class="big">{{ formatNumber(rows.length, { locale }) }}</b>{{ tn('insights.found', rows.length) }}</p>
        <ol>
          <li v-for="(one, index) in rows.slice(0, FIRST)" :key="`${one.kind}:${one.subject ?? index}`">{{ locale === 'ar' ? isolateFigures(one.title) : one.title }}</li>
        </ol>
      </template>
    </div>
  </ResourceState>
</template>

<style scoped>
.waits { display: flex; flex: 1; flex-direction: column; justify-content: flex-end; gap: var(--space-2); min-inline-size: 0; padding-inline-end: var(--space-7); }
.waits__none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.waits__many { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); }
.waits__many b { font-size: var(--figure-middle); line-height: var(--leading-tight); }
.waits ol { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
/* A matter is said in two lines at most: the first words of several are the same company. */
.waits li { display: -webkit-box; overflow: hidden; font-size: var(--type-1); line-height: var(--leading-head); -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; }
</style>
