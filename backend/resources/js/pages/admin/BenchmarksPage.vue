<script setup>
/*
 * Model benchmarks: which model answers how well, when it was measured, and what measuring another would cost.
 *
 * How many questions a model answered right leads, over a field for each kind of question that is filled as far as its answers were right:
 * where a model is weak is seen before a score is read. Until something is measured the same fields are hatched. The runs follow, and the
 * one that is pressed is the one drawn above them. Measuring another stands beside the field, whole: the models, and once one is chosen
 * what it would ask, what that costs and the authorisation. What the questions are and how each measure is scored is looked up.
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
import { useRouter } from 'vue-router';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import DataTable from '../../components/DataTable.vue';
import Gripping from '../../components/layout/Gripping.vue';
import FoldedLines from '../../components/layout/FoldedLines.vue';
import QuestionField from '../../components/access/QuestionField.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import InSheet from '../../components/access/InSheet.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import RowLine from '../../components/layout/RowLine.vue';
import Sheet from '../../components/layout/Sheet.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import { benchmarks } from '../../api/endpoints.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatList, formatNumber } from '../../lib/format.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const openable = useOpenable();
const router = useRouter();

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
        openRun.value = null;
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

const openRun = ref(null);
/** The run that is drawn: the one pressed in the list, or the newest that has scores, or the newest. */
const drawn = computed(() => runs.value.find(({ id }) => id === openRun.value) ?? runs.value.find((run) => run.state === 'complete' && run.by_category) ?? runs.value[0] ?? null);
/** What is read under the field is what is drawn on it; on a phone a run opens over the page, and only once it is pressed. */
const narrow = useNarrow();
const read = computed({ get: () => openRun.value ?? (narrow.value ? null : drawn.value?.id ?? null), set: (id) => { openRun.value = id; } });
/** Every kind of question with how many of them that run answered right; a kind it has not come to is not nought. */
const kinds = computed(() => sampleRows.value.map((row) => ({ key: row.id, name: row.category, held: drawn.value?.by_category?.[row.id]?.cases ?? row.count, right: drawn.value?.by_category?.[row.id]?.passed ?? null })));
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });
const at = (moment) => (moment ? formatDateTime(moment, locale.value) : null);
const modelOf = (run) => run.model?.name ?? run.model?.identifier ?? '—';
const progressOf = (run) => t('benchmarks.progress', {
    run: count(run.progress?.run), total: count(run.progress?.total), passed: count(run.progress?.passed), failed: count(run.progress?.failed),
});
/** That a run is complete is the usual state and is not said in the list. */
const standingOf = (run) => (run.state === 'complete' ? [] : [t(`benchmarks.state.${run.state}`, {}, run.state)]);
const scoresOf = (run) => measures.value.map((measure) => ({ measure, value: reading(run, measure) })).filter(({ value }) => value !== null)
    .map(({ measure, value }) => ({ key: measure.key, label: named(measure), value: value.said, note: value.sub, sentence: value.muted }));
const legalOf = (run) => failuresOf(run).map((failure) => ({ key: failure.key, label: failure.name, value: failure.said, note: failure.sub, sentence: failure.muted }));

const versionsOf = computed(() => [
    { key: 'corpus', label: t('benchmarks.corpusVersion'), value: corpus.value?.version, mono: true },
    { key: 'tools', label: t('benchmarks.toolSchemas'), value: versions.value.tool_schemas, mono: true },
    { key: 'prompts', label: t('benchmarks.prompts'), value: versions.value.prompts, mono: true },
]);
/** What is known of a model before it is chosen: where it runs, whether it ever answered, and that it cannot use tools. */
const knownOf = (model) => [
    t(model.needs_authorisation ? 'benchmarks.hosted' : 'benchmarks.local'),
    t(model.generation_verified ? 'benchmarks.verified' : 'benchmarks.unverified'),
    model.estimated_cost?.known ? t('benchmarks.estimate', { amount: money(model.estimated_cost.micros) }) : t('benchmarks.noPrice'),
].map((part) => part.replace(/\.$/, '')).join('. ');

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
    { key: 'looksFor', label: t('benchmarks.failures'), primary: true, prose: true },
    { key: 'count', label: t('benchmarks.column.cases'), align: 'end', numeric: true },
]);

const sampleColumns = computed(() => [
    { key: 'category', label: t('benchmarks.column.category'), primary: true, prose: true },
    { key: 'count', label: t('benchmarks.column.cases'), align: 'end', numeric: true },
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
        <PageHeader :title="t('benchmarks.title')" :purpose="[t('benchmarks.subtitle'), agreement ? `${t('benchmarks.agreementTitle')}. ${text(agreement)}` : null, t('benchmarks.promoteNote'), t('benchmarks.versionNote')]" />

        <PageComing v-if="['idle', 'loading'].includes(overview.state.value)" state="loading" :wide="8" :rows="[210, 220]" />
        <StateBlock v-else-if="overview.state.value !== 'ready'" :state="overview.state.value" page @retry="overview.load()" />

        <template v-else>
            <Gripping form="step" :wide="8" :rows="[210, 220]" stacked>
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="drawn ? modelOf(drawn) : t('benchmarks.cases')" :period="drawn ? at(drawn.started_at) : null" :wide="12" :grips="grips">
                        <p v-if="drawn" class="lead"><bdi>{{ count(drawn.progress?.passed) }}</bdi><span>{{ t('benchmarks.ofAll', { total: count(drawn.progress?.total) }) }}</span></p>
                        <p v-else class="lead"><bdi>{{ count(corpus?.cases) }}</bdi><span>{{ history.isReady.value ? t('benchmarks.noRunsTitle') : t('benchmarks.column.cases') }}</span></p>
                        <QuestionField :kinds="kinds" :says="(right, held) => `${count(right)} ${t('benchmarks.ofAll', { total: count(held) })}`" />
                        <p v-if="running" class="quiet" role="status">{{ t('benchmarks.running', { n: count(running) }) }}</p>
                        <p v-else-if="history.isReady.value && !runs.length" class="quiet">{{ t('benchmarks.noRunsBody') }}</p>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <Tile v-if="corpus && !corpus.exported" rank="signal" :title="t('benchmarks.noCorpusTitle')" :wide="12" :grips="grips"><p>{{ t('benchmarks.noCorpusBody') }}</p></Tile>
                    <Tile v-else-if="!models.length" rank="signal" :title="t('benchmarks.noModelsTitle')" :wide="12" :grips="grips">
                        <p>{{ t('benchmarks.noModelsBody') }}</p>
                        <UiButton v-if="openable('/admin/ai')" class="at-foot" variant="primary" @click="router.push('/admin/ai')">{{ t('benchmarks.toModels') }}</UiButton>
                    </Tile>
                    <!-- Everything about spending money is in one place, and nothing about it is pre-ticked. -->
                    <Tile v-else :hue="runs.length ? null : 'lime'" :title="t('benchmarks.startTitle')" :wide="12" :grips="grips">
                        <p class="pick">{{ t('benchmarks.pickFirst') }}</p>
                        <ul class="models">
                            <li v-for="model in models" :key="model.id">
                                <label class="model">
                                    <input type="checkbox" :checked="chosen.includes(model.id)" :disabled="!chosen.includes(model.id) && chosen.length >= 4" @change="toggleModel(model.id)" />
                                    <span>
                                        <span class="model__name"><bdi>{{ named(model, 'name') }}</bdi></span>
                                        <span class="quiet"><bdi>{{ model.provider }}</bdi>. {{ knownOf(model) }}</span>
                                        <span v-if="!model.supports_tools" class="quiet bad">{{ t('benchmarks.noTools') }}</span>
                                    </span>
                                </label>
                            </li>
                        </ul>
                        <div v-if="chosen.length" class="gate">
                            <p>{{ t('benchmarks.willAsk', { models: count(chosen.length), cases: count(corpus?.cases) }) }}</p>
                            <template v-if="spends">
                                <p class="bad">{{ t('benchmarks.spendsBody', { models: formatList(hostedChosen.map((model) => model.name), locale) }) }}</p>
                                <p v-if="estimate.known" class="gate__estimate"><bdi dir="ltr">≈ {{ money(estimate.micros) }}</bdi></p>
                                <p v-else>{{ t('benchmarks.estimateUnknown') }}</p>
                                <p v-if="estimate.assumes" class="quiet">{{ estimate.assumes }}</p>
                                <label class="model"><input v-model="authorise" type="checkbox" /><span>{{ t('benchmarks.authorise') }}</span></label>
                                <UiField :label="t('benchmarks.budget')" for-id="benchmark-budget" :hint="t('benchmarks.budgetHint')">
                                    <UiInput id="benchmark-budget" v-model="budget" inputmode="decimal" numeric dir="ltr" />
                                </UiField>
                            </template>
                            <p v-else>{{ t('benchmarks.freeRun') }}</p>
                            <div><UiButton variant="primary" :disabled="!canStart" :loading="planning" @click="plan">{{ t('benchmarks.start') }}</UiButton></div>
                        </div>
                    </Tile>
                </template>
                <!-- What a run is worth is said beside the button that pays for it; how each is scored stands in the lines below. -->
                <Tile v-if="measures.length" hue="petrol" :title="t('benchmarks.measured')" :wide="12">
                    <p>{{ formatList(measures.map((measure) => named(measure)), locale) }}</p>
                </Tile>
            </Gripping>

            <Sheet v-if="runs.length || history.state.value !== 'ready'" :title="t('benchmarks.tab.runs')">
                <StateBlock v-if="history.state.value !== 'ready'" :state="history.state.value" :rows="4" @retry="history.load()" />
                <InSheet v-else>
                <ListAndReading v-model:chosen="read" :items="runs" :label="t('benchmarks.tab.runs')" :name-of="modelOf">
                    <template #item="{ item: run }">
                        <RowLine :name="modelOf(run)" :when="at(run.started_at)" :standing="standingOf(run)" :figure-label="t('benchmarks.passed')">
                            <span>{{ count(run.progress?.passed) }}</span>
                            <template #under>{{ t('benchmarks.ofAll', { total: count(run.progress?.total) }) }}</template>
                        </RowLine>
                    </template>
                    <template #reading="{ item: run }">
                        <RecordHead :level="3" :name="modelOf(run)" :under="t(`benchmarks.state.${run.state}`, {}, run.state)">
                            <template v-if="run.state === 'running'" #acts><UiButton size="sm" @click="stop(run)">{{ t('benchmarks.stop') }}</UiButton></template>
                        </RecordHead>
                        <p class="tells">{{ progressOf(run) }}</p>
                        <!-- What it cost, against what was authorised. A run with no budget was a local one; a hosted one cannot exist
                             without a budget. -->
                        <p v-if="run.budget_micros" class="tells">{{ t('benchmarks.spent', { spent: money(run.spent_micros), budget: money(run.budget_micros) }) }}</p>
                        <p v-if="run.failure" class="tells bad">{{ run.detail ?? run.failure }}</p>
                        <FactList v-if="run.measures" class="scores" :facts="scoresOf(run)" />
                        <template v-if="legalOf(run).length">
                            <h4>{{ t('benchmarks.failuresOf') }}</h4>
                            <FactList :facts="legalOf(run)" />
                        </template>
                    </template>
                </ListAndReading>
                </InSheet>
            </Sheet>

            <Tile :title="t('benchmarks.lookUp')" :wide="12"><FoldedLines>
                <FoldedPart :label="t('benchmarks.tab.corpus')" :says="`${count(corpus?.cases)} ${t('benchmarks.column.cases')}`">
                    <DataTable :columns="sampleColumns" :rows="sampleRows" row-key="id" :most="8">
                        <template #cell-category="{ row }">{{ row.category }}<span v-if="row.covers" class="quiet under">{{ row.covers }}</span></template>
                        <template #cell-count="{ row }">{{ count(row.count) }}</template>
                    </DataTable>
                </FoldedPart>
                <FoldedPart v-if="failureRows.length" :label="t('benchmarks.failures')" :says="count(failureRows.length)">
                    <DataTable :columns="failureColumns" :rows="failureRows" row-key="id" :most="8"><template #cell-count="{ row }">{{ count(row.count) }}</template></DataTable>
                </FoldedPart>
                <!-- What each measure means and how it is scored, in the engine's own words. -->
                <FoldedPart :label="t('benchmarks.measures')" :says="count(measures.length)">
                    <dl class="catalogue">
                        <template v-for="measure in measures" :key="measure.key">
                            <dt>{{ named(measure) }}<span v-if="measure.half !== 'both'" class="quiet under">{{ t(`benchmarks.half.${measure.half}`) }}</span></dt>
                            <dd>{{ locale === 'ar' ? measure.scored_by_ar : measure.scored_by }}</dd>
                        </template>
                    </dl>
                </FoldedPart>
                <!-- Two claims, kept apart: one costs nothing and proves the arithmetic, the other costs money and measures a model. -->
                <FoldedPart :label="t('benchmarks.halvesTitle')" :says="`${t('benchmarks.half.fixture')}، ${t('benchmarks.half.model')}`.replace('،', locale === 'ar' ? '،' : ',')">
                    <dl class="catalogue">
                        <template v-for="half in ['fixture', 'model']" :key="half"><dt>{{ t(`benchmarks.half.${half}`) }}</dt><dd>{{ text(halves[half]) }}</dd></template>
                    </dl>
                </FoldedPart>
                <!-- Fingerprints: what tells one set of questions from the next, for whoever compares two runs. -->
                <FoldedPart :label="t('benchmarks.madeWith')" :says="t('benchmarks.madeWithSays')"><FactList :facts="versionsOf" /></FoldedPart>
            </FoldedLines></Tile>
        </template>
    </PageBody>
</template>

<style scoped>
.gripping p { margin: 0; line-height: var(--leading-body); }
.gripping .lead { margin-block-end: var(--space-3); display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.gripping .lead span { color: var(--text-2); font-size: var(--type-3); font-weight: var(--weight-text); }
.at-foot { align-self: start; margin-block-start: auto; }
p:has(+ .at-foot) { margin-block-end: var(--space-3); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.gripping .quiet { margin-block-start: var(--space-2); max-width: 46rem; }
.under { display: block; }
.bad { color: var(--warning-text); }
.tells { margin: var(--space-1) 0 0; line-height: var(--leading-body); }
.scores { margin-block-start: var(--space-4); }
h4 { margin: var(--space-5) 0 var(--space-2); font-size: var(--type-2); font-weight: 500; }
.models { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.model { display: flex; align-items: flex-start; gap: var(--space-3); min-height: 44px; cursor: pointer; line-height: var(--leading-body); }
.model input { flex: none; inline-size: 20px; block-size: 20px; margin: var(--space-1) 0 0; accent-color: var(--brand-600); }
.model .quiet { display: block; }
.model__name { font-weight: 500; }
.models { margin-block-start: var(--space-3); }
.gate { display: grid; gap: var(--space-3); margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--edge); }
.gate .bad { color: inherit; font-weight: var(--weight-name); }
.gate p { margin: 0; line-height: var(--leading-body); }
.gate__estimate { font-size: var(--type-4); font-variant-numeric: tabular-nums; }
.catalogue { display: grid; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.catalogue dt { font-weight: 500; }
.catalogue dd { margin: 0 0 var(--space-3); color: var(--text-2); }
@media (min-width: 700px) { .catalogue { grid-template-columns: 14rem minmax(0, 1fr); } }
</style>
