<script setup>
/*
 * How near one legal entity is to each registration limit an approved rule states, wherever it is,
 * deals or sells, and since when it is over one it has passed.
 *
 * A figure over a limit is not a duty to register: residency, activities and exemptions decide
 * that, and the page says so wherever a limit was passed. A projected month is an estimate from
 * another question, asked on its own and drawn quieter than what the books measured.
 */
import { computed } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
import ContestedRules from '../../components/legal/ContestedRules.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LimitsLeftOut from '../../components/legal/tax/LimitsLeftOut.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import PageSection from '../../components/PageSection.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import { legal as api } from '../../api/endpoints.js';
import { figure, isolateFigures } from '../../components/figureText.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { formatBucket, formatDate, formatDateRange, formatList } from '../../lib/format.js';
import { formatDecimal, formatPercent } from '../../lib/money.js';
import { windowText } from '../../lib/measuredOver.js';
import { broughtIn } from '../../lib/publishedRates.js';
import { limitDays, limitRows, nearestLimit } from '../../lib/thresholds.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const registrations = opens({ name: 'legal.taxRegistrations' });

const position = useEntityResource((entity, signal) => api.thresholds(entity, signal));
const auth = useAuthStore();
const forecastIsClosed = computed(() => auth.closedPartOf('legal.thresholds', 'forecast') !== null);
const forecast = useEntityResource((entity, signal) => (forecastIsClosed.value ? null : api.thresholdForecast(entity, signal)));

const payload = computed(() => position.data.value?.data ?? null);
const meta = computed(() => position.data.value?.meta ?? {});

const rows = computed(() => limitRows(payload.value, forecast.data.value?.data ?? null));
const nearest = computed(() => nearestLimit(rows.value));
const others = computed(() => rows.value.filter((row) => row !== nearest.value));

const TONES = { crossed: 'warning', near: 'info', under: 'neutral', unknown: 'neutral' };

const inThisLanguage = (english, arabic) => (locale.value === 'ar' ? (arabic ?? english) : english);
const titleOf = (row) => inThisLanguage(row.title, row.title_ar) ?? row.rule_key;
/** Which tax the limit is one of, and where. A rule may leave the tax out. */
function whose({ tax, jurisdiction: place }) {
    const names = [tax && inThisLanguage(tax.label, tax.label_ar), place && inThisLanguage(place.name, place.name_ar)].filter(Boolean);

    return names.length === 2 ? t('legal.threshold.ofTax', { tax: names[0], place: names[1] }) : (names[0] ?? null);
}
/** Why a limit of another place than the company's own is listed. */
const whyHere = ({ known_from: from }) => (from && from.code !== 'the_entity_answers_to_it' ? inThisLanguage(from.en, from.ar) : null);
const leftOut = computed(() => (payload.value?.left_out ?? []).map((row) => ({
    rule_version_id: row.rule_version_id, title: titleOf(row), of: whose(row), why: inThisLanguage(row.because.en, row.because.ar),
})));
/** That a limit may be missing, and that a registration may be on record: the page would hide both without the sentence. */
const notSaid = computed(() => [payload.value?.may_miss, payload.value?.registrations_withheld]
    .filter(Boolean).map(({ en, ar }) => inThisLanguage(en, ar)));

/** One stretch of days over the limit. A day in the books' dark is the first or the last one known. */
const stretch = ({ from, to, from_is_exact: starts, to_is_exact: ends }) => (starts && ends
    ? formatDateRange(from, to, locale.value)
    : t('legal.threshold.atLeastFor', { days: formatDateRange(from, to, locale.value) }));
const daysOf = (row) => limitDays(row).map((day) => ({
    ...day,
    label: t(`legal.threshold.${day.key}`),
    said: day.on ? formatDate(day.on, locale.value)
        : day.times ? formatList(day.times.map(stretch), locale.value)
        : day.why ? inThisLanguage(...day.why)
        : day.isUndated ? t('legal.threshold.noFirstDay')
        : null,
    because: day.because ? inThisLanguage(...day.because) : null,
}));
/** What a row of the table has room for: since when it is over the limit, and by when to register. */
const shortly = (row) => daysOf(row).filter(({ on }) => on);
const dutyOf = (row) => (row.duty ? opens(row.duty.link) : null);

const reasonFor = (row) => inThisLanguage(row.reason, row.reason_ar);
/** The server words one refusal for the figure and for the limit; the figure has said it already. */
const saidByFigure = (row) => !row.atLeast && figureNotes([{ label: '', metric: row.figure }], { t, locale: locale.value }).length > 0;
const shareOf = (row) => formatPercent(row.share, { locale: locale.value, decimals: 1 });
/** Whose books are read: Odoo's, or the entries of a company that is not there. */
const books = computed(() => inThisLanguage(payload.value?.books?.said, payload.value?.books?.said_ar));

/** The most it can be, in a line of text. A number of sales is in no currency. */
const mostOf = ({ upTo }) => figure(formatDecimal(upTo.value, { decimals: upTo.decimals, locale: locale.value }), upTo.currency);
const kindOf = (row) => (row.unit === 'count' ? 'count' : 'money');
/** Why the figure is not the whole of it, and how much more there may be. */
const apart = (row) => (row.upTo ? [t('legal.threshold.upTo', { most: mostOf(row) }), inThisLanguage(row.because, row.because_ar)] : [t('legal.threshold.atLeast')]);
const roomOf = (row) => t(`legal.threshold.${row.over ? 'passedBy' : 'headroom'}${row.atLeast ? 'AtLeast' : ''}`);

/** What is measured and over which window, in the server's own name for the figure. */
function measured(row) {
    const name = row.measures_name ? inThisLanguage(row.measures_name.en, row.measures_name.ar) : t('legal.threshold.figure');

    return row.measured_over ? t('legal.threshold.over', { figure: name, window: windowText(row.measured_over, { t, tn }) }) : name;
}

const windowOf = (row) => (row.window_from ? formatDateRange(row.window_from, row.window_to, locale.value) : null);

/** When the limit is projected to be reached, or why nothing is said about that where the limit has not said it. */
function outlook(row) {
    const { crossing, projection, reason, reason_ar: reasonAr } = row.projected ?? {};

    if (!row.projected) return null;
    if (crossing?.crosses) return t('legal.threshold.reachedIn', { month: formatBucket(crossing.bucket, 'month', locale.value, { long: true }) });
    if (crossing?.crosses === false) return tn('legal.threshold.notReached', crossing.months_examined);

    const why = inThisLanguage(reason, reasonAr);

    return (projection?.available === false || crossing === null) && why !== reasonFor(row) ? why : null;
}

/**
 * At which day's exchange rate books in another currency were brought into the limit's own. What is
 * said of the months to come takes in what is said of those behind.
 */
const converted = (row) => broughtIn(row.projected?.converted ?? row.converted, { t, locale: locale.value });

const columns = computed(() => [
    { key: 'title', label: t('legal.threshold.limitName'), primary: true, prose: true },
    { key: 'figure', label: t('legal.threshold.figure'), numeric: true },
    { key: 'limit', label: t('legal.threshold.limit'), numeric: true },
    { key: 'share', label: t('legal.threshold.used'), numeric: true },
    { key: 'state', label: t('legal.threshold.stateLabel') },
]);

const method = computed(() => {
    const projection = nearest.value?.projected?.projection;

    return projection?.available
        ? [inThisLanguage(projection.methodology, projection.methodology_ar), inThisLanguage(projection.caveat, projection.caveat_ar)]
        : [];
});
</script>

<template>
  <LegalPage :title="t('legal.threshold.title')" :subtitle="t('legal.threshold.subtitle')" entity>
    <ResourceState :resource="position" :rows="3">
      <ContestedRules :rules="payload?.rules_ambiguous" />

      <StateBlock
        v-if="nearest === null"
        state="empty"
        :title="t('legal.threshold.none')"
        :body="inThisLanguage(payload?.problem, payload?.problem_ar)"
        :retryable="false"
      />

      <template v-else>
        <LeadFigure :label="measured(nearest)" :metric="nearest.figure" :kind="kindOf(nearest)">
          <template #answer>
            <div v-if="nearest.share !== null" class="used">
              <ProgressBar :percent="nearest.share" :tone="nearest.over ? 'warning' : 'brand'" :label="t('legal.threshold.used')" />
              <p class="used__share">{{ isolateFigures(t(nearest.atLeast ? 'legal.threshold.shareAtLeast' : 'legal.threshold.shareUsed', { share: shareOf(nearest) })) }}</p>
            </div>
            <p v-if="nearest.atLeast" class="outlook">{{ apart(nearest).join(' ') }}</p>
            <p v-if="['error', 'offline'].includes(forecast.state.value)" class="outlook">{{ t('legal.threshold.outlookFailed') }}</p>
            <p v-else-if="outlook(nearest)" class="outlook">
              {{ isolateFigures(outlook(nearest)) }}
              <span v-if="nearest.projected.crossing" class="outlook__tag">{{ t('metric.estimate') }}</span>
            </p>
          </template>

          <div class="limit__head">
            <p class="limit__name"><bdi>{{ titleOf(nearest) }}</bdi></p>
            <StatusChip :tone="TONES[nearest.state]" :label="t(`legal.threshold.state.${nearest.state}`)" />
          </div>
          <p v-if="whose(nearest)" class="limit__of">{{ [whose(nearest), whyHere(nearest)].filter(Boolean).join('. ') }}</p>
          <dl class="limit">
            <dt>{{ t('legal.threshold.limit') }}</dt>
            <dd><MoneyText :metric="nearest.limit" /></dd>
            <template v-if="nearest.room">
              <dt>{{ roomOf(nearest) }}</dt>
              <dd><MoneyText :metric="nearest.room" /></dd>
            </template>
            <template v-if="windowOf(nearest)">
              <dt>{{ t('legal.threshold.windowLabel') }}</dt>
              <dd class="figures">{{ windowOf(nearest) }}</dd>
            </template>
            <template v-for="day in daysOf(nearest)" :key="day.key">
              <dt>{{ day.label }}</dt>
              <dd :class="day.why ? 'limit__words' : 'figures'">
                <MoneyText v-if="day.metric" :metric="day.metric" />
                <template v-else>{{ isolateFigures(day.said) }}</template>
                <span v-if="day.because" class="note">{{ isolateFigures(day.because) }}</span>
              </dd>
            </template>
            <dt>{{ t('legal.tax.packVersion') }}</dt>
            <dd><bdi>{{ nearest.pack_version }}</bdi></dd>
          </dl>
          <p v-if="converted(nearest).length > 0" class="limit__line">{{ isolateFigures(converted(nearest).join(' ')) }}</p>
          <p v-if="nearest.crossed" class="limit__line">{{ meta.crossing_note }}</p>
          <p v-else-if="nearest.state === 'near'" class="limit__line">{{ isolateFigures(meta.near_note) }}</p>
          <p v-else-if="reasonFor(nearest) && !saidByFigure(nearest)" class="limit__line">{{ reasonFor(nearest) }}</p>
          <p v-if="dutyOf(nearest) || registrations" class="limit__line limit__ways">
            <router-link v-if="dutyOf(nearest)" class="limit__link" :to="dutyOf(nearest)">{{ t('legal.threshold.openDuty') }}</router-link>
            <router-link v-if="registrations" class="limit__link" :to="registrations">{{ t('legal.threshold.openRegistrations') }}</router-link>
          </p>
        </LeadFigure>

        <ClosedPart part="forecast" />
        <PageSection v-if="others.length > 0" :title="t('legal.threshold.others')" framed>
          <DataTable :columns="columns" :rows="others" row-key="rule_version_id">
            <template #cell-title="{ row }">
              <bdi>{{ titleOf(row) }}</bdi>
              <p v-if="whose(row)" class="note">{{ [whose(row), whyHere(row)].filter(Boolean).join('. ') }}</p>
              <p class="note">{{ measured(row) }}</p>
              <p v-if="row.upTo" class="note">{{ inThisLanguage(row.because, row.because_ar) }}</p>
              <p v-if="reasonFor(row)" class="note">{{ reasonFor(row) }}</p>
              <p v-if="converted(row).length > 0" class="note">{{ isolateFigures(converted(row).join(' ')) }}</p>
              <p v-if="outlook(row)" class="note">{{ isolateFigures(outlook(row)) }}</p>
            </template>
            <template #cell-figure="{ row, value }">
              <FigureValue :metric="value" :kind="kindOf(row)" />
              <p v-if="row.atLeast" class="note">{{ row.upTo ? t('legal.threshold.upToMost', { most: mostOf(row) }) : t('legal.threshold.orMore') }}</p>
            </template>
            <template #cell-limit="{ value }"><FigureValue :metric="value" /></template>
            <template #cell-share="{ row }">{{ row.share === null ? '—' : shareOf(row) }}</template>
            <template #cell-state="{ row }">
              <StatusChip :tone="TONES[row.state]" :label="t(`legal.threshold.state.${row.state}`)" />
              <p v-for="day in shortly(row)" :key="day.key" class="note">{{ isolateFigures(t('legal.threshold.dated', { what: day.label, day: day.said })) }}</p>
              <p v-if="dutyOf(row)" class="note"><router-link class="limit__link" :to="dutyOf(row)">{{ t('legal.threshold.openDuty') }}</router-link></p>
            </template>
          </DataTable>
        </PageSection>
      </template>

      <ListNotes :notes="notSaid" />

      <LimitsLeftOut :rows="leftOut" />

      <ExplainNotes
        :notes="[
          books,
          payload && payload.books?.read_from !== 'own_entries' && tn('legal.frame.companiesCounted', payload.companies_counted),
          payload?.companies_excluded_unverified > 0 && tn('legal.frame.companiesExcluded', payload.companies_excluded_unverified),
          meta.crossing_note,
          ...method,
          forecast.data.value?.meta?.estimate_note,
        ]"
      />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.used { margin-block-start: var(--space-3); }
.used__share {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    color: var(--text-muted);
}
.outlook {
    margin: var(--space-3) 0 0;
    max-width: 34rem;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.outlook__tag {
    padding: var(--space-1) var(--space-2);
    font-size: var(--type-0);
    font-weight: 500;
    border: 1px solid var(--border);
    border-radius: var(--corner-pill);
}
.limit__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-1) var(--space-3);
}
.limit__name {
    margin: 0;
    font-size: var(--type-2);
    font-weight: 500;
    color: var(--text);
}
.limit {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: var(--space-1) var(--space-4);
    margin: var(--space-2) 0 0;
}
.limit dd {
    margin: 0;
    font-weight: 500;
    color: var(--text);
}
.limit__of { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.limit .limit__words { font-weight: 400; line-height: var(--leading-body); }
.limit__line { margin: var(--space-2) 0 0; }
.limit__ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.limit__link { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.note {
    display: block;
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    font-weight: 400;
    color: var(--text-muted);
}
</style>
