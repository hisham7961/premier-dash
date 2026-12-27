<script setup>
/*
 * The Model Benchmark Centre — V3 §40.
 *
 * Two halves, kept visibly apart because they are different claims. The fixture half asks no
 * model anything: the application answers the corpus's questions and its figures are checked
 * against ones calculated by hand. It runs in CI and costs nothing. The model half asks a named
 * model the same questions against this installation's own data, and that half costs money.
 *
 * §58: *"Never incur paid AI charges without authorization."* So the start button here does not
 * start anything by itself. Selecting a hosted model reveals the authorisation and the budget,
 * the estimate is shown with the assumption it rests on written beside it, and the server
 * refuses the request outright without both — this screen states the rule rather than being the
 * only thing enforcing it.
 *
 * And a score promotes nothing. §40 forbids automatic promotion, so routing a question to a
 * model is a separate, explicit action against a finished run on the corpus in use, and the
 * server refuses it for a stale corpus or a model nothing has ever generated through.
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiCard from '../../components/UiCard.vue';
import UiField from '../../components/UiField.vue';
import { benchmarks } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';

const { t, locale } = useI18n();
const ui = useUiStore();

const overview = useResource((signal) => benchmarks.overview(signal));
const history = useResource((signal) => benchmarks.history({}, signal));

const corpus = computed(() => overview.data.value?.corpus ?? null);
const versions = computed(() => overview.data.value?.versions ?? {});
const measures = computed(() => overview.data.value?.measures ?? []);
const categories = computed(() => overview.data.value?.categories ?? []);
const halves = computed(() => overview.data.value?.halves ?? {});
const failures = computed(() => overview.data.value?.failures ?? []);
const agreement = computed(() => overview.data.value?.agreement ?? null);
const models = computed(() => overview.data.value?.models ?? []);
const running = computed(() => Number(overview.data.value?.running ?? 0));
const runs = computed(() => history.data.value?.runs ?? []);

const tab = ref('corpus');
const tabOptions = computed(() => [
    { value: 'corpus', label: t('benchmarks.tab.corpus') },
    { value: 'models', label: t('benchmarks.tab.models') },
    { value: 'runs', label: `${t('benchmarks.tab.runs')} (${formatNumber(runs.value.length, { locale })})` },
]);

const text = (pair) => (pair ? (locale.value === 'ar' ? (pair.ar ?? pair.en) : pair.en) : null);
const named = (row, key = 'label') =>
    (locale.value === 'ar' ? row[`${key}_ar`] : row[key]) || row[key] || row.key || row.id;

/* ---------------------------------------------------------------- planning a run */

const chosen = ref([]);
const authorise = ref(false);
const budget = ref('');
const planning = ref(false);

const toggleModel = (id) => {
    chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((candidate) => candidate !== id)
        : [...chosen.value, id].slice(0, 4);
};

/* Any hosted model in the selection makes this a run that can spend money. */
const hostedChosen = computed(() =>
    models.value.filter((model) => chosen.value.includes(model.id) && model.needs_authorisation),
);
const spends = computed(() => hostedChosen.value.length > 0);

/* The sum of the server's own estimates, and whether every one of them was priced. */
const estimate = computed(() => {
    const picked = models.value.filter((model) => chosen.value.includes(model.id));
    const micros = picked.reduce((total, model) => total + Number(model.estimated_cost?.micros ?? 0), 0);
    const known = picked.every((model) => model.estimated_cost?.known !== false);

    return { micros, known, assumes: picked[0]?.estimated_cost?.assumes ?? null };
});

const money = (micros) => (Number(micros ?? 0) / 1_000_000).toFixed(2);

const canStart = computed(
    () => chosen.value.length > 0 && (!spends.value || (authorise.value && Number(budget.value) > 0)),
);

async function plan() {
    planning.value = true;
    try {
        await benchmarks.plan({
            models: chosen.value,
            authorise: authorise.value,
            budget_micros: Math.round(Number(budget.value || 0) * 1_000_000),
            locale: locale.value,
        });
        ui.toast(t('benchmarks.queued'), 'success');
        chosen.value = [];
        authorise.value = false;
        budget.value = '';
        await Promise.all([overview.load(), history.load()]);
        tab.value = 'runs';
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    } finally {
        planning.value = false;
    }
}

async function stop(run) {
    try {
        await benchmarks.stop(run.id);
        ui.toast(t('benchmarks.stopped'), 'info');
        await history.load();
    } catch (cause) {
        ui.toast(cause.message, 'danger');
    }
}

/* ---------------------------------------------------------------- reading a run */

const RUN_TONE = { complete: 'positive', running: 'info', queued: 'neutral', failed: 'danger', stopped: 'warning' };
const open = ref(null);

const sampleRows = computed(() =>
    Object.entries(corpus.value?.sample_sizes ?? {}).map(([key, count]) => {
        const category = categories.value.find((row) => row.key === key);

        return {
            id: key,
            category: category ? named(category) : key.replace(/_/g, ' '),
            covers: category ? (locale.value === 'ar' ? category.covers_ar : category.covers) : null,
            count,
        };
    }),
);

/* What each legal question looks for. One nobody asks about is shown with nought, not left out. */
const failureRows = computed(() =>
    failures.value.map((failure) => ({
        id: failure.key,
        looksFor: named(failure),
        count: corpus.value?.cases_by_failure?.[failure.key] ?? 0,
    })),
);

const failureColumns = computed(() => [
    { key: 'looksFor', label: t('benchmarks.failures') },
    { key: 'count', label: t('benchmarks.column.cases'), numeric: true },
]);

const sampleColumns = computed(() => [
    { key: 'category', label: t('benchmarks.column.category') },
    { key: 'count', label: t('benchmarks.column.cases'), numeric: true },
    { key: 'covers', label: t('benchmarks.column.covers') },
]);

/*
 * A measure's figure, whatever shape it arrived in. A share is a percentage with a margin, a
 * latency is a median in milliseconds, tokens are a count and cost is money — four shapes, and
 * printing any of them as the others would be a figure a reader could act on and be wrong.
 */
function share(value) {
    if (value.share === null) return { said: t('benchmarks.notScored'), muted: true };

    return {
        said: `${value.share}%${value.margin ? ` ±${value.margin}` : ''}`,
        sub: t('benchmarks.ofCases', { passed: value.passed, scored: value.scored }),
    };
}

function reading(run, measure) {
    const value = (run.measures ?? {})[measure.key];
    if (!value) return null;

    if (Object.hasOwn(value, 'share')) return share(value);

    if (Object.hasOwn(value, 'median')) {
        if (value.median === null) return { said: t('benchmarks.notScored'), muted: true };

        return {
            said: `${formatNumber(value.median, { locale: locale.value })} ms`,
            sub: t('benchmarks.p95', { ms: formatNumber(value.p95, { locale: locale.value }) }),
        };
    }

    if (Object.hasOwn(value, 'per_case')) {
        if (value.per_case === null) return { said: t('benchmarks.notScored'), muted: true };

        return {
            said: formatNumber(value.per_case, { locale: locale.value }),
            sub: t('benchmarks.tokensTotal', {
                input: formatNumber(value.input, { locale: locale.value }),
                output: formatNumber(value.output, { locale: locale.value }),
            }),
        };
    }

    if (Object.hasOwn(value, 'total_micros')) {
        return {
            said: money(value.total_micros),
            sub: value.known ? t('benchmarks.costKnown') : t('benchmarks.costUnknown'),
            muted: !value.known,
        };
    }

    return null;
}

/* Each failure by itself: one score over all the legal questions hides the one that was got wrong. */
const failuresOf = (run) => {
    const found = run.by_category?.legal?.by_failure ?? {};

    return failures.value
        .filter((failure) => found[failure.key])
        .map((failure) => ({ key: failure.key, name: named(failure), ...share(found[failure.key]) }));
};

onMounted(() => {
    overview.load();
    history.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('benchmarks.title')" :subtitle="t('benchmarks.subtitle')" />

        <StateBlock v-if="overview.state.value !== 'ready'" :state="overview.state.value" :rows="5" @retry="overview.load()" />

        <template v-else>
            <!-- The two halves, said before anything is measured: one costs nothing and proves
                 the arithmetic, the other costs money and measures a model. -->
            <div class="halves">
                <UiCard v-for="half in ['fixture', 'model']" :key="half" padded>
                    <h2 class="halves__name">{{ t(`benchmarks.half.${half}`) }}</h2>
                    <p class="halves__body">{{ text(halves[half]) }}</p>
                </UiCard>
            </div>

            <AlertBanner v-if="agreement" tone="info" :title="t('benchmarks.agreementTitle')" :body="text(agreement)" />

            <SegmentedTabs v-model="tab" :options="tabOptions" :aria-label="t('benchmarks.tabLabel')" class="tabs" />

            <!-- ---------------------------------------------------------------- corpus -->
            <template v-if="tab === 'corpus'">
                <UiCard padded raised class="head">
                    <p class="head__label t-label">{{ t('benchmarks.cases') }}</p>
                    <p class="head__figure" dir="ltr">{{ formatNumber(corpus?.cases ?? 0, { locale }) }}</p>
                    <dl class="head__facts">
                        <div class="head__pair">
                            <dt>{{ t('benchmarks.corpusVersion') }}</dt>
                            <dd dir="ltr">{{ corpus?.version }}</dd>
                        </div>
                        <div class="head__pair">
                            <dt>{{ t('benchmarks.toolSchemas') }}</dt>
                            <dd dir="ltr">{{ versions.tool_schemas }}</dd>
                        </div>
                        <div class="head__pair">
                            <dt>{{ t('benchmarks.prompts') }}</dt>
                            <dd dir="ltr">{{ versions.prompts }}</dd>
                        </div>
                    </dl>
                    <p class="head__note">{{ t('benchmarks.versionNote') }}</p>
                </UiCard>

                <AlertBanner
                    v-if="corpus && !corpus.exported"
                    tone="warning"
                    :title="t('benchmarks.noCorpusTitle')"
                    :body="t('benchmarks.noCorpusBody')"
                />

                <UiCard padded class="table-card">
                    <DataTable :columns="sampleColumns" :rows="sampleRows" row-key="id" :most="8">
                        <template #cell-count="{ row }">
                            <span dir="ltr">{{ formatNumber(row.count, { locale }) }}</span>
                        </template>
                        <template #cell-covers="{ row }">
                            <span class="covers" dir="auto">{{ row.covers }}</span>
                        </template>
                    </DataTable>
                </UiCard>

                <UiCard v-if="failureRows.length" padded class="table-card">
                    <DataTable :columns="failureColumns" :rows="failureRows" row-key="id" :most="8">
                        <template #cell-count="{ row }">
                            <span dir="ltr">{{ formatNumber(row.count, { locale }) }}</span>
                        </template>
                    </DataTable>
                </UiCard>

                <!-- What each measure means and how it is scored, in the engine's own words. -->
                <UiCard padded class="catalogue">
                    <details>
                    <summary class="t-label catalogue__open">{{ t('benchmarks.measures') }}</summary>
                    <dl class="catalogue__rows">
                        <template v-for="measure in measures" :key="measure.key">
                            <dt>
                                {{ named(measure) }}
                                <StatusChip
                                    v-if="measure.half !== 'both'"
                                    tone="neutral"
                                    :label="t(`benchmarks.half.${measure.half}`)"
                                />
                            </dt>
                            <dd dir="auto">{{ locale === 'ar' ? measure.scored_by_ar : measure.scored_by }}</dd>
                        </template>
                    </dl>
                    </details>
                </UiCard>
            </template>

            <!-- ---------------------------------------------------------------- models -->
            <template v-else-if="tab === 'models'">
                <StateBlock
                    v-if="!models.length"
                    state="empty"
                    :title="t('benchmarks.noModelsTitle')"
                    :body="t('benchmarks.noModelsBody')"
                />

                <template v-else>
                    <ol class="models">
                        <li v-for="model in models" :key="model.id">
                            <UiCard padded>
                                <label class="model">
                                    <input
                                        type="checkbox"
                                        :checked="chosen.includes(model.id)"
                                        :disabled="!chosen.includes(model.id) && chosen.length >= 4"
                                        @change="toggleModel(model.id)"
                                    />
                                    <span class="model__text">
                                        <span class="model__name" dir="auto">{{ named(model, 'name') }}</span>
                                        <span class="model__provider">{{ model.provider }}</span>
                                    </span>
                                </label>

                                <div class="model__chips">
                                    <StatusChip
                                        :tone="model.needs_authorisation ? 'warning' : 'positive'"
                                        :label="model.needs_authorisation ? t('benchmarks.hosted') : t('benchmarks.local')"
                                    />
                                    <StatusChip
                                        :tone="model.generation_verified ? 'positive' : 'neutral'"
                                        :label="model.generation_verified ? t('benchmarks.verified') : t('benchmarks.unverified')"
                                    />
                                    <StatusChip
                                        v-if="!model.supports_tools"
                                        tone="danger"
                                        :label="t('benchmarks.noTools')"
                                    />
                                </div>

                                <p class="model__cost">
                                    <template v-if="model.estimated_cost?.known">
                                        {{ t('benchmarks.estimate', { amount: money(model.estimated_cost.micros) }) }}
                                    </template>
                                    <template v-else>{{ t('benchmarks.noPrice') }}</template>
                                </p>
                            </UiCard>
                        </li>
                    </ol>

                    <!-- The gate. Everything about spending money is in one place, and nothing
                         about it is pre-ticked. -->
                    <UiCard padded raised class="gate">
                        <h2 class="gate__title">{{ t('benchmarks.startTitle') }}</h2>

                        <p v-if="!chosen.length" class="gate__body">{{ t('benchmarks.pickFirst') }}</p>

                        <template v-else>
                            <p class="gate__body">
                                {{ t('benchmarks.willAsk', { models: chosen.length, cases: corpus?.cases ?? 0 }) }}
                            </p>

                            <template v-if="spends">
                                <AlertBanner
                                    tone="warning"
                                    :title="t('benchmarks.spendsTitle')"
                                    :body="t('benchmarks.spendsBody', { models: hostedChosen.map((m) => m.name).join('، ') })"
                                />

                                <p class="gate__estimate">
                                    <span v-if="estimate.known" dir="ltr">≈ {{ money(estimate.micros) }}</span>
                                    <span v-else>{{ t('benchmarks.estimateUnknown') }}</span>
                                </p>
                                <p v-if="estimate.assumes" class="gate__assumes">{{ estimate.assumes }}</p>

                                <label class="gate__check">
                                    <input v-model="authorise" type="checkbox" />
                                    <span>{{ t('benchmarks.authorise') }}</span>
                                </label>

                                <UiField :label="t('benchmarks.budget')" for-id="benchmark-budget" :hint="t('benchmarks.budgetHint')">
                                    <input
                                        id="benchmark-budget"
                                        v-model="budget"
                                        class="gate__input"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputmode="decimal"
                                        dir="ltr"
                                    />
                                </UiField>
                            </template>

                            <p v-else class="gate__free">{{ t('benchmarks.freeRun') }}</p>

                            <UiButton variant="primary" :disabled="!canStart" :loading="planning" @click="plan">
                                {{ t('benchmarks.start') }}
                            </UiButton>
                        </template>
                    </UiCard>
                </template>
            </template>

            <!-- ---------------------------------------------------------------- runs -->
            <template v-else>
                <StateBlock v-if="history.state.value !== 'ready'" :state="history.state.value" :rows="4" @retry="history.load()" />

                <StateBlock
                    v-else-if="!runs.length"
                    state="empty"
                    :title="t('benchmarks.noRunsTitle')"
                    :body="t('benchmarks.noRunsBody')"
                />

                <ol v-else class="runs">
                    <li v-for="run in runs" :key="run.id">
                        <UiCard padded>
                            <div class="run__top">
                                <StatusChip :tone="RUN_TONE[run.state] ?? 'neutral'" :label="t(`benchmarks.state.${run.state}`, {}, run.state)" />
                                <h3 class="run__model" dir="auto">{{ run.model?.name ?? run.model?.identifier }}</h3>
                                <span class="run__when">{{ run.started_at ? formatDateTime(run.started_at, locale) : '—' }}</span>
                            </div>

                            <p class="run__progress">
                                {{ t('benchmarks.progress', {
                                    run: run.progress?.run ?? 0,
                                    total: run.progress?.total ?? 0,
                                    passed: run.progress?.passed ?? 0,
                                    failed: run.progress?.failed ?? 0,
                                }) }}
                            </p>

                            <!-- What it cost, against what was authorised. A run with no budget
                                 was a local one; a hosted one cannot exist without a budget. -->
                            <p v-if="run.budget_micros" class="run__budget">
                                {{ t('benchmarks.spent', {
                                    spent: money(run.spent_micros),
                                    budget: money(run.budget_micros),
                                }) }}
                            </p>

                            <p v-if="run.failure" class="run__failure">{{ run.detail ?? run.failure }}</p>

                            <div class="run__actions">
                                <UiButton
                                    v-if="run.measures"
                                    variant="ghost"
                                    size="sm"
                                    @click="open = open === run.id ? null : run.id"
                                >
                                    {{ open === run.id ? t('benchmarks.hideScores') : t('benchmarks.showScores') }}
                                </UiButton>
                                <UiButton v-if="run.state === 'running'" variant="ghost" size="sm" @click="stop(run)">
                                    {{ t('benchmarks.stop') }}
                                </UiButton>
                            </div>

                            <dl v-if="open === run.id && run.measures" class="scores">
                                <template v-for="measure in measures" :key="measure.key">
                                    <template v-if="reading(run, measure)">
                                        <dt>{{ named(measure) }}</dt>
                                        <dd :class="{ 'scores__muted': reading(run, measure).muted }">
                                            <span dir="ltr">{{ reading(run, measure).said }}</span>
                                            <span v-if="reading(run, measure).sub" class="scores__sub">
                                                {{ reading(run, measure).sub }}
                                            </span>
                                        </dd>
                                    </template>
                                </template>
                            </dl>

                            <template v-if="open === run.id && failuresOf(run).length">
                                <h4 class="scores__title t-label">{{ t('benchmarks.failuresOf') }}</h4>
                                <dl class="scores">
                                    <template v-for="failure in failuresOf(run)" :key="failure.key">
                                        <dt>{{ failure.name }}</dt>
                                        <dd :class="{ 'scores__muted': failure.muted }">
                                            <span dir="ltr">{{ failure.said }}</span>
                                            <span v-if="failure.sub" class="scores__sub">{{ failure.sub }}</span>
                                        </dd>
                                    </template>
                                </dl>
                            </template>

                            <!-- §40 forbids promotion by score. Said on the card that carries
                                 the scores, where someone would otherwise look for the button. -->
                            <p v-if="run.state === 'complete'" class="run__promote">{{ t('benchmarks.promoteNote') }}</p>
                        </UiCard>
                    </li>
                </ol>
            </template>

            <p v-if="running" class="running">{{ t('benchmarks.running', { n: running }) }}</p>
        </template>
    </PageBody>
</template>

<style scoped>
.halves {
    display: grid;
    gap: var(--space-2);
    margin-block: var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
}
.halves__name { margin: 0; font-size: var(--type-2); font-weight: 500; }
.halves__body { margin-block: var(--space-2) 0; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }

.tabs { margin-block-start: var(--space-4); }

.head { margin-block: var(--space-4); }
.head__label { color: var(--text-muted); }
.head__figure {
    font-size: var(--type-6);
    font-weight: 500;
    line-height: var(--leading-tight);
    font-variant-numeric: tabular-nums;
    margin-block: var(--space-1) 0;
}
.head__facts {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-5);
    margin-block: var(--space-3) 0;
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
}
.head__pair { display: flex; gap: var(--space-2); font-size: var(--type-1); }
.head__pair dt { color: var(--text-muted); }
.head__pair dd { margin: 0; font-family: var(--font-mono); font-size: var(--type-1); }
.head__note { margin-block: var(--space-3) 0; color: var(--text-subtle); font-size: var(--type-0); line-height: var(--leading-body); }

.table-card { margin-block-start: var(--space-4); }
.covers { color: var(--text-muted); font-size: var(--type-1); }

.catalogue { margin-block-start: var(--space-4); }
.catalogue__open { cursor: pointer; }
.catalogue__rows {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: var(--space-2) var(--space-4);
    margin-block: var(--space-3) 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.catalogue__rows dt { font-weight: 500; display: flex; align-items: baseline; gap: var(--space-2); }
.catalogue__rows dd { margin: 0; color: var(--text-muted); }

.models { list-style: none; margin: var(--space-4) 0 0; padding: 0; display: grid; gap: var(--space-2); }
.model { display: flex; align-items: flex-start; gap: var(--space-2); cursor: pointer; }
.model__text { display: flex; flex-direction: column; gap: var(--space-1); }
.model__name { font-weight: 500; }
.model__provider { color: var(--text-muted); font-size: var(--type-1); }
.model__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.model__cost { margin-block: var(--space-2) 0 0; color: var(--text-muted); font-size: var(--type-1); }

.gate { margin-block-start: var(--space-4); }
.gate__title { margin: 0; font-size: var(--type-2); font-weight: 500; }
.gate__body { margin-block: var(--space-2) var(--space-3); color: var(--text-muted); }
.gate__estimate {
    margin-block: var(--space-3) 0;
    font-size: var(--type-4);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.gate__assumes { margin-block: var(--space-1) var(--space-3); color: var(--text-subtle); font-size: var(--type-0); line-height: var(--leading-body); }
.gate__check { display: flex; align-items: flex-start; gap: var(--space-2); margin-block: var(--space-3); cursor: pointer; }
.gate__input {
    width: 100%;
    padding: var(--space-2) var(--space-3);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-variant-numeric: tabular-nums;
}
.gate__free { margin-block: 0 var(--space-3); color: var(--positive-text); font-size: var(--type-1); }

.runs { list-style: none; margin: var(--space-4) 0 0; padding: 0; display: grid; gap: var(--space-2); }
.run__top { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); }
.run__model { margin: 0; font-size: var(--type-2); font-weight: 500; }
.run__when { color: var(--text-subtle); font-size: var(--type-0); margin-inline-start: auto; }
.run__progress { margin-block: var(--space-2) 0; color: var(--text-muted); font-size: var(--type-1); font-variant-numeric: tabular-nums; }
.run__budget { margin-block: var(--space-1) 0; color: var(--text-muted); font-size: var(--type-1); font-variant-numeric: tabular-nums; }
.run__failure { margin-block: var(--space-2) 0; color: var(--danger-text); font-size: var(--type-1); }
.run__actions { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }

.scores {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: var(--space-2) var(--space-4);
    margin-block: var(--space-3) 0;
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--border);
    font-size: var(--type-1);
}
.scores__title { margin-block: var(--space-4) 0; }
.scores dt { color: var(--text-muted); }
.scores dd { margin: 0; display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); font-variant-numeric: tabular-nums; }
.scores__sub { color: var(--text-subtle); font-size: var(--type-0); }
.scores__muted { color: var(--text-subtle); }

.run__promote {
    margin-block: var(--space-3) 0;
    color: var(--text-subtle);
    font-size: var(--type-0);
    line-height: var(--leading-body);
}

.running { margin-block-start: var(--space-4); color: var(--info-text); font-size: var(--type-1); }
</style>
