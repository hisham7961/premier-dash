<script setup>
/*
 * The same checks over every year back to the beginning, and what became of each.
 *
 * The years nothing is held for are named in one sentence beside the count. A row of noughts for each
 * would read as years with nothing wrong, and leaving them out would let the first year held pass for
 * the first year there was.
 */
import { computed, ref, watch } from 'vue';
import AuditBar from './AuditBar.vue';
import DataTable from '../../DataTable.vue';
import LeadFigure from '../../LeadFigure.vue';
import LookBack from './LookBack.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RunProgress from './RunProgress.vue';
import UiButton from '../../UiButton.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useBooksOf, useHistoryRun } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { counted, holdsNothing, madeCount, outcomesOf, stretchLabel } from '../../../lib/legalAudit.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ answer: { type: Object, required: true } });
const emit = defineEmits(['choose', 'again']);

const { t, locale } = useI18n();
const { entityId, address } = useBooksOf();
const ui = useUiStore();
const act = useAct();

const company = computed(() => props.answer.data.company);
const may = computed(() => props.answer.meta.may);
const history = useHistoryRun(() => company.value.id);

const run = computed(() => history.data.value?.run ?? null);
const running = computed(() => (run.value?.state === 'open' ? run.value : null));
const number = (value) => formatNumber(value, { locale: locale.value });

const stretches = computed(() => run.value?.stretches ?? []);

/** From the first of them to the last: `Mar 1, 2015 – Dec 31, 2023`. */
const unheld = computed(() => {
    const days = stretches.value.filter(holdsNothing);

    return days.length === 0 ? null : formatDateRange(
        days.map(({ from }) => from).sort()[0],
        days.map(({ to }) => to).sort().at(-1),
        locale.value,
    );
});

const years = computed(() => stretches.value.filter((stretch) => !holdsNothing(stretch)).map((stretch) => {
    const outcomes = outcomesOf(stretch.checks);

    return {
        year: stretch.from.slice(0, 4),
        label: stretchLabel(stretch, locale.value),
        looked: madeCount(stretch.checks) > 0,
        ...Object.fromEntries(Object.entries(outcomes).map(([key, checks]) => [key, checks.length])),
    };
}));

const columns = computed(() => ['found', 'clean', 'nothingOfTheKind', 'notMade', 'notReached']
    .filter((key) => key !== 'notReached' || years.value.some((year) => year.notReached > 0))
    .reduce((all, key) => [...all, { key, label: t(`legal.audit.col.${key}`), numeric: true }], [
        { key: 'label', label: t('legal.audit.col.year'), primary: true },
    ]));

const scope = computed(() => (run.value === null ? [] : [
    t(`legal.audit.years.begins.${run.value.starts_at}`),
    run.value.earliest_record === null
        ? t('legal.audit.years.noRecord')
        : t('legal.audit.years.earliest', { date: formatDate(run.value.earliest_record, locale.value) }),
    run.value.state === 'open'
        ? t('legal.audit.years.goingOn')
        : t(run.value.state === 'complete' ? 'legal.audit.years.lookedAt' : 'legal.audit.years.stoppedAt', {
            when: formatDateTime(run.value.finished_at, locale.value),
        }),
].map(isolateFigures)));

const yearPage = (row) => ({ name: 'legal.audit.year', params: { year: row.year }, query: { ...address.value, company: company.value.id } });

const asking = ref(false);

function begun() {
    asking.value = false;
    history.load();
    emit('again');
}

async function stop() {
    if (await act.run(() => api.stopRun(entityId.value, running.value.id))) {
        ui.toast(t('legal.audit.stopped'), 'success');
        begun();
    }
}

watch(() => company.value.id, act.forget);
</script>

<template>
  <AuditBar :companies="answer.data.companies" :company-id="company.id" :not-open="answer.data.companies_not_open" @choose="emit('choose', $event)">
    <UiButton v-if="may.run && history.data.value && !running" :variant="run === null ? 'primary' : 'secondary'" @click="asking = true">
      {{ t('legal.audit.years.lookBack') }}
    </UiButton>
  </AuditBar>

  <ResourceState :resource="history" :rows="5">
    <RefusalNote :reasons="act.refusals.value" />
    <RunProgress v-if="running" :run="running" :may-stop="may.run" :stopping="act.busy.value" @stop="stop" />

    <LeadFigure
      :label="t('legal.audit.years.lead')"
      :metric="counted(years.filter((year) => year.looked).length)"
      kind="count"
      :statement="run === null ? t('legal.audit.years.never') : null"
    >
      <template #answer>
        <p v-if="run === null" class="said">{{ t('legal.audit.years.neverBody') }}</p>
        <p v-else-if="unheld" class="said">{{ isolateFigures(t('legal.audit.years.unheld', { days: unheld })) }}</p>
      </template>
      <template v-if="run !== null" #default>
        <p class="days figures">{{ isolateFigures(formatDateRange(run.from, run.to, locale)) }}</p>
        <ul class="lines figures">
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </template>
    </LeadFigure>

    <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

    <PageSection
      v-if="years.length > 0"
      :title="t('legal.audit.years.table')"
      :subtitle="isolateFigures(t('legal.audit.years.tableNote', { total: number(stretches[0].checks.length) }))"
      framed
    >
      <DataTable :columns="columns" :rows="years" row-key="year" :row-to="yearPage">
        <template #cell-label="{ row }">
          <router-link :to="yearPage(row)" class="year" @click.stop>{{ isolateFigures(row.label) }}</router-link>
        </template>
        <template v-for="key in ['found', 'clean', 'nothingOfTheKind', 'notMade', 'notReached']" :key="key" #[`cell-${key}`]="{ value }">
          {{ number(value) }}
        </template>
      </DataTable>
    </PageSection>

    <LookBack
      :open="asking"
      :company-id="company.id"
      :formed-on="history.data.value?.formedOn ?? null"
      @close="asking = false"
      @begun="begun"
    />
  </ResourceState>
</template>

<style scoped>
.said { margin: var(--space-2) 0 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-muted); }
.days { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.year { font-weight: 500; color: var(--text); }
.year:hover { color: var(--brand-ink); }
</style>
