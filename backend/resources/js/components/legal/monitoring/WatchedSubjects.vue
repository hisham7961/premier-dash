<script setup>
/* Every subject that is watched for one entity, in the order of how often its turn comes. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LeadFigure from '../../LeadFigure.vue';
import LookResult from './LookResult.vue';
import PageSection from '../../PageSection.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { counted, said } from '../../../lib/legalDuty.js';
import { PASSES, summed } from '../../../lib/legalMonitoring.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** `{ paid_research, may_change }`. */
    meta: { type: Object, required: true },
    /** (subject) => the address of what became of each look at it. */
    addressOf: { type: Function, required: true },
});

const { t, tn, locale } = useI18n();

const sums = computed(() => summed(props.rows));
const lines = computed(() => [
    t('legal.monitoring.ofAll', { n: formatNumber(props.rows.length, { locale: locale.value }) }),
    ...['unfinished', 'blind', 'never'].filter((key) => sums.value[key] > 0).map((key) => tn(`legal.monitoring.${key}`, sums.value[key])),
    t(props.meta.paid_research ? 'legal.monitoring.researchOn' : 'legal.monitoring.researchOff'),
].map(isolateFigures));

const columns = computed(() => [
    { key: 'subject', label: t('legal.monitoring.subject'), primary: true },
    { key: 'last', label: t('legal.monitoring.result'), prose: true },
    { key: 'looked', label: t('legal.monitoring.last'), nowrap: true },
    { key: 'next_on', label: t('legal.monitoring.next'), nowrap: true },
]);
const table = computed(() => props.rows.map((row) => ({ ...row, id: row.subject.code })));
</script>

<template>
  <LeadFigure :label="t('legal.monitoring.found')" :metric="counted(sums.found)" kind="count">
    <ul class="lines figures"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
  </LeadFigure>

  <PageSection :title="t('legal.monitoring.subjects')" framed>
    <template v-if="meta.may_change" #actions>
      <router-link :to="{ name: 'legal.settings', hash: '#often' }" class="often">{{ t('legal.monitoring.howOften') }}</router-link>
    </template>
    <DataTable :columns="columns" :rows="table" :row-to="(row) => addressOf(row.id)">
      <template #cell-subject="{ row }">
        <router-link :to="addressOf(row.id)" class="name" @click.stop>{{ said(row.subject, locale) }}</router-link>
        <span class="under">{{ said(row.cadence, locale) }}</span>
      </template>
      <template #cell-last="{ value }"><LookResult :look="value" /></template>
      <template #cell-looked="{ row }">
        <bdi v-if="row.last">{{ formatDate(row.last.started_at, locale) }}</bdi>
        <span v-else />
      </template>
      <template #cell-next_on="{ value }">
        <bdi v-if="value">{{ formatDate(value, locale) }}</bdi>
        <span v-else />
      </template>
    </DataTable>
  </PageSection>

  <p class="also">
    {{ t('legal.monitoring.also') }}
    <template v-for="(pass, at) in PASSES" :key="pass">
      <template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><router-link :to="addressOf(pass)">{{ t(`legal.monitoring.passes.${pass}`) }}</router-link>
    </template>
  </p>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.often { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.also { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.also a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
