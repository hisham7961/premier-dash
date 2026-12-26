<script setup>
/* The latest results of an employee. Each opens on its own page, where it says what it rests on. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const FEW = 5;
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const who = `d${props.one.id}`;
const read = useWorkforceResource((ask) => ask('/results', { who, per_page: FEW }));
const rows = computed(() => read.data.value?.data ?? []);
const total = computed(() => read.data.value?.meta?.total ?? 0);
</script>

<template>
  <WorkforceRegion :title="word('results')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('resultsNone')">
    <ul class="results">
      <li v-for="made in rows" :key="made.id">
        <p class="results__name"><OpenableName :to="made.is_closed_to_you ? null : made.to"><bdi>{{ made.is_closed_to_you ? word('closedWork') : made.title }}</bdi></OpenableName></p>
        <p v-if="inLocale(made.first_line, 'text', locale)" class="results__says"><bdi>{{ inLocale(made.first_line, 'text', locale) }}</bdi></p>
        <p class="results__about"><StateMark of="result" :state="made.state" /> <time :datetime="made.at">{{ formatDateTime(made.at, locale) }}</time></p>
      </li>
    </ul>
    <OpenableLink class="way" :to="{ path: '/workforce/results', query: { who } }">{{ word('resultsAll') }}<template v-if="total > rows.length"> ({{ formatNumber(total) }})</template></OpenableLink>
  </WorkforceRegion>
</template>

<style scoped>
.results { margin: 0; padding: 0; list-style: none; }
.results li { padding: 12px 0; border-block-end: 1px solid var(--border); }
.results li:last-child { border-block-end: 0; }
.results p { margin: 0; overflow-wrap: anywhere; }
.results__name { font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); }
.results__says { font-size: 13.5px; line-height: 1.7; color: var(--text); }
.results__about { display: flex; flex-wrap: wrap; gap: 0 12px; font-size: 12.5px; line-height: 1.7; color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
</style>
