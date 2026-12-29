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
import Gripping from '../../layout/Gripping.vue';
import LookBack from './LookBack.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RefusalNote from '../RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import RunProgress from './RunProgress.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { audit as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useBooksOf, useHistoryRun } from '../../../composables/useBooks.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { holdsNothing, madeCount, outcomesOf, stretchLabel } from '../../../lib/legalAudit.js';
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

const KINDS = ['found', 'clean', 'nothingOfTheKind', 'notMade', 'notReached'];
const columns = computed(() => KINDS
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
  <AuditBar v-if="answer.data.companies.length > 1 || answer.data.companies_not_open > 0" :companies="answer.data.companies" :company-id="company.id" :not-open="answer.data.companies_not_open" @choose="emit('choose', $event)" />

  <ResourceState :resource="history" :rows="5">
    <RefusalNote :reasons="act.refusals.value" />
    <RunProgress v-if="running" :run="running" :may-stop="may.run" :stopping="act.busy.value" @stop="stop" />

    <Tile v-if="run === null" rank="lead" :title="t('legal.audit.years.lead')">
      <p class="lead lead--words big">{{ t('legal.audit.years.never') }}</p>
      <p class="said">{{ t('legal.audit.years.neverBody') }}</p>
      <div v-if="may.run && !running" class="push"><UiButton variant="signal" @click="asking = true">{{ t('legal.audit.years.lookBack') }}</UiButton></div>
    </Tile>
    <Gripping v-else form="step" :wide="8" :reach="120" :rows="[220, 200]">
      <template #lead="{ grips }">
        <Tile rank="lead" :grips="grips" :title="t('legal.audit.years.lead')">
          <p class="lead big">{{ number(years.filter((year) => year.looked).length) }}</p>
          <p v-if="unheld" class="said">{{ isolateFigures(t('legal.audit.years.unheld', { days: unheld })) }}</p>
          <!-- A year is a line of its checks, one cell each, and the same colours from year to year. -->
          <div v-if="years.length > 0" class="push">
            <h3 class="years__title">{{ t('legal.audit.years.table') }}</h3>
            <DataTable :columns="columns" :rows="years" row-key="year" :row-to="yearPage">
              <template #cell-label="{ row }">
                <router-link :to="yearPage(row)" class="year" @click.stop>{{ isolateFigures(row.label) }}</router-link>
                <span class="cells" aria-hidden="true"><template v-for="key in KINDS" :key="key"><i v-for="n in row[key]" :key="n" :class="`is-${key}`" /></template></span>
              </template>
              <template v-for="key in KINDS" :key="key" #[`cell-${key}`]="{ value }">
                {{ number(value) }}
              </template>
            </DataTable>
            <NoteLine :notes="[isolateFigures(t('legal.audit.years.tableNote', { total: number(stretches[0].checks.length) }))]" />
          </div>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile hue="sky" :grips="grips" :title="t('legal.audit.check.last')">
          <p class="span"><bdi>{{ isolateFigures(formatDateRange(run.from, run.to, locale)) }}</bdi></p>
          <ul class="lines"><li v-for="line in scope" :key="line">{{ line }}</li></ul>
        </Tile>
      </template>
      <Tile v-if="may.run && !running" :title="t('legal.audit.years.lookBack')">
        <p class="said said--small">{{ t('legal.audit.years.lookBackBody') }}</p>
        <div class="push"><UiButton variant="secondary" @click="asking = true">{{ t('legal.audit.years.lookBack') }}</UiButton></div>
      </Tile>
    </Gripping>
    <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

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
.lead { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.lead--words { font-size: clamp(28px, 3vw, var(--type-5)); line-height: var(--leading-head); }
.said { max-inline-size: 70ch; margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.push { margin-block-start: auto; padding-block-start: var(--space-4); }
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.said--small { margin: 0; font-size: var(--type-1); }
.span { margin: 0 0 var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.years__title { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.year { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.year:hover { text-decoration: underline; text-underline-offset: 4px; }
.cells { display: flex; gap: 2px; min-inline-size: min(42vw, 300px); margin-block-start: var(--space-2); }
.cells i { flex: 1; max-inline-size: 26px; block-size: 34px; border-radius: 4px; }
.is-found { background: var(--amber-hue); }
.is-clean { background: var(--sky-hue); }
.is-nothingOfTheKind { box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-notMade { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 6px); box-shadow: inset 0 0 0 1px var(--rest-lit); }
.is-notReached { background: var(--rest); }
</style>
