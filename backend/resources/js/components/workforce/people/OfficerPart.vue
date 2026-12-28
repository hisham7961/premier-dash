<script setup>
/*
 * An officer of the law or the strategy as an employee: what its own center says of its mandate, its pause, its
 * last runs and what waits for a yes. Everything is changed there, so that there is one mandate and one switch.
 */
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.officer.${key}`, values);
const known = (group, key) => t(`workforce.people.officer.${group}.${key}`, {}, '') || word(`${group}.unknown`);
const day = (value) => formatDate(value, locale.value);
const read = useWorkforceResource((ask) => ask(`/deployments/${props.one.id}/officer`), { ready: () => props.one.officer !== null });

const mandate = (its) => (its === null ? word('none') : [
    its.given_by && word('given', { name: asWritten(its.given_by) }), its.since && word('since', { day: day(its.since) }), its.until && word('until', { day: day(its.until) }),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));
const facts = (its) => [
    { key: 'state', label: word('state'), value: known('states', its.state), sentence: true, note: its.pause === null ? null : its.pause.until ? word('pause', { day: day(its.pause.until) }) : word('pausedOpen') },
    { key: 'mandate', label: word('mandate'), value: mandate(its.mandate), sentence: true },
    { key: 'next', label: word('next'), value: its.mandate?.next_at && formatDateTime(its.mandate.next_at, locale.value) },
    { key: 'waiting', label: word('waiting'), value: its.waiting > 0 ? formatNumber(its.waiting) : word('waitingNone'), sentence: true },
];
const called = (run) => inLocale(run, 'name', locale.value) ?? known('ran', run.state);
</script>

<template>
  <WorkforceRegion v-if="one.officer" :title="word('title')" :subtitle="word('body')" :resource="read" framed>
    <div class="officers">
      <section v-for="its in read.data.value.data.companies" :key="its.company.id">
        <h3 v-if="read.data.value.data.companies.length > 1"><bdi>{{ inLocale(its.company, 'name', locale) }}</bdi></h3>
        <p v-if="its.why" class="quiet">{{ word('closed') }}</p>
        <template v-else>
          <FactList :facts="facts(its)" />
          <h4>{{ word('runs') }}</h4>
          <ul v-if="its.runs.length > 0"><li v-for="run in its.runs" :key="run.id"><OpenableName :to="run.to"><bdi>{{ isolateFigures(word('run', { day: day(run.at) })) }}</bdi></OpenableName> <span class="quiet">{{ called(run) }}</span></li></ul>
          <p v-else class="quiet">{{ word('runsNone') }}</p>
          <OpenableLink class="way" :to="its.to">{{ word('open') }}</OpenableLink>
        </template>
      </section>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.officers { display: grid; }
.officers section { padding: var(--space-4) var(--space-4); }
.officers section + section { border-block-start: 1px solid var(--border); }
.officers h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.officers h4 { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.officers ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
.officers a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); }
@media (max-width: 640px) { .officers section { padding-inline: 0; } }
</style>
