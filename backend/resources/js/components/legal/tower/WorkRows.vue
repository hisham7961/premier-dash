<script setup>
/*
 * What is being worked on, a register a row: how many, what a reader should know before opening it,
 * and each one it counted. A register with nothing in it is named in the sentence beneath.
 */
import { computed } from 'vue';
import CountedList from './CountedList.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedRow from '../compliance/FoldedRow.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { hasFigure } from '../../../lib/entitiesCompared.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { caseRows, changeRows, paperRows, workRows } from '../../../lib/towerRegisters.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({ figures: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const words = computed(() => ({ t, tn, locale: locale.value }));

const registers = computed(() => {
    const { tasks_open: tasks, tasks_blocked: stopped, cases_open: cases, licences_to_renew: papers, regulatory_changes: changes } = props.figures;
    const of = (metric) => metric?.meta ?? {};

    return [
        {
            key: 'tasks', label: 'tasksOpen', metric: tasks, rows: workRows(of(tasks).rows, words.value), total: tasks?.value,
            about: [stopped?.value > 0 && `${t('legal.tower.tasksBlocked')}: ${formatNumber(stopped.value, { locale: locale.value })}`, of(tasks).without_anybody > 0 && tn('legal.tower.withNobody', of(tasks).without_anybody)],
        },
        {
            key: 'cases', label: 'casesOpen', metric: cases, rows: caseRows(of(cases).cases, words.value), total: cases?.value,
            about: [of(cases).late > 0 && tn('legal.tower.casesLate', of(cases).late)],
        },
        {
            key: 'papers', label: 'licencesToRenew', metric: papers, rows: paperRows(of(papers).rows, words.value), total: of(papers).on_record,
            about: [of(papers).window_days && t('legal.tower.renewWindow', { days: of(papers).window_days }), of(papers).not_recorded > 0 && tn('legal.tower.withoutEnd', of(papers).not_recorded)],
        },
        {
            key: 'changes', label: 'changesInLaw', metric: changes, rows: changeRows(of(changes).changes, words.value), total: of(changes).waiting,
            about: [of(changes).settled > 0 && tn('legal.tower.changesSettled', of(changes).settled)],
        },
    ].filter(({ metric }) => hasFigure(metric)).map((register) => ({
        ...register,
        // Work can be of a part of the centre this reader has no page of.
        rows: register.rows.map((row) => ({ ...row, to: opens(row.to) })),
        name: t(`legal.tower.${register.label}`),
        about: inOneLine(register.about, locale.value),
    }));
});

/** One with nothing in it can still hold something nobody could tell, and that is not nothing. */
const drawn = computed(() => registers.value.filter(({ metric, rows }) => metric.value > 0 || rows.length > 0));
const none = computed(() => registers.value.filter((one) => !drawn.value.includes(one)).map(({ name }) => name));
</script>

<template>
  <div v-if="drawn.length > 0" class="work">
    <FoldedRow v-for="register in drawn" :key="register.key">
      <template #what>
        {{ register.name }}
        <span v-if="register.about" class="about">{{ isolateFigures(register.about) }}</span>
      </template>
      <template #stands><strong class="figure"><FigureValue :metric="register.metric" kind="count" /></strong></template>
      <CountedList v-if="register.rows.length > 0" :rows="register.rows" :total="register.total ?? register.rows.length">
        <template #within="{ row }">
          <p v-if="row.paper" class="read"><router-link :to="row.paper">{{ t('legal.tower.paper') }}</router-link></p>
          <p v-if="row.source" class="read"><router-link :to="row.source">{{ t('legal.tower.officialText') }}</router-link></p>
        </template>
        <template #aside="{ row }">
          <ul v-if="row.amounts?.length > 0" class="amounts">
            <li v-for="(amount, at) in row.amounts" :key="at"><FigureValue v-if="hasFigure(amount)" :metric="amount" /><template v-else>{{ t('legal.tower.noExposure') }}</template></li>
          </ul>
        </template>
      </CountedList>
    </FoldedRow>
  </div>
  <p v-if="none.length > 0" class="none">{{ t('legal.tower.noneNow', { names: formatList(none, locale) }) }}</p>
</template>

<style scoped>
.work { background: var(--surface); border-radius: var(--radius-lg); }
.about { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.figure { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.read { font-size: var(--type-1); }
.read a { color: var(--brand-ink); text-decoration-line: underline; }
.amounts { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.none { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
