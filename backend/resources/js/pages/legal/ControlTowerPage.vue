<script setup>
/*
 * The Global Legal Control Tower — V4 §4, and the Legal & Compliance Center's landing view (§3).
 *
 * The rule that governs every pixel here is §4's: **no coverage means unknown, not 100%
 * compliance.** The server holds it in the type — the score arrives as `unavailable` with
 * `no_legal_coverage` where nothing is covered, and as `estimated` where part of the scope is —
 * and this screen's only job is not to undo that. A renderer that reads `value` without
 * branching on `state` prints an empty string where the platform means "not measured", which is
 * a clean bill of health drawn in whitespace. Every figure on this page goes through
 * `lib/metric.js`.
 *
 * ## Why the score is the one large figure
 *
 * The design system's rule is hierarchy by weight: one figure answers the screen's question and
 * is set large and alone. Here that figure will frequently read "Unknown" — and that is the
 * point, not a failure of the layout. An owner opening this on a tenant with no published pack
 * should see, in the largest type on the page, that the platform is not claiming anything. A
 * grid of equal tiles would bury that sentence among twenty-two others.
 *
 * Beside it the denominator is printed in words rather than implied: how many obligations were
 * counted, how many were excluded and why. §4 asks for a figure a reader can act on, and a
 * percentage whose population is a mystery is not one.
 *
 * ## Why the unmeasured figures are grouped rather than scattered
 *
 * Six of the twenty-three cannot be measured yet. Spread through the page as individual tiles
 * reading "Not measured", they would look like six failures of the same screen. Collected under
 * one quiet heading that says so once, they read as what they are: the part of §4 that is not
 * built. The alternative — omitting them — is worse, because a figure absent from a dashboard
 * reads as a figure that is zero.
 */
import { computed, onMounted, watch } from 'vue';
import LegalModuleNav from '../../components/LegalModuleNav.vue';
import MetricTile from '../../components/MetricTile.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiCard from '../../components/UiCard.vue';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

/*
 * Only the company selection is sent. These figures are as-at-now by definition — an obligation
 * is overdue today or it is not — so the period, the currency and the tax basis in the shared
 * filter say nothing about them, and passing them would imply a period this screen does not
 * have. `PageHeader` is drawn without the range pill for the same reason.
 */
const tower = useResource((signal) =>
    api.controlTower({ companies: filters.companies.length > 0 ? filters.companies : undefined }, signal));

onMounted(() => tower.load());

/*
 * The company selector is §3's "persistent shared company/connection selector", and the figures
 * are computed over whatever it leaves in scope. Reloading on a scope change is not a
 * convenience: a compliance score drawn for the previous selection, sitting above the new
 * company's name, is the most confidently wrong thing this screen could show. `useResource`
 * aborts the older request, so the last scope chosen is the one that answers — §3's "cancel or
 * segregate stale requests after scope switches", which is already how the composable behaves.
 */
watch(() => filters.companies, () => tower.load(), { deep: true });

const payload = computed(() => tower.data.value?.data ?? null);
const meta = computed(() => tower.data.value?.meta ?? null);
const figures = computed(() => payload.value?.figures ?? {});
const scope = computed(() => payload.value?.scope ?? null);

const score = computed(() => figures.value.compliance_score ?? null);
const scoreMeta = computed(() => score.value?.meta ?? {});

/** The score as the reader sees it: a percentage, or the word for what it is instead. */
const scoreText = computed(() => {
    if (!isAvailable(score.value)) return t('legal.tower.scoreUnknown');
    return `${formatNumber(score.value.value, { locale: locale.value, decimals: 2 })}%`;
});

/*
 * The sentence under the score. The server sends its own reason in both languages for an
 * unavailable figure and its own basis for an estimate, and either is more specific than
 * anything this file could compose, so both are preferred over a local phrase.
 */
const scoreReason = computed(() => {
    if (!score.value) return null;
    if (score.value.state === 'unavailable') return unavailableText(score.value, t, locale.value);
    if (score.value.state === 'estimated') {
        return locale.value === 'ar' ? (score.value.basis_ar ?? score.value.basis) : score.value.basis;
    }
    return null;
});

/*
 * The denominator and the exclusions, as whole sentences rather than fragments the template
 * puts in order. Arabic and English do not order this sentence the same way, so concatenating
 * "{n}" + "of" + "{n}" + "obligations counted" in template order writes one of them backwards;
 * and a figure inside Arabic prose has to be isolated or the bidirectional algorithm moves its
 * sign to the far end, which is the defect `figureText.js` exists for.
 */
const countOf = (n) => formatNumber(n ?? 0, { locale: locale.value, decimals: 0 });

const denominatorLine = computed(() =>
    isolateFigures(t('legal.tower.scoreDenominator', {
        counted: countOf(scoreMeta.value.numerator),
        total: countOf(scoreMeta.value.denominator),
    })));

const exclusionLines = computed(() => {
    const lines = [];
    if (scoreMeta.value.excluded_applicability_unknown) {
        lines.push(isolateFigures(t('legal.tower.excludedUnknown', {
            n: countOf(scoreMeta.value.excluded_applicability_unknown),
        })));
    }
    if (scoreMeta.value.excluded_not_applicable) {
        lines.push(isolateFigures(t('legal.tower.excludedNotApplicable', {
            n: countOf(scoreMeta.value.excluded_not_applicable),
        })));
    }
    return lines;
});

const uncovered = computed(() => scope.value?.jurisdictions_without_a_pack ?? []);

/* The groups, in the order an owner reads them: what needs them, then what is owed, then work. */
const NEEDS_YOU = [
    ['obligations_in_breach', 'inBreach'],
    ['obligations_overdue', 'overdue'],
    ['approvals_pending', 'approvalsPending'],
    ['source_changes_to_review', 'sourceChanges'],
];

const OWED = [
    ['obligations_on_record', 'onRecord'],
    ['obligations_applicable', 'applicable'],
    ['obligations_compliant', 'compliant'],
    ['obligations_at_risk', 'atRisk'],
    ['obligations_due_soon', 'dueSoon'],
    ['obligations_applicability_unknown', 'applicabilityUnknown'],
    ['obligations_compliance_unknown', 'complianceUnknown'],
    ['obligations_not_applicable', 'notApplicable'],
];

const WORK = [
    ['tasks_open', 'tasksOpen'],
    ['tasks_blocked', 'tasksBlocked'],
];

const SCOPE = [
    ['legal_entities_live', 'entities'],
    ['coverage', 'coverage'],
];

const NOT_MEASURED = [
    ['estimated_tax_liability', 'taxLiability'],
    ['potential_penalty_exposure', 'penaltyExposure'],
    ['legal_cost_forecast', 'costForecast'],
    ['cases_open', 'casesOpen'],
    ['audit_readiness', 'auditReadiness'],
    ['legal_health', 'legalHealth'],
];

function tiles(group) {
    return group.map(([key, label]) => ({ key, label: t(`legal.tower.${label}`), metric: figures.value[key] ?? null }));
}

const needsYou = computed(() => tiles(NEEDS_YOU));
const owed = computed(() => tiles(OWED));
const work = computed(() => tiles(WORK));
const scopeTiles = computed(() => tiles(SCOPE));
const notMeasured = computed(() => tiles(NOT_MEASURED));

/* `coverage` is a percentage; everything else in these groups is a count. */
const PERCENT_FIGURES = ['coverage', 'audit_readiness', 'legal_health'];
const MONEY_FIGURES = ['estimated_tax_liability', 'potential_penalty_exposure', 'legal_cost_forecast'];

function kindOf(key) {
    if (PERCENT_FIGURES.includes(key)) return 'percent';
    if (MONEY_FIGURES.includes(key)) return 'money';
    return 'count';
}

const asOf = computed(() => {
    const raw = payload.value?.as_of ?? null;
    if (!raw) return null;
    return new Date(raw).toLocaleDateString(locale.value === 'ar' ? 'ar' : 'en-GB', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
});
</script>

<template>
  <div>
    <PageHeader :title="t('legal.title')" :subtitle="t('legal.subtitle')" />

    <PageBody>
      <LegalModuleNav />

      <StateBlock
        v-if="tower.state.value !== 'ready'"
        :state="tower.state.value === 'idle' ? 'loading' : tower.state.value"
        :rows="4"
        @retry="tower.load()"
      />

      <template v-else>
        <!--
          The lead figure and its denominator. One region, one question: what does this platform
          actually claim about compliance, and over what.
        -->
        <UiCard>
          <!--
            The grid is on this wrapper, not on `UiCard` itself: the card puts its slot inside
            `card__body`, so a `display: grid` on the card's own section has exactly one child and
            lays nothing out. It looked like a two-column hero in the source and rendered as a
            column of text beside two-thirds of empty page.
          -->
          <div class="tower-lead">
          <div class="tower-lead__figure">
            <p class="tower-lead__label">{{ t('legal.tower.scoreLabel') }}</p>
            <p class="tower-lead__value" :class="{ 'tower-lead__value--unknown': !isAvailable(score) }">
              {{ scoreText }}
            </p>
            <p v-if="scoreReason" class="tower-lead__reason">{{ scoreReason }}</p>
          </div>

          <div class="tower-lead__denominator">
            <!--
              The population, written out. §4 asks for a figure a reader can act on, and the two
              exclusion counts are what let them judge the one above.
            -->
            <p v-if="scoreMeta.denominator !== undefined" class="tower-lead__count figures">{{ denominatorLine }}</p>
            <ul class="tower-lead__exclusions figures">
              <li v-for="line in exclusionLines" :key="line">{{ line }}</li>
            </ul>
            <!-- §4 asks that these two sentences appear on the screen, not only in a document. -->
            <p v-if="meta?.coverage_note" class="tower-lead__note">{{ meta.coverage_note }}</p>
            <p v-if="meta?.score_note" class="tower-lead__note">{{ meta.score_note }}</p>
            <p v-if="asOf" class="tower-lead__asof">{{ t('legal.tower.asOf') }} {{ asOf }}</p>
          </div>
          </div>
        </UiCard>

        <section class="tower-group" :aria-label="t('legal.tower.needsYou')">
          <h2 class="tower-group__heading">{{ t('legal.tower.needsYou') }}</h2>
          <div class="tower-tiles">
            <MetricTile
              v-for="tile in needsYou"
              :key="tile.key"
              :label="tile.label"
              :metric="tile.metric"
              :kind="kindOf(tile.key)"
              inverted
              compact
            />
          </div>
        </section>

        <section class="tower-group" :aria-label="t('legal.tower.whatIsOwed')">
          <h2 class="tower-group__heading">{{ t('legal.tower.whatIsOwed') }}</h2>
          <p class="tower-group__note">{{ t('legal.tower.dueSoonWindow', { days: meta?.due_soon_days ?? 30 }) }}</p>
          <div class="tower-tiles">
            <MetricTile
              v-for="tile in owed"
              :key="tile.key"
              :label="tile.label"
              :metric="tile.metric"
              :kind="kindOf(tile.key)"
              compact
            />
          </div>
        </section>

        <section class="tower-group" :aria-label="t('legal.tower.workInHand')">
          <h2 class="tower-group__heading">{{ t('legal.tower.workInHand') }}</h2>
          <div class="tower-tiles">
            <MetricTile
              v-for="tile in work"
              :key="tile.key"
              :label="tile.label"
              :metric="tile.metric"
              :kind="kindOf(tile.key)"
              compact
            />
          </div>
        </section>

        <section class="tower-group" :aria-label="t('legal.tower.scope')">
          <h2 class="tower-group__heading">{{ t('legal.tower.scope') }}</h2>
          <div class="tower-tiles">
            <MetricTile
              v-for="tile in scopeTiles"
              :key="tile.key"
              :label="tile.label"
              :metric="tile.metric"
              :kind="kindOf(tile.key)"
              compact
            />
          </div>

          <!--
            The countries the score excluded, named. A count of uncovered jurisdictions tells a
            reader that a gap exists; the names tell them which pack to commission, which is the
            only action available from this figure.
          -->
          <UiCard :title="t('legal.tower.uncovered')" class="tower-uncovered">
            <p class="tower-group__note">{{ t('legal.tower.uncoveredBody') }}</p>
            <p v-if="uncovered.length === 0" class="tower-group__note">{{ t('legal.tower.noUncovered') }}</p>
            <ul v-else class="tower-uncovered__list">
              <li v-for="row in uncovered" :key="row.id">
                <span class="tower-uncovered__code">{{ row.code }}</span>
                <span>{{ locale === 'ar' && row.name_ar ? row.name_ar : row.name }}</span>
              </li>
            </ul>
          </UiCard>
        </section>

        <section class="tower-group" :aria-label="t('legal.tower.notMeasured')">
          <h2 class="tower-group__heading">{{ t('legal.tower.notMeasured') }}</h2>
          <!--
            No explanatory line here. Each row below already carries the server's own sentence,
            which opens by saying the figure is left empty rather than shown as a zero — so a
            heading, a body note and six rows said the same thing eight times.
          -->
          <!--
            A list, not tiles. Each of these carries a sentence explaining what it waits for, and
            six sentences in six bordered boxes is a wall of text that dominates the page and
            reads as six failures of the screen. One row each says the same thing once, and keeps
            the reason — which is the honest part — rather than dropping it to look tidier.
          -->
          <dl class="tower-pending">
            <div v-for="tile in notMeasured" :key="tile.key" class="tower-pending__row">
              <dt class="tower-pending__label">{{ tile.label }}</dt>
              <dd class="tower-pending__why">{{ unavailableText(tile.metric, t, locale) }}</dd>
            </div>
          </dl>
        </section>
      </template>
    </PageBody>
  </div>
</template>

<style scoped>
/*
 * Structure from a hairline and a change of surface; shadow only where something floats. The
 * lead region is two columns on a desktop and stacks on a phone, with the figure first in both,
 * because the figure is the answer and the denominator is the footnote.
 */
.tower-pending {
    margin: 0;
    display: grid;
    gap: 0;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    overflow: hidden;
}

.tower-pending__row {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 2px;
    padding: 10px 14px;
    border-block-start: 1px solid var(--border);
}

.tower-pending__row:first-child {
    border-block-start: 0;
}

@media (min-width: 720px) {
    .tower-pending__row {
        grid-template-columns: minmax(0, 14rem) minmax(0, 1fr);
        gap: 16px;
        align-items: baseline;
    }
}

.tower-pending__label {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text);
    margin: 0;
}

.tower-pending__why {
    font-size: 13px;
    line-height: 1.7;
    color: var(--text-muted);
    margin: 0;
}

.tower-lead {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 20px;
    margin-block-end: 28px;
}

@media (min-width: 820px) {
    .tower-lead {
        grid-template-columns: minmax(0, 20rem) minmax(0, 1fr);
        align-items: start;
    }
}

.tower-lead__label {
    color: var(--text-muted);
    font-size: 13.5px;
    font-weight: 600;
    margin: 0 0 4px;
}

.tower-lead__value {
    /*
     * The largest type on the page, and tabular so the digits do not shift width when the scope
     * changes. Isolated because in Arabic a percent sign placed by the bidi algorithm at the
     * wrong end of the string looks like a bug and reads as a different figure.
     */
    font-size: clamp(2.5rem, 6vw, 3.75rem);
    font-weight: 700;
    line-height: 1.1;
    margin: 0;
    color: var(--text);
    font-variant-numeric: tabular-nums;
    direction: ltr;
    unicode-bidi: isolate;
}

/*
 * "Unknown" is a word, not a figure, so it takes the muted ink rather than the full one. It is
 * still set at the full size: §4's whole point is that this is the headline, not an apology
 * tucked under one.
 */
.tower-lead__value--unknown {
    color: var(--text-muted);
    font-size: clamp(1.75rem, 4vw, 2.5rem);
    direction: inherit;
}

.tower-lead__reason {
    color: var(--text-muted);
    font-size: 14px;
    line-height: 1.6;
    margin: 10px 0 0;
}

.tower-lead__denominator {
    border-inline-start: 1px solid var(--border);
    padding-inline-start: 20px;
}

@media (max-width: 819px) {
    .tower-lead__denominator {
        border-inline-start: 0;
        padding-inline-start: 0;
        border-block-start: 1px solid var(--border);
        padding-block-start: 16px;
    }
}

.tower-lead__count {
    color: var(--text);
    font-size: 14.5px;
    margin: 0 0 8px;
}

.tower-lead__exclusions {
    list-style: none;
    margin: 0 0 12px;
    padding: 0;
    color: var(--text-muted);
    font-size: 13.5px;
    line-height: 1.8;
}

.tower-lead__note {
    color: var(--text-subtle);
    font-size: 13px;
    line-height: 1.7;
    margin: 0 0 6px;
}

.tower-lead__asof {
    color: var(--text-subtle);
    font-size: 13px;
    margin: 10px 0 0;
}

.tower-group {
    margin-block-end: 28px;
}

.tower-group__heading {
    font-size: 15px;
    font-weight: 650;
    color: var(--text);
    margin: 0 0 4px;
    padding-block-end: 8px;
    border-block-end: 1px solid var(--border);
}

.tower-group__note {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.7;
    margin: 8px 0 12px;
}

.tower-tiles {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
    gap: 12px;
}

.tower-uncovered {
    margin-block-start: 16px;
}

.tower-uncovered__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
    gap: 6px 16px;
    font-size: 14px;
}

.tower-uncovered__list li {
    display: flex;
    gap: 8px;
    align-items: baseline;
}

/*
 * A jurisdiction code is an identifier, which is what the monospace face is for in this design
 * system — not a label wanting to look technical.
 */
.tower-uncovered__code {
    font-family: var(--font-mono);
    font-size: 12.5px;
    color: var(--text-muted);
    direction: ltr;
    unicode-bidi: isolate;
}
</style>
