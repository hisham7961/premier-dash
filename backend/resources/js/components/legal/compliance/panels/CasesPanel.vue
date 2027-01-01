<script setup>
/*
 * Disputes and proceedings that are still open, along the days they have to be answered by: how many there are leads over the line of
 * their days, the ones whose day is gone stand beside it on coral and the others on amber, each by its own name with who answers it.
 * One without a day stands under them, because a case nobody gave a day is not a case without one.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DayLine from '../../../DayLine.vue';
import FigureText from '../../../ui/FigureText.vue';
import Gripping from '../../../layout/Gripping.vue';
import ResourceState from '../../../ResourceState.vue';
import Tile from '../../../layout/Tile.vue';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { daysUntil, isBuilt, said } from '../../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';
import { isolateFigures } from '../../../figureText.js';

const props = defineProps({ module: { type: Object, required: true }, entity: { type: Number, required: true } });

const { t, tn, locale } = useI18n();
const router = useRouter();

const cases = useEntityResource((entity, signal) => api.cases(entity, signal));
const facts = computed(() => props.module.on_file.cases);
const open = computed(() => ({ state: 'ok', value: String(facts.value.open) }));
const all = computed(() => (isBuilt(router, '/legal/cases') ? { path: '/legal/cases', query: { entity: props.entity } } : null));

function far(days) {
    if (days === 0) return t('legal.compliance.due.today');

    return isolateFigures(tn(days < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', Math.abs(days), { n: formatNumber(Math.abs(days), { locale: locale.value }) }));
}
const rows = computed(() => (cases.data.value?.data ?? []).map((row) => ({
    key: String(row.id), name: row.masked ? t('legal.compliance.case.withheld') : said(row, locale.value, 'title'), days: row.action_deadline ? daysUntil(row.action_deadline) : null,
    facts: [
        row.action_deadline && `${t('legal.compliance.case.answerBy')}: ${formatDate(row.action_deadline, locale.value)}`,
        row.hearing_on && `${t('legal.compliance.case.hearing')}: ${formatDate(row.hearing_on, locale.value)}`,
        said(row, locale.value, 'jurisdiction'), row.responsible ?? t('legal.compliance.nobody'),
    ].filter(Boolean),
})).sort((a, b) => (a.days ?? Infinity) - (b.days ?? Infinity)));
const beads = computed(() => rows.value.filter((row) => row.days !== null));
const blocks = computed(() => [
    { key: 'late', hue: 'coral', title: t('legal.compliance.due.passed'), rows: beads.value.filter((row) => row.days < 0) },
    { key: 'next', hue: 'amber', title: t('legal.compliance.due.next'), rows: beads.value.filter((row) => row.days >= 0) },
    { key: 'none', hue: null, title: t('legal.compliance.date.none'), rows: rows.value.filter((row) => row.days === null) },
].filter((block) => block.rows.length > 0));
</script>

<template>
  <ResourceState :resource="cases" :rows="3">
    <Gripping form="step" :wide="7" :rows="blocks.slice(0, 2).map((block) => 96 + Math.min(block.rows.length, 5) * 56).concat([150, 150]).slice(0, 2)">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.compliance.case.open')" :wide="12" :grips="grips">
          <p class="figure"><FigureText :metric="open" kind="count" /></p>
          <p v-if="rows.length === 0" class="line">{{ t('legal.compliance.case.none') }}</p>
          <p v-else class="line">{{ isolateFigures(t('legal.compliance.case.nextHearing', { date: facts.next_hearing_on ? formatDate(facts.next_hearing_on, locale) : t('legal.compliance.notRecorded') })) }}</p>
          <p v-if="all" class="line"><router-link :to="all">{{ t('legal.compliance.case.all') }}</router-link></p>
          <DayLine v-if="beads.length > 1" class="days" :items="beads" :label="t('legal.compliance.case.list')" :today="t('legal.compliance.due.today')" :write="far" :height="220" />
        </Tile>
      </template>
      <template v-if="blocks.length > 0" #beside="{ grips }">
        <Tile :hue="blocks[0].hue" :title="blocks[0].title" :grips="grips"><ul class="cases"><li v-for="row in blocks[0].rows" :key="row.key"><bdi class="cases__name">{{ row.name }}</bdi><span v-if="row.days !== null" class="cases__far">{{ far(row.days) }}</span><span class="cases__facts"><bdi v-for="fact in row.facts" :key="fact">{{ fact }}</bdi></span></li></ul></Tile>
      </template>
      <template v-if="blocks.length > 1" #default>
        <Tile v-for="block in blocks.slice(1)" :key="block.key" :hue="block.hue" :title="block.title"><ul class="cases"><li v-for="row in block.rows" :key="row.key"><bdi class="cases__name">{{ row.name }}</bdi><span v-if="row.days !== null" class="cases__far">{{ far(row.days) }}</span><span class="cases__facts"><bdi v-for="fact in row.facts" :key="fact">{{ fact }}</bdi></span></li></ul></Tile>
      </template>
    </Gripping>
    <slot />
  </ResourceState>
  <slot v-if="cases.blocked.value" />
</template>

<style scoped>
.figure { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.line { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.line a { color: var(--text); text-decoration-line: underline; }
.days { margin-block-start: auto; padding-block-start: var(--space-4); }
.cases { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.cases li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: 0 var(--space-3); }
.cases__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.cases__far { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); white-space: nowrap; }
.cases__facts { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
</style>
