<script setup>
/* When this scenario was worked out, by this reader, and under which rules. */
import { computed } from 'vue';
import ClosedList from './ClosedList.vue';
import ResourceState from '../../ResourceState.vue';
import { simulations as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    scenario: { type: Object, required: true },
    /** The run on screen, when it is a past one. */
    open: { type: Number, default: null },
});

const { t, tn, locale } = useI18n();

// Opening a scenario is itself a run, so the list is asked for again with each answer.
const runs = useCompanyResource((signal) => api.runs(props.scenario.id, signal), () => [props.scenario.id, props.scenario.last_run_at].join());
const rows = computed(() => runs.data.value?.data ?? []);

const said = (run) => t(run.times > 1 ? 'legal.scenario.runs.several' : 'legal.scenario.runs.once', {
    date: formatDateTime(run.last_ran_at, locale.value),
    rules: formatDate(run.as_of, locale.value),
    times: tn('legal.scenario.runs.times', run.times),
});
const versions = (run) => run.rule_versions.map((one) => t('legal.scenario.runs.rule', { rule: nameIn(inLanguage(locale.value, one.title, one.title_ar) || one.rule_key), pack: one.pack, version: one.pack_version }));
</script>

<template>
  <ResourceState :resource="runs" :rows="2">
    <ol class="runs">
      <li v-for="run in rows" :key="run.id">
        <p class="runs__when">
          {{ isolateFigures(said(run)) }}
          <strong v-if="run.id === open">{{ t('legal.scenario.runs.shown') }}</strong>
          <router-link v-else :to="{ query: { run: run.id } }">{{ t('legal.scenario.runs.open') }}</router-link>
        </p>
        <ClosedList :title="tn('legal.scenario.runs.rested', run.rule_versions.length)" :items="versions(run)" />
      </li>
    </ol>
    <p class="runs__note">{{ inLanguage(locale, runs.data.value.meta.note, runs.data.value.meta.note_ar) }}</p>
  </ResourceState>
</template>

<style scoped>
.runs { margin: 0; padding: 2px 16px; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.runs li { padding-block: 10px; }
.runs li + li { border-block-start: 1px solid var(--border); }
.runs__when { display: flex; flex-wrap: wrap; gap: 2px 12px; margin: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.runs__when a { font-weight: 600; color: var(--brand-ink); }
.runs__note { margin: 8px 4px 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
