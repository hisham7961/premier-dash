<script setup>
/*
 * How near one legal entity is to each registration limit an approved rule states, wherever it is,
 * deals or sells, and since when it is over one it has passed.
 *
 * A figure over a limit is not a duty to register: residency, activities and exemptions decide
 * that, and the page says so wherever a limit was passed. A projected month is an estimate from
 * another question, asked on its own and drawn quieter than what the books measured.
 *
 * The nearest limit leads, drawn as the way that has been gone to it; the others stand on the same drawing, a row each.
 */
import { computed } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
import ContestedRules from '../../components/legal/ContestedRules.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LimitReach from '../../components/legal/tax/LimitReach.vue';
import LimitsLeftOut from '../../components/legal/tax/LimitsLeftOut.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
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

/** The share it may be at most, for the drawing alone. */
const mostShare = (row) => (!row.atLeast ? null : row.upTo && Number(row.amount) > 0 ? (Number(row.upTo.value) / Number(row.amount)) * 100 : true);
const drawnAs = (row) => (row.share === null ? t('legal.threshold.state.unknown') : t(row.atLeast ? 'legal.threshold.shareAtLeast' : 'legal.threshold.shareUsed', { share: shareOf(row) }));
/** Somebody has to look: it was passed, it is near, or a day to register by is running. */
const wantsSomebody = computed(() => ['crossed', 'near'].includes(nearest.value.state) || daysOf(nearest.value).some(({ key }) => key === 'lastDay'));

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
        <LeadArea form="step" :label="measured(nearest)" :period="windowOf(nearest)" :metric="nearest.figure" :kind="kindOf(nearest)" :statement="nearest.figure ? null : t('metric.unavailable')">
          <div>
            <LimitReach :share="nearest.share" :most="mostShare(nearest)" :label="t('legal.threshold.used')" />
            <p v-if="nearest.share !== null" class="share">{{ isolateFigures(drawnAs(nearest)) }}</p>
          </div>
          <p v-if="nearest.atLeast" class="outlook">{{ apart(nearest).join(' ') }}</p>
          <p v-if="['error', 'offline'].includes(forecast.state.value)" class="outlook">{{ t('legal.threshold.outlookFailed') }}</p>
          <p v-else-if="outlook(nearest)" class="outlook">
            {{ isolateFigures(outlook(nearest)) }}
            <span v-if="nearest.projected.crossing" class="outlook__tag">{{ t('metric.estimate') }}</span>
          </p>
          <template #beside="{ grips }">
            <Tile :rank="wantsSomebody ? 'signal' : null" :hue="wantsSomebody ? null : 'graphite'" :title="titleOf(nearest)" :grips="grips">
              <p class="state">{{ t(`legal.threshold.state.${nearest.state}`) }}</p>
              <p v-if="whose(nearest)" class="line">{{ [whose(nearest), whyHere(nearest)].filter(Boolean).join('. ') }}</p>
              <p v-if="nearest.crossed" class="line">{{ meta.crossing_note }}</p>
              <p v-else-if="nearest.state === 'near'" class="line">{{ isolateFigures(meta.near_note) }}</p>
              <p v-else-if="reasonFor(nearest) && !saidByFigure(nearest)" class="line">{{ reasonFor(nearest) }}</p>
              <p v-if="dutyOf(nearest) || registrations" class="ways">
                <router-link v-if="dutyOf(nearest)" :to="dutyOf(nearest)">{{ t('legal.threshold.openDuty') }}</router-link>
                <router-link v-if="registrations" :to="registrations">{{ t('legal.threshold.openRegistrations') }}</router-link>
              </p>
            </Tile>
          </template>
          <template #others>
            <Tile :title="t('legal.threshold.limit')" hue="sky">
              <p class="limit"><MoneyText :metric="nearest.limit" /></p>
              <dl class="facts">
                <div v-if="nearest.room"><dt>{{ roomOf(nearest) }}</dt><dd><MoneyText :metric="nearest.room" /></dd></div>
                <div v-for="day in daysOf(nearest)" :key="day.key" :class="{ 'facts--long': day.why || day.because }">
                  <dt>{{ day.label }}</dt>
                  <dd>
                    <MoneyText v-if="day.metric" :metric="day.metric" />
                    <template v-else>{{ isolateFigures(day.said) }}</template>
                    <span v-if="day.because" class="because">{{ isolateFigures(day.because) }}</span>
                  </dd>
                </div>
                <div><dt>{{ t('legal.tax.packVersion') }}</dt><dd><bdi>{{ nearest.pack_version }}</bdi></dd></div>
              </dl>
            </Tile>
          </template>
        </LeadArea>
        <ListNotes v-if="converted(nearest).length > 0" :notes="[isolateFigures(converted(nearest).join(' '))]" />

        <ClosedPart part="forecast" />
        <Sheet v-if="others.length > 0" :title="t('legal.threshold.others')">
          <ul class="others">
            <li v-for="row in others" :key="row.rule_version_id">
              <div class="others__is">
                <h3><bdi>{{ titleOf(row) }}</bdi></h3>
                <p v-if="whose(row)" class="line">{{ [whose(row), whyHere(row)].filter(Boolean).join('. ') }}</p>
                <p v-if="row.upTo" class="line">{{ inThisLanguage(row.because, row.because_ar) }}</p>
                <p v-if="reasonFor(row)" class="line">{{ reasonFor(row) }}</p>
                <p v-if="converted(row).length > 0" class="line">{{ isolateFigures(converted(row).join(' ')) }}</p>
                <p v-if="outlook(row)" class="line">{{ isolateFigures(outlook(row)) }}</p>
              </div>
              <div class="others__reach">
                <p class="ends"><span>{{ measured(row) }}<b><FigureText :metric="row.figure" :kind="kindOf(row)" />{{ row.atLeast ? ' ' : '' }}<small v-if="row.atLeast">{{ row.upTo ? t('legal.threshold.upToMost', { most: mostOf(row) }) : t('legal.threshold.orMore') }}</small></b></span> <span>{{ t('legal.threshold.limit') }}<b><FigureText :metric="row.limit" /></b></span></p>
                <LimitReach small :share="row.share" :most="mostShare(row)" :label="t('legal.threshold.used')" />
                <p class="line">
                  <b>{{ t(`legal.threshold.state.${row.state}`) }}</b><template v-if="row.share !== null">. {{ isolateFigures(drawnAs(row)) }}</template>
                  <span v-for="day in shortly(row)" :key="day.key">. {{ isolateFigures(t('legal.threshold.dated', { what: day.label, day: day.said })) }}</span>
                </p>
                <p v-if="dutyOf(row)" class="ways"><router-link :to="dutyOf(row)">{{ t('legal.threshold.openDuty') }}</router-link></p>
              </div>
            </li>
          </ul>
        </Sheet>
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
.share { margin: var(--space-2) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.outlook { margin: 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.outlook__tag { padding: var(--space-1) var(--space-2); font-size: var(--type-0); font-weight: var(--weight-word); border: 1px dashed var(--hatch); border-radius: var(--corner-pill); }
.state { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.line { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.ways a { color: inherit; }
.limit { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-2) var(--space-5); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dd { margin: 0; font-weight: var(--weight-name); }
.facts--long { grid-column: 1 / -1; }
.facts--long dd, .because { font-weight: var(--weight-text); }
.because { display: block; }
.others { margin: 0; padding: 0 var(--table-inset) var(--space-3); list-style: none; }
.others > li { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-3) var(--space-7); padding-block: var(--space-4); }
.others > li + li { border-block-start: 1px solid var(--line); }
.others h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.others .line { color: var(--text-2); }
.ends { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-5); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.ends b { display: block; font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.ends small { font-size: var(--type-1); font-weight: var(--weight-text); }
</style>
