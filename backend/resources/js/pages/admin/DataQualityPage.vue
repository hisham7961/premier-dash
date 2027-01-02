<script setup>
/*
 * Data quality: what is wrong in the data, and which figures it spoils.
 *
 * How many need somebody leads, over the figures they spoil, each with a bead for every cause; the gravest fault stands beside it on the
 * signal with what to do about it. A figure that is pressed narrows the list to its causes, and the four heaps choose which findings are
 * listed. A finding is a row under its own title, with where it is;
 * what it means, what it was seen by, which figures it touches and what to do about it stand in its reading beside the list.
 *
 * The most important thing on this screen is the number that is NOT on it. §30 asks for every
 * condition and its state; it does not ask for a quality percentage, and the engine refuses to
 * publish one because weighing an unclassified tax against a month of missing invoices has no
 * defensible answer. An owner would act on a single number, so the headline here is a count of
 * conditions that need them, and the refusal is printed in words behind the mark of the page rather than left as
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
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import FactList from '../../components/legal/FactList.vue';
import InSheet from '../../components/access/InSheet.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageBody from '../../components/PageBody.vue';
import PageComing from '../../components/layout/PageComing.vue';
import PageHeader from '../../components/PageHeader.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import FiguresTouched from '../../components/access/FiguresTouched.vue';
import FoundHeaps from '../../components/access/FoundHeaps.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Sheet from '../../components/layout/Sheet.vue';
import Tile from '../../components/layout/Tile.vue';
import RowLine from '../../components/layout/RowLine.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import { quality } from '../../api/endpoints.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts, formatList, formatNumber } from '../../lib/format.js';
import { glide } from '../../lib/motion.js';
import { mattersOf } from '../../lib/qualityMatters.js';

const { t, tn, locale } = useI18n();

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

const held = (key) => counts.value[key] ?? (data.value?.[key] ?? []).length;
const lenses = computed(() => GROUPS.map((key) => ({ key, label: t(`quality.group.${key}`), held: held(key) })));
/** Worst first within a group, and each finding under a name of its own: one check may find the same in two companies. */
const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low'];
const rank = ({ severity }) => (SEVERITY_ORDER.indexOf(severity) + SEVERITY_ORDER.length + 1) % (SEVERITY_ORDER.length + 1);
const mattersIn = (key) => mattersOf((data.value?.[key] ?? [])
    .map((row, index) => ({ ...row, id: `${row.check}-${row.company_id ?? 'all'}-${index}` }))
    .sort((one, other) => rank(one) - rank(other)), text);
const confirmed = computed(() => mattersIn('confirmed'));
/** The figure that is pressed over the list: only what spoils it is listed. */
const figure = ref(null);
const findings = computed(() => (group.value === 'confirmed' ? confirmed.value : mattersIn(group.value))
    .filter((row) => figure.value === null || (row.affected_figures ?? []).some(({ key }) => key === figure.value)));

/** Every figure a confirmed fault spoils, with how grave each of its causes is: the gravest first, then the most causes. */
const touched = computed(() => {
    const figures = new Map();
    for (const row of confirmed.value) {
        for (const one of row.affected_figures ?? []) {
            if (!figures.has(one.key)) figures.set(one.key, { key: one.key, name: inLocale(one, 'name', locale.value), causes: [] });
            figures.get(one.key).causes.push(row.severity ?? 'none');
        }
    }

    return [...figures.values()].sort((one, other) => rank({ severity: one.causes[0] }) - rank({ severity: other.causes[0] }) || other.causes.length - one.causes.length);
});
const figureName = computed(() => (figure.value === null ? null : touched.value.find(({ key }) => key === figure.value)?.name ?? null));
const gravest = computed(() => confirmed.value[0] ?? null);
const narrow = useNarrow('row');
const purpose = computed(() => [t('quality.subtitle'), text(method.value?.why_no_score), meta.value?.note ? (locale.value === 'ar' ? (meta.value.note_ar ?? meta.value.note) : meta.value.note) : null].filter(Boolean));
/** One cause found many times is one row that says of how many. */
const nameOf = (row) => (row.members
    ? [tn(`quality.together.${TOGETHER.has(row.check) ? row.check : 'any'}`, row.members.length), row.says].filter(Boolean).join(': ')
    : text(row.title));
/** Whether what the row says holds for every finding that stands in it. Where it does not, each says its own. */
const ofAll = (row, field) => (row.members ?? []).every((one) => one[field] === row[field]);
const TOGETHER = new Set(['stale_records', 'missing_optional_fields', 'missing_fields']);
const chosen = ref(null);
watch([group, figure], () => { chosen.value = null; });
/** Which of the four is listed. A figure belongs to the confirmed ones, so another heap lets go of it. */
function look(key) {
    if (key !== 'confirmed') figure.value = null;
    group.value = key;
}
watch(figure, (key) => { if (key !== null) group.value = 'confirmed'; });

/** Opens one in the list, and brings it into the window. */
const list = ref(null);
async function read(row) {
    figure.value = null;
    group.value = 'confirmed';
    await nextTick();
    chosen.value = row.id;
    await nextTick();
    list.value?.$el?.scrollIntoView?.({ block: 'start', behavior: glide() });
}

/** How many of the confirmed ones are how bad, in words. */
const severitySays = computed(() => SEVERITY_ORDER
    .filter((key) => Number(severities.value[key] ?? 0) > 0)
    .map((key) => `${t(`quality.severity.${key}`)}: ${formatNumber(Number(severities.value[key]), { locale: locale.value })}`)
    .join(locale.value === 'ar' ? '، ' : ', '));
const standing = (row) => (row.severity && row.severity !== 'none' ? t(`quality.severity.${row.severity}`) : t(`quality.state.${row.state}`));

/** In the list a word has the colour its grade has in the drawing over it. */
const GRADES = { critical: { hue: 'coral' }, high: { hue: 'coral' }, medium: { hue: 'amber' }, low: { hue: 'amber', rests: true } };
const graded = (row) => ({ word: standing(row), ...GRADES[row.severity] });

const names = (list) => formatList((list ?? []).map(({ name }) => name), locale.value);
const notes = computed(() => [
    method.value ? `${t('quality.ofConditions', { run: method.value.checks_run ?? 0, total: method.value.conditions_total ?? 0 })}.` : null,
    severitySays.value ? `${severitySays.value}.` : null,
    text(method.value?.unknown_coverage),
    scope.value?.companies?.length ? `${t('quality.scopeCompanies')}: ${names(scope.value.companies)}` : null,
    scope.value?.connections?.length ? `${t('quality.scopeConnections')}: ${names(scope.value.connections)}` : null,
]);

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

        return { key, label: t(`quality.evidence.${key}`, {}, key.replace(/_/g, ' ')), value: said };
    });
}
</script>

<template>
    <PageBody>
        <PageHeader :title="t('quality.title')" :purpose="purpose" />

        <PageComing v-if="['idle', 'loading'].includes(report.state.value)" state="loading" :wide="8" :rows="[230, 170]" />
        <StateBlock v-else-if="report.state.value !== 'ready'" :state="report.state.value" page @retry="report.load()" />

        <template v-else-if="data">
            <!-- A count of conditions that need somebody, and never a percentage: the mark in the head says why. -->
            <Gripping form="step" :wide="8" :rows="[230, 170]">
                <template #lead="{ grips }">
                    <Tile rank="lead" :title="t('quality.headline')" :wide="12" :grips="grips">
                        <div class="checks">
                            <p class="many"><bdi>{{ formatNumber(held('confirmed'), { locale }) }}</bdi><span>{{ touched.length ? tn('quality.touches', touched.length) : t(held('confirmed') ? 'quality.touchesNone' : 'quality.emptyBody.confirmed') }}</span></p>
                            <FiguresTouched v-if="touched.length" v-model="figure" :figures="touched" :most="narrow ? 6 : 10" :label="t('quality.affects')" />
                        </div>
                    </Tile>
                </template>
                <template #beside="{ grips }">
                    <Tile v-if="gravest" rank="signal" :title="standing(gravest)" :wide="12" :grips="grips">
                        <div class="first">
                            <p class="first__name">{{ nameOf(gravest) }}</p>
                            <p v-if="gravest.remediation" class="first__does">{{ text(gravest.remediation) }}</p>
                            <UiButton class="at-foot" variant="primary" @click="read(gravest)">{{ t('quality.readIt') }}</UiButton>
                        </div>
                    </Tile>
                    <Tile v-else :hue="held('unknowns') ? 'graphite' : 'teal'" :title="t('quality.group.confirmed')" :wide="12" :grips="grips">
                        <p class="first__name">{{ t('quality.empty.confirmed') }}</p>
                        <p v-if="held('unknowns') && method?.unknown_coverage">{{ text(method.unknown_coverage) }}</p>
                    </Tile>
                </template>
                <Tile hue="petrol" :title="t('quality.checksRun')" :wide="12">
                    <div class="run">
                        <p class="many many--second"><bdi>{{ formatNumber(method?.checks_run ?? 0, { locale }) }}</bdi><span v-if="method?.conditions_total">{{ t('admin.sync.ofAll', { total: formatNumber(method.conditions_total, { locale }) }) }}</span></p>
                        <!-- As of when, for the checks that go through every record: they ran after the last reading that changed something
                             and not when this page was opened. -->
                        <p v-if="workedOut" class="quiet">
                            {{ t('quality.workedOutAt', { at: formatDateTime(workedOut.at, locale) }) }}
                            <span role="status">{{ workedOut.being_worked_out ? t('quality.beingWorkedOut') : workedOut.changed_since ? t('quality.changedSince') : '' }}</span>
                        </p>
                        <UiButton v-if="workedOut" class="at-foot" :loading="starting" :disabled="workedOut.being_worked_out" @click="again">{{ t('quality.again') }}</UiButton>
                        <UiButton v-else class="at-foot" :loading="report.isLoading.value" @click="report.load()">{{ t('app.refresh') }}</UiButton>
                        <p v-if="notStarted" class="wrong" role="alert">{{ t('quality.againFailed') }}</p>
                    </div>
                </Tile>
            </Gripping>

            <Sheet ref="list" :title="t(`quality.group.${group}`)" :period="figureName" :notes="notes">
                <FoundHeaps class="heaps" :model-value="group" :heaps="lenses" :label="t('quality.title')" @update:model-value="look" />
                <InSheet>
                <ListAndReading v-model:chosen="chosen" :items="findings" :label="t(`quality.group.${group}`)" :name-of="nameOf" :told="group === 'confirmed' && figure === null && gravest ? [gravest.id] : []">
                    <template #nothing><StateBlock state="empty" depth="line" :body="`${t(`quality.empty.${group}`)} ${t(`quality.emptyBody.${group}`)}`" /></template>
                    <template #item="{ item: row }">
                        <RowLine :name="nameOf(row)" :standing="group === 'healthy' ? [] : [graded(row)]">
                            <template v-if="where(row)" #under>{{ where(row) }}</template>
                        </RowLine>
                    </template>
                    <template #reading="{ item: row }">
                        <RecordHead :level="2" :name="nameOf(row)" :under="where(row) || null" />
                        <p v-if="!row.members" class="detail">{{ text(row.detail) }}</p>
                        <template v-if="row.affected_figures?.length">
                            <h3>{{ t('quality.affects') }}</h3>
                            <p class="detail">{{ formatList(row.affected_figures.map((figure) => inLocale(figure, 'name', locale)), locale) }}</p>
                        </template>
                        <template v-if="row.remediation">
                            <h3>{{ t('quality.remediation') }}</h3>
                            <p class="detail">{{ text(row.remediation) }}</p>
                        </template>
                        <p v-if="row.link && ofAll(row, 'link')" class="detail"><OpenableLink :to="row.link">{{ t('quality.open') }}</OpenableLink></p>
                        <!-- Of one cause found many times, each opens to what is true of it alone. -->
                        <template v-if="row.members">
                            <h3>{{ t('quality.together.which') }}</h3>
                            <details v-for="one in row.members" :key="one.id" class="one">
                                <summary><bdi>{{ one.name }}</bdi></summary>
                                <p class="detail">{{ text(one.detail) }}</p>
                                <FactList :facts="evidence(one)" />
                                <p v-if="one.link && !ofAll(row, 'link')" class="detail"><OpenableLink :to="one.link">{{ t('quality.open') }}</OpenableLink></p>
                                <p v-if="one.last_verified_at && !ofAll(row, 'last_verified_at')" class="quiet last">{{ t('quality.lastVerified', { at: formatDateTime(one.last_verified_at, locale) }) }}</p>
                            </details>
                        </template>
                        <template v-else-if="evidence(row).length">
                            <h3>{{ t('quality.seenBy') }}</h3>
                            <FactList :facts="evidence(row)" />
                        </template>
                        <p v-if="row.last_verified_at && ofAll(row, 'last_verified_at')" class="quiet last">{{ t('quality.lastVerified', { at: formatDateTime(row.last_verified_at, locale) }) }}</p>
                    </template>
                </ListAndReading>
                </InSheet>
            </Sheet>
        </template>
    </PageBody>
</template>

<style scoped>
.checks { display: flex; flex: 1; flex-direction: column; gap: var(--space-3); }
.many { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--figure-great); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.many span { font-size: var(--type-3); font-weight: var(--weight-text); line-height: var(--leading-head); color: var(--text-2); }
.many--second { font-size: var(--figure-lead); }
.first, .run { display: flex; flex: 1; flex-direction: column; gap: var(--space-2); }
.first p { margin: 0; line-height: var(--leading-body); }
.first__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.heaps { margin: 0 var(--space-5) var(--space-4); }
@media (max-width: 640px) { .heaps { margin-inline: var(--space-4); } }
.at-foot { align-self: start; margin-block-start: auto; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.last { margin-block-start: var(--space-4); }
.wrong { margin: 0; color: var(--critical); }
.detail { margin: var(--space-2) 0 0; max-width: 46rem; line-height: var(--leading-body); overflow-wrap: anywhere; }
h3 { margin: var(--space-5) 0 var(--space-2); font-size: var(--type-2); font-weight: 500; }
.one summary { min-height: 44px; padding-block: var(--space-2); cursor: pointer; }
.one[open] { margin-block-end: var(--space-4); }
h3 + .detail { margin-block-start: 0; }
</style>
