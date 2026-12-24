<script setup>
/*
 * The Data Quality Center — V3 §30.
 *
 * The most important thing on this screen is the number that is NOT on it. §30 asks for every
 * condition and its state; it does not ask for a quality percentage, and the engine refuses to
 * publish one because weighing an unclassified tax against a month of missing invoices has no
 * defensible answer. An owner would act on a single number, so the headline here is a count of
 * conditions that need them, and the refusal is printed in words beside it rather than left as
 * an absence a reader has to notice.
 *
 * Three states, three different claims, and the page keeps them apart: `confirmed` is a fault
 * found, `warning` is usually a module nobody installed, and `unknown` is a check that could not
 * run at all. An unknown is never shown as healthy — that is the whole point of having four
 * groups rather than a pass/fail — so the tab for it is offered even when it is empty, because
 * "nothing could not be checked" is itself worth reading.
 *
 * Opening and refreshing this page contacts Odoo not at all: every check reads the mirror and
 * what the synchronisation and the reconciliation already wrote down. That is why the refresh
 * button carries no warning and no confirmation.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import { quality } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useMetricDictionary } from '../../composables/useMetricDictionary.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateTime, formatFacts, formatNumber } from '../../lib/format.js';

const { t, tn, locale } = useI18n();

/*
 * §29's dictionary, for the "affects" row. A check reports the registry keys of the figures it
 * moves; a reader should see the names those figures carry everywhere else in the product, not
 * the keys the engine uses between its own parts.
 */
const metrics = useMetricDictionary(locale);

const report = useResource((signal) => quality.report({}, signal), { immediate: true });

const data = computed(() => report.data.value?.data ?? null);
const meta = computed(() => report.data.value?.meta ?? null);
const method = computed(() => data.value?.methodology ?? null);
const scope = computed(() => data.value?.scope ?? null);

/* Worst first. `healthy` last: it is the longest list and the least interesting. */
const GROUPS = ['confirmed', 'warnings', 'unknowns', 'healthy'];
const group = ref('confirmed');

const workedOut = computed(() => data.value?.worked_out ?? null);
const starting = ref(false);
const notStarted = ref(false);

// Looked at again while a turn is under way, without taking the findings off the page. It ends by itself:
// a turn that takes longer than this is seen on the next visit.
const EVERY = 5000;
const AT_MOST = 60;
let waiting = null;
let looks = 0;

function follow() {
    clearTimeout(waiting);
    if (!workedOut.value?.being_worked_out || looks >= AT_MOST) return;
    waiting = setTimeout(async () => {
        looks += 1;
        try {
            report.data.value = await quality.report({});
        } catch {
            // The page keeps what it has, and asks once more.
            follow();
        }
    }, EVERY);
}

watch(workedOut, follow);

async function again() {
    starting.value = true;
    notStarted.value = false;
    try {
        await quality.again();
        looks = 0;
        report.data.value = await quality.report({});
    } catch {
        notStarted.value = true;
    } finally {
        starting.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(waiting));

const counts = computed(() => data.value?.counts ?? {});
const severities = computed(() => data.value?.severities ?? {});

const groupOptions = computed(() =>
    GROUPS.map((key) => ({
        value: key,
        label: `${t(`quality.group.${key}`)} (${formatNumber(counts.value[groupKey(key)] ?? (data.value?.[key] ?? []).length, { locale })})`,
    })),
);

/* `counts` is keyed by state, the lists by group name. One is singular, the other plural. */
function groupKey(key) {
    return { confirmed: 'confirmed', warnings: 'warnings', unknowns: 'unknowns', healthy: 'healthy' }[key];
}

const findings = computed(() => data.value?.[group.value] ?? []);

/* Severity carries a word as well as a colour, here and in the chip on every card. */
const SEVERITY_TONE = { critical: 'danger', high: 'danger', medium: 'warning', low: 'info', none: 'neutral' };
const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low'];

const severityChips = computed(() =>
    SEVERITY_ORDER
        .filter((key) => Number(severities.value[key] ?? 0) > 0)
        .map((key) => ({ key, count: Number(severities.value[key]), tone: SEVERITY_TONE[key] })),
);

const STATE_TONE = { confirmed: 'danger', warning: 'warning', unknown: 'neutral', healthy: 'positive' };

const text = (pair) => (pair ? (locale.value === 'ar' ? (pair.ar ?? pair.en) : pair.en) : null);

/* Where a finding is. A check with no company is about the connection or the database itself. */
function where(row) {
    return formatFacts([row.company, row.connection, row.dataset && t(`quality.dataset.${row.dataset}`, {}, row.dataset)], locale.value);
}

/* An ISO date or moment, which is read as one rather than as a string of digits. */
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;
const ISO_MOMENT = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/;

/*
 * Evidence is whatever the check wrote down: a table name, a count, a date, a flag, and
 * sometimes a list of example records. A list went through String() and came out as
 * "[object Object],[object Object]" — ten times, across two lines, in the middle of a
 * financial screen. A list is now its length, which is the only part of it a reader can use
 * here; the records themselves belong in the drilldown, not in a caption.
 */
function evidence(row) {
    return Object.entries(row.evidence ?? {}).map(([key, value]) => {
        let said;

        if (value === null || value === undefined) said = '—';
        else if (typeof value === 'boolean') said = t(`app.${value ? 'yes' : 'no'}`);
        else if (Array.isArray(value)) said = tn('quality.examples', value.length, { n: value.length });
        else if (typeof value === 'object') said = tn('quality.examples', 1, { n: 1 });
        else if (ISO_DATE.test(String(value))) said = formatDate(String(value), locale.value);
        else if (ISO_MOMENT.test(String(value))) said = formatDateTime(String(value), locale.value);
        else said = t(`quality.evidenceValue.${value}`, {}, String(value));

        return { key, value: said, known: !Array.isArray(value) && typeof value !== 'object' };
    });
}

/*
 * A key the registry carries gets its name; one it does not keeps its own spelling, set in the
 * monospace face the rest of the product uses for identifiers. Prettifying an unknown key into
 * "order to invoice rate" made it look like a label somebody forgot to translate, when it is
 * the name of a report and was never a metric.
 */
const metricLabel = (key) => (metrics.entry(key) ? metrics.label(key) : key);
const metricIsNamed = (key) => Boolean(metrics.entry(key));
</script>

<template>
    <PageBody>
        <PageHeader :title="t('quality.title')" :subtitle="t('quality.subtitle')">
            <template #actions>
                <UiButton variant="ghost" :loading="report.isLoading.value" @click="report.load()">
                    {{ t('app.refresh') }}
                </UiButton>
            </template>
        </PageHeader>

        <StateBlock v-if="report.state.value !== 'ready'" :state="report.state.value" :rows="5" @retry="report.load()" />

        <template v-else-if="data">
            <!-- The headline is a count of conditions needing attention, and the sentence under
                 it says why it is not a percentage. -->
            <UiCard padded raised class="head">
                <p class="head__label t-label">{{ t('quality.headline') }}</p>
                <p class="head__figure" dir="ltr">{{ formatNumber(counts.confirmed ?? 0, { locale }) }}</p>
                <p class="head__of">
                    {{ t('quality.ofConditions', { run: method?.checks_run ?? 0, total: method?.conditions_total ?? 0 }) }}
                </p>

                <ul v-if="severityChips.length" class="head__severities">
                    <li v-for="chip in severityChips" :key="chip.key">
                        <StatusChip :tone="chip.tone" :label="`${t(`quality.severity.${chip.key}`)}: ${formatNumber(chip.count, { locale })}`" />
                    </li>
                </ul>

                <p v-if="method?.unknown_coverage" class="head__unknown">{{ text(method.unknown_coverage) }}</p>
            </UiCard>

            <!-- Scope, in words. A reader comparing two companies' figures needs to know which
                 companies these conditions were evaluated against. -->
            <p v-if="scope" class="ledger">
                <span v-if="scope.companies?.length">
                    {{ t('quality.scopeCompanies') }}: {{ scope.companies.map((c) => c.name).join('، ') }}
                </span>
                <span v-if="scope.connections?.length">
                    {{ t('quality.scopeConnections') }}: {{ scope.connections.map((c) => c.name).join('، ') }}
                </span>
            </p>

            <!-- As of when, for the checks that go through every record: they ran after the last reading
                 that changed something and not when this page was opened. -->
            <div v-if="workedOut" class="worked">
                <p class="worked__at">
                    {{ t('quality.workedOutAt', { at: formatDateTime(workedOut.at, { locale }) }) }}
                    <span role="status">{{ workedOut.being_worked_out ? t('quality.beingWorkedOut') : workedOut.changed_since ? t('quality.changedSince') : '' }}</span>
                </p>
                <UiButton variant="ghost" :loading="starting" :disabled="workedOut.being_worked_out" @click="again">
                    {{ t('quality.again') }}
                </UiButton>
                <p v-if="notStarted" class="worked__failed" role="alert">{{ t('quality.againFailed') }}</p>
            </div>

            <SegmentedTabs v-model="group" :options="groupOptions" :aria-label="t('quality.groupLabel')" />

            <StateBlock
                v-if="!findings.length"
                state="empty"
                :title="t(`quality.empty.${group}`)"
                :body="t(`quality.emptyBody.${group}`)"
            />

            <ol v-else class="cards">
                <li v-for="(row, index) in findings" :key="`${row.check}-${row.company_id ?? 'all'}-${index}`">
                    <UiCard padded>
                        <div class="card__top">
                            <StatusChip
                                :tone="row.severity && row.severity !== 'none' ? SEVERITY_TONE[row.severity] : STATE_TONE[row.state]"
                                :label="row.severity && row.severity !== 'none'
                                    ? t(`quality.severity.${row.severity}`)
                                    : t(`quality.state.${row.state}`)"
                            />
                            <h3 class="card__title">{{ text(row.title) }}</h3>
                        </div>

                        <p class="card__detail">{{ text(row.detail) }}</p>

                        <p v-if="where(row)" class="card__where">{{ where(row) }}</p>

                        <dl v-if="evidence(row).length" class="card__evidence">
                            <div v-for="pair in evidence(row)" :key="pair.key" class="card__pair">
                                <dt>{{ t(`quality.evidence.${pair.key}`, {}, pair.key.replace(/_/g, ' ')) }}</dt>
                                <dd dir="ltr" data-code>{{ pair.value }}</dd>
                            </div>
                        </dl>

                        <p v-if="row.affected_metrics?.length" class="card__metrics">
                            <span class="card__metrics-label">{{ t('quality.affects') }}</span>
                            <span
                                v-for="key in row.affected_metrics"
                                :key="key"
                                class="card__metric"
                                :class="{ 'card__metric--raw': !metricIsNamed(key) }"
                                dir="auto"
                            >
                                {{ metricLabel(key) }}
                            </span>
                        </p>

                        <details v-if="row.remediation" class="more">
                            <summary>{{ t('quality.remediation') }}</summary>
                            <p>{{ text(row.remediation) }}</p>
                        </details>

                        <p v-if="row.link" class="card__open">
                            <OpenableLink :to="row.link">{{ t('quality.open') }}</OpenableLink>
                        </p>

                        <p v-if="row.last_verified_at" class="card__verified">
                            {{ t('quality.lastVerified', { at: formatDateTime(row.last_verified_at, locale) }) }}
                        </p>
                    </UiCard>
                </li>
            </ol>

            <!-- Why there is no score, printed once, at the bottom, where a reader who went
                 looking for one will arrive. -->
            <UiCard v-if="method?.why_no_score" padded class="footnotes">
                <h2 class="t-label">{{ t('quality.whyNoScore') }}</h2>
                <p>{{ text(method.why_no_score) }}</p>
                <p v-if="meta?.note" class="footnotes__note" dir="auto">
                    {{ locale === 'ar' ? (meta.note_ar ?? meta.note) : meta.note }}
                </p>
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.head { margin-block-end: 1rem; }
.head__label { color: var(--text-muted); }
.head__figure {
    font-size: 2.75rem;
    font-weight: 650;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    margin-block: 0.25rem 0;
}
.head__of { color: var(--text-muted); margin: 0; }
.head__severities {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    list-style: none;
    margin: 0.75rem 0 0;
    padding: 0;
}
.head__unknown {
    margin-block: 0.75rem 0;
    padding-block-start: 0.75rem;
    border-block-start: 1px solid var(--border);
    color: var(--text-muted);
    font-size: 0.875rem;
}

.ledger {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1.25rem;
    margin-block: 0 1rem;
    color: var(--text-muted);
    font-size: 0.875rem;
}

.worked {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.25rem 1rem;
    margin-block: 0 1rem;
    color: var(--text-muted);
    font-size: 0.875rem;
}
.worked__at { margin: 0; max-inline-size: 72ch; }
.worked__failed { flex-basis: 100%; margin: 0; color: var(--danger-text); }

.cards { list-style: none; margin: 1rem 0 0; padding: 0; display: grid; gap: 0.75rem; }

.card__top { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0.5rem; }
.card__title { margin: 0; font-size: 1rem; font-weight: 600; }
.card__detail { margin-block: 0.5rem 0; }
.card__where { margin-block: 0.5rem 0; color: var(--text-subtle); font-size: 0.8125rem; }

.card__evidence {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1.5rem;
    margin-block: 0.75rem 0;
    padding-block-start: 0.75rem;
    border-block-start: 1px solid var(--border);
}
.card__pair { display: flex; gap: 0.5rem; font-size: 0.875rem; }
.card__pair dt { color: var(--text-muted); }
.card__pair dd { margin: 0; font-variant-numeric: tabular-nums; font-family: var(--font-mono); }

.card__metrics { display: flex; flex-wrap: wrap; gap: 0.375rem; align-items: baseline; margin-block: 0.75rem 0; }
.card__metrics-label { color: var(--text-muted); font-size: 0.8125rem; }
.card__metric {
    font-size: 0.75rem;
    padding: 0.125rem 0.5rem;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
}
.card__metric--raw {
    font-family: var(--font-mono);
    font-size: 0.6875rem;
    color: var(--text-subtle);
}

.more { margin-block-start: 0.75rem; }
.more summary { cursor: pointer; color: var(--text-muted); font-size: 0.875rem; }
.more p { margin-block: 0.5rem 0; font-size: 0.875rem; }

.card__open { margin-block: 0.75rem 0; font-size: 0.875rem; }
.card__verified { margin-block: 0.75rem 0; color: var(--text-subtle); font-size: 0.75rem; }

.footnotes { margin-block-start: 1rem; }
.footnotes p { margin-block: 0.5rem 0 0; color: var(--text-muted); font-size: 0.875rem; }
.footnotes__note { padding-block-start: 0.5rem; border-block-start: 1px solid var(--border); }
</style>
