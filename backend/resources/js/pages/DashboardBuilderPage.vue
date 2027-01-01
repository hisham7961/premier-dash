<script setup>
/*
 * Dashboards somebody built for themselves — V3 §38. لوحاتي.
 *
 * The owner arranges their own screen: which figures, which grouping, which period, which
 * chart, in which order, at which size. What is saved is the ARRANGEMENT — widget kinds and
 * registry identifiers — and never an answer, which is what makes a shared dashboard safe:
 * two people who open the same one see their own companies and their own permitted figures,
 * and a widget neither may see refuses in place rather than quietly disappearing.
 *
 * Two deliberate decisions worth stating here, because both are about honesty rather than
 * about convenience:
 *
 *   A widget that is closed to the reader is DRAWN, saying so. §38 asks for shared
 *   dashboards that cannot grant access; the temptation is to hide what the reader may not
 *   see, which would leave them believing they had the whole picture.
 *
 *   An unsaved widget is drawn as a placeholder rather than as a figure. The server answers
 *   the STORED layout, so a tile that has not been saved yet has no honest number to show,
 *   and inventing one — even from the tile beside it — is exactly the class of thing this
 *   product must never do.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import DashboardWidget from '../components/DashboardWidget.vue';
import AlertBanner from '../components/AlertBanner.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import KindSketch from '../components/builder/KindSketch.vue';
import PageComing from '../components/layout/PageComing.vue';
import PlanCells from '../components/builder/PlanCells.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import WidgetSettings from '../components/builder/WidgetSettings.vue';
import Workbench from '../components/layout/Workbench.vue';
import UiField from '../components/UiField.vue';
import UiIcon from '../components/UiIcon.vue';
import UiInput from '../components/UiInput.vue';
import UiModal from '../components/UiModal.vue';
import UiSelect from '../components/UiSelect.vue';
import UiSwitch from '../components/UiSwitch.vue';
import { dashboards as api, intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { formatFacts } from '../lib/format.js';
import { useUnsaved } from '../composables/useUnsaved.js';
import { askOf, dressOf, questionOf, sourceOf, spanOf } from '../lib/widgets.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const filters = useFilterStore();
const auth = useAuthStore();
const ui = useUiStore();

const list = useResource((signal) => api.list(signal));
const catalogue = useResource((signal) => api.catalogue(signal));
const metricCatalogue = useResource(() => intelligence.metrics());
const rendered = useResource((signal, id) => api.render(id, filters.analyticsQuery, signal));

const selectedId = ref(null);
const editing = ref(false);
/** The layout being arranged. A copy, so discarding is free. */
const draft = ref([]);
/** The layout as it is stored, so "discard" has something to go back to. */
const savedLayout = ref([]);
const saving = ref(false);

const filterOpen = ref(false);
const settingsOpen = ref(false);
const createOpen = ref(false);
/** Started from a pattern already chosen on the page: the dialog asks only what is still open, its name and whose it is. */
const fromPattern = ref(false);
const configIndex = ref(null);

const form = ref({ name: '', name_ar: '', company_id: '', shared: false });
const newForm = ref({ name: '', name_ar: '', template: 'executive', company_id: '' });
const errors = ref({});

const all = computed(() => list.data.value?.data ?? []);
const selected = computed(() => all.value.find((row) => row.id === selectedId.value) ?? null);
const templates = computed(() => catalogue.data.value?.data?.templates ?? []);
const kinds = computed(() => catalogue.data.value?.data?.widgets ?? []);
const dimensions = computed(() => catalogue.data.value?.data?.dimensions ?? []);
const grains = computed(() => catalogue.data.value?.data?.grains ?? []);
const comparisons = computed(() => catalogue.data.value?.data?.comparisons ?? []);
const limits = computed(() => catalogue.data.value?.meta ?? { max_widgets: 24, max_width: 4, max_height: 3 });
const metrics = computed(() => metricCatalogue.data.value?.data ?? []);

/** The answer of the dashboard that is chosen, and never the figures of the one before under its name. */
const answer = computed(() => { const said = rendered.data.value?.data ?? null; return said && said.id === selectedId.value ? said : null; });
/** The hues of the plans, one after another: a plan is of no matter yet. */
const PLAN_HUES = ['violet', 'violet', 'azure', 'amber', 'orchid', 'teal', 'sky', 'graphite', 'petrol'];
const nameIn = (template) => (template ? (locale.value === 'ar' ? template.label_ar : template.label) : '');

const refusedCount = computed(() => rendered.data.value?.meta?.refused ?? 0);

/** The rendered answers, by widget id, so an arrangement can be re-ordered without re-asking. */
const answers = computed(() => {
    const map = new Map();
    (answer.value?.widgets ?? []).forEach((widget) => map.set(widget.id, widget));
    return map;
});

const specs = computed(() => {
    const map = new Map();
    kinds.value.forEach((kind) => map.set(kind.key, kind));
    return map;
});

function specOf(kind) {
    return specs.value.get(kind) ?? null;
}

function nameOf(row, fallback = '') {
    if (!row) return fallback;
    return (locale.value === 'ar' ? row.name_ar || row.name : row.name) || fallback;
}

function kindLabel(spec) {
    if (!spec) return '';
    return (locale.value === 'ar' ? spec.label_ar : spec.label) || spec.label;
}

function kindDescription(spec) {
    if (!spec) return '';
    return (locale.value === 'ar' ? spec.description_ar : spec.description) || '';
}

/*
 * What is on the page. In reading mode these are the server's answers; with the builder open
 * they are the draft, each matched to its answer by id — a widget that has only just been
 * added has no answer yet and says so rather than borrowing the one beside it.
 */
const tiles = computed(() => {
    if (!editing.value) {
        return (answer.value?.widgets ?? []).map((widget, index) => ({
            key: widget.id ?? `w${index}`,
            index,
            widget,
            config: widget,
            spec: specOf(widget.kind),
        }));
    }

    return draft.value.map((config, index) => ({
        key: config.id ?? `w${index}`,
        index,
        widget: { ...seenOf(config), width: config.width, height: config.height, title: config.title, title_ar: config.title_ar },
        config,
        spec: specOf(config.kind),
    }));
});

/*
 * What a part shows while it is arranged. Where it still asks what is stored, the answer it has stands. Where it asks something else,
 * that question is put as it is, to the same engine that answers the stored one, and until it is answered its form stands there alone.
 */
const previews = ref(new Map());
const stored = computed(() => new Map(savedLayout.value.map((widget) => [widget.id, widget])));
const asksWhatIsStored = (config) => { const was = stored.value.get(config.id); return Boolean(was) && was.kind === config.kind && questionOf(was) === questionOf(config); };
function seenOf(config) {
    if (specOf(config.kind)?.shape === 'panel') {
        const was = answers.value.get(config.id);
        const isSame = was && was.view === config.view && was.block === config.block;

        return isSame ? was : { ...config, state: 'panel', source: sourceOf(config.kind), companies: selected.value?.company ? [selected.value.company.id] : filters.analyticsQuery.companies ?? auth.companies.map(({ id }) => id) };
    }
    const was = answers.value.get(config.id);
    if (was && asksWhatIsStored(config)) return was;
    const seen = previews.value.get(questionOf(config));

    return seen ? { ...config, ...seen, kind: config.kind } : { ...config, state: 'pending' };
}
const unanswered = computed(() => (editing.value ? draft.value.filter((config) => specOf(config.kind)?.shape === 'query' && !(answers.value.get(config.id) && asksWhatIsStored(config)) && !previews.value.has(questionOf(config))) : []));
let waits = null;
watch(unanswered, (rows) => {
    clearTimeout(waits);
    if (rows.length === 0) return;
    waits = setTimeout(() => rows.forEach(async (config) => {
        const key = questionOf(config);
        let seen;
        try {
            const payload = await intelligence.query(askOf(config, filters.analyticsQuery, selected.value?.company?.id ?? null));
            seen = { state: 'ok', ...payload.data, meta: payload.meta };
        } catch (cause) {
            seen = { state: cause?.status === 403 ? 'not_permitted' : 'failed', reason: cause?.message ?? t('states.errorBody') };
        }
        previews.value = new Map(previews.value).set(key, seen);
    }), 350);
});
onBeforeUnmount(() => clearTimeout(waits));
watch(() => filters.analyticsQuery, () => { previews.value = new Map(); }, { deep: true });

const dress = computed(() => dressOf(tiles.value.map(({ widget }) => widget)));
const isChanged = computed(() => editing.value && JSON.stringify(draft.value) !== JSON.stringify(savedLayout.value));
const mayLeave = useUnsaved(() => isChanged.value);

const full = computed(() => draft.value.length >= (limits.value.max_widgets ?? 24));

const companyOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...auth.companies.map((company) => ({ value: String(company.id), label: company.display_name || company.name })),
]);

const subtitle = computed(() => {
    if (!selected.value) return t('builder.subtitle');

    const parts = [];
    if (!selected.value.mine) parts.push(t('builder.sharedBy', { name: selected.value.owner ?? '' }));
    if (selected.value.company) parts.push(selected.value.company.name);
    parts.push(tn('builder.widgets', selected.value.widget_count ?? 0, { n: selected.value.widget_count ?? 0 }));

    return formatFacts(parts, locale.value);
});

/* ---------------------------------------------------------------- loading */

async function choose(id) {
    if (id !== selectedId.value && await mayLeave()) await openDashboard(id);
}

async function openDashboard(id) {
    selectedId.value = id;
    editing.value = false;
    const answered = rendered.load(id);
    const payload = await api.show(id);
    savedLayout.value = payload?.data?.widgets ?? [];
    draft.value = JSON.parse(JSON.stringify(savedLayout.value));
    await answered;
}

async function reloadList({ keep = true } = {}) {
    const payload = await list.load();
    const rows = payload?.data ?? [];
    if (rows.length === 0) {
        selectedId.value = null;
        return;
    }
    if (keep && rows.some((row) => row.id === selectedId.value)) return;
    const next = rows.find((row) => row.is_default && row.mine) ?? rows[0];
    await openDashboard(next.id);
}

onMounted(async () => {
    await Promise.all([catalogue.load(), metricCatalogue.load()]);
    await reloadList({ keep: false });
});

/* The one on show may not be there for the company just chosen, and then another opens. What is
   being arranged stays. */
watch(() => filters.companies, () => reloadList());

/* The page's period, currency and tax basis are the dashboard's own default, so moving the
   date range re-asks rather than leaving yesterday's figures on the screen. */
watch(
    () => filters.analyticsQuery,
    () => {
        if (selectedId.value) rendered.load(selectedId.value);
    },
    { deep: true },
);

/* ---------------------------------------------------------- arranging */

function startEditing() {
    draft.value = JSON.parse(JSON.stringify(savedLayout.value));
    editing.value = true;
}

function discard() {
    draft.value = JSON.parse(JSON.stringify(savedLayout.value));
    editing.value = false;
    configIndex.value = null;
}

function move(index, delta) {
    const to = index + delta;
    if (to < 0 || to >= draft.value.length) return;
    const copy = [...draft.value];
    [copy[index], copy[to]] = [copy[to], copy[index]];
    draft.value = copy;
}

/** Where a part stands now, for whoever moves it without seeing it. */
const told = ref('');
async function step(tile, delta) {
    const to = tile.index + delta;
    if (to < 0 || to >= draft.value.length) return;
    move(tile.index, delta);
    if (configIndex.value === tile.index) configIndex.value = to;
    else if (configIndex.value === to) configIndex.value = tile.index;
    told.value = t('builder.place', { name: kindLabel(tile.spec), n: to + 1, of: draft.value.length });
}

/* Dragged by its handle, a part takes the place of the one it is over, and the others make room at once. */
const held = ref(null);
function hold(tile, event) {
    held.value = tile.key;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', tile.key);
    const cell = event.target.closest('.grid__cell');
    if (cell) event.dataTransfer.setDragImage(cell, 24, 24);
}
function over(tile, event) {
    if (held.value === null) return;
    event.preventDefault();
    if (held.value === tile.key) return;
    const from = draft.value.findIndex(({ id }) => id === held.value);
    if (from < 0) return;
    const open = configured.value?.id ?? null;
    const copy = [...draft.value];
    copy.splice(tile.index, 0, ...copy.splice(from, 1));
    draft.value = copy;
    if (open !== null) configIndex.value = copy.findIndex(({ id }) => id === open);
}

function remove(index) {
    configIndex.value = null;
    draft.value = draft.value.filter((_, i) => i !== index);
}

/** A widget identifier only has to be unique inside one layout; the server re-checks it. */
function freeId() {
    const taken = new Set(draft.value.map((widget) => widget.id));
    for (let n = 1; n < 200; n += 1) {
        if (!taken.has(`w${n}`)) return `w${n}`;
    }
    return `w${Date.now()}`;
}

/** The figure a new widget starts on: revenue where the reader may see it, else the first. */
function defaultMetrics(spec) {
    const wanted = Math.max(1, spec.metrics?.[0] ?? 1);
    const preferred = metrics.value.filter((metric) => ['revenue', 'gross_profit', 'orders_count'].includes(metric.id));
    const pool = [...preferred, ...metrics.value.filter((metric) => !preferred.includes(metric))];

    return pool.slice(0, wanted).map((metric) => metric.id);
}

/** A grouping the chosen figures are actually recorded against, so the first draw answers. */
function defaultDimensions(spec, chosen) {
    const wanted = Math.max(0, spec.dimensions?.[0] ?? 0);
    if (wanted === 0) return [];

    const supported = dimensions.value.filter((dimension) =>
        chosen.every((id) => metrics.value.find((metric) => metric.id === id)?.dimensions?.includes(dimension.id)),
    );

    return supported.slice(0, wanted).map((dimension) => dimension.id);
}

function addWidget(spec) {
    if (!spec.permitted || full.value) return;

    const widget = {
        id: freeId(),
        kind: spec.key,
        title: null,
        title_ar: null,
        width: spec.size?.w ?? 1,
        height: spec.size?.h ?? 1,
        range: null,
    };

    if (spec.shape === 'query') {
        const chosen = defaultMetrics(spec);
        widget.metrics = chosen;
        widget.dimensions = defaultDimensions(spec, chosen);
        widget.grain = spec.grain ? 'month' : null;
        widget.compare = 'none';
        widget.tax = null;
        widget.currency = null;
        widget.limit = 10;
        widget.sort = null;
        widget.direction = 'desc';
    }

    draft.value = [...draft.value, widget];
    configIndex.value = draft.value.length - 1;
}

async function saveLayout() {
    if (!selected.value?.mine) return;
    saving.value = true;
    errors.value = {};

    try {
        const payload = await api.update(selected.value.id, { widgets: draft.value });
        savedLayout.value = payload?.data?.widgets ?? [];
        draft.value = JSON.parse(JSON.stringify(savedLayout.value));
        editing.value = false;
        configIndex.value = null;
        await Promise.all([list.load(), rendered.load(selected.value.id)]);
        ui.toast(t('builder.saved'), 'success');
    } catch (cause) {
        errors.value = cause?.errors ?? {};
        ui.toast(cause?.message ?? t('builder.saveFailed'), 'danger');
    } finally {
        saving.value = false;
    }
}

/* ------------------------------------------------- one widget's settings */

const configured = computed(() => (configIndex.value === null ? null : draft.value[configIndex.value] ?? null));
const configuredSpec = computed(() => (configured.value ? specOf(configured.value.kind) : null));

function patch(changes) {
    if (configIndex.value === null) return;
    const copy = [...draft.value];
    copy[configIndex.value] = { ...copy[configIndex.value], ...changes };
    draft.value = copy;
}

/* ------------------------------------------------- the dashboard itself */

function openSettings() {
    const row = selected.value;
    form.value = {
        name: row?.name ?? '',
        name_ar: row?.name_ar ?? '',
        company_id: row?.company ? String(row.company.id) : '',
        shared: Boolean(row?.shared),
    };
    errors.value = {};
    settingsOpen.value = true;
}

async function saveSettings() {
    if (!selected.value?.mine) return;
    saving.value = true;
    errors.value = {};

    try {
        await api.update(selected.value.id, {
            name: form.value.name.trim(),
            name_ar: form.value.name_ar.trim() || null,
            company_id: form.value.company_id === '' ? null : Number(form.value.company_id),
            shared: form.value.shared,
        });
        settingsOpen.value = false;
        await list.load();
        await rendered.load(selected.value.id);
        ui.toast(t('builder.saved'), 'success');
    } catch (cause) {
        errors.value = cause?.errors ?? {};
        ui.toast(cause?.message ?? t('builder.saveFailed'), 'danger');
    } finally {
        saving.value = false;
    }
}

function startFromTemplate(key) {
    newForm.value = { name: '', name_ar: '', template: key, company_id: '' };
    errors.value = {};
    fromPattern.value = true;
    createOpen.value = true;
}

function openCreate() {
    newForm.value = { name: '', name_ar: '', template: templates.value[0]?.key ?? 'blank', company_id: '' };
    errors.value = {};
    fromPattern.value = false;
    createOpen.value = true;
}

async function create() {
    saving.value = true;
    errors.value = {};

    const template = templates.value.find((row) => row.key === newForm.value.template);
    const fallback = template ? (locale.value === 'ar' ? template.label_ar : template.label) : t('builder.untitled');

    try {
        const payload = await api.create({
            name: newForm.value.name.trim() || fallback,
            name_ar: newForm.value.name_ar.trim() || null,
            template: newForm.value.template,
            company_id: newForm.value.company_id === '' ? null : Number(newForm.value.company_id),
        });
        createOpen.value = false;
        await list.load();
        await openDashboard(payload.data.id);
        ui.toast(t('builder.created'), 'success');
    } catch (cause) {
        errors.value = cause?.errors ?? {};
        ui.toast(cause?.message ?? t('builder.saveFailed'), 'danger');
    } finally {
        saving.value = false;
    }
}

async function duplicate() {
    const payload = await api.duplicate(selected.value.id);
    settingsOpen.value = false;
    await list.load();
    await openDashboard(payload.data.id);
    ui.toast(t('builder.duplicated'), 'success');
}

/** What is asked once before it is done, with what follows from it: `reset` or `delete`. */
const asked = ref(null);

async function reset() {
    asked.value = null;
    const payload = await api.reset(selected.value.id);
    savedLayout.value = payload?.data?.widgets ?? [];
    draft.value = JSON.parse(JSON.stringify(savedLayout.value));
    settingsOpen.value = false;
    editing.value = false;
    await Promise.all([list.load(), rendered.load(selected.value.id)]);
    ui.toast(t('builder.resetDone'), 'success');
}

async function makeDefault() {
    await api.makeDefault(selected.value.id);
    settingsOpen.value = false;
    await list.load();
    ui.toast(t('builder.defaultSet'), 'success');
}

async function destroy() {
    asked.value = null;
    await api.remove(selected.value.id);
    settingsOpen.value = false;
    editing.value = false;
    await reloadList({ keep: false });
    ui.toast(t('builder.deleted'), 'success');
}
</script>

<template>
    <PageBody>
        <PageHeader :title="selected ? nameOf(selected, t('builder.title')) : t('builder.title')" :subtitle="subtitle" show-range @open-filters="filterOpen = true">
            <template v-if="selected && !editing" #actions>
                <UiButton v-if="selected.mine" variant="secondary" size="sm" icon="sliders" @click="openSettings">{{ t('builder.settings') }}</UiButton>
                <UiButton v-if="selected.mine" variant="primary" size="sm" @click="startEditing">{{ t('builder.edit') }}</UiButton>
            </template>
        </PageHeader>

        <!-- The dashboards themselves, one press from each other, and a new one at their end. -->
        <nav v-if="(all.length || ['error', 'offline'].includes(list.state.value)) && !editing" class="boards" :aria-label="t('builder.dashboard')">
            <button v-for="row in all" :key="row.id" type="button" class="board" :aria-current="row.id === selectedId ? 'true' : null" @click="choose(row.id)">
                <bdi>{{ nameOf(row) }}</bdi><small v-if="row.is_default">{{ t('builder.isDefault') }}</small><small v-else-if="!row.mine">{{ t('builder.sharedBy', { name: row.owner ?? '' }) }}</small>
            </button>
            <button type="button" class="board board--new" @click="openCreate"><UiIcon name="plus" :size="16" />{{ t('builder.create') }}</button>
        </nav>

        <PageComing v-if="(list.blocked.value && !(editing && all.length)) || (list.state.value !== 'ready' && !all.length)" :state="list.blocked.value ? list.state.value : 'loading'" :rows="[120, 260]" @retry="list.load" />

        <!-- The templates did not come: one can still be begun from nothing. -->
        <StateBlock v-else-if="!all.length && !templates.length" state="empty" :title="t('builder.noneTitle')" :body="t('builder.noneBody')" :retryable="false">
            <UiButton variant="signal" @click="openCreate">{{ t('builder.create') }}</UiButton>
        </StateBlock>

        <!-- Nothing built yet: what each template brings, as so many parts, and one press makes it. -->
        <TileGrid v-else-if="!all.length" class="starts">
            <Tile v-for="(template, index) in templates" :key="template.key" class="start" :class="{ 'start--none': !template.widget_count, 'start--row': index > 0 }" :rank="index === 0 ? 'lead' : null" :wide="index === 0 ? 6 : 3" :tall="index === 0 ? 2 : 1" :title="nameIn(template)">
                <p v-if="index === 0" class="start__first">{{ t('builder.noneBody') }}</p>
                <PlanCells :count="template.widget_count" :hue="PLAN_HUES[index % PLAN_HUES.length]" />
                <p class="start__what">{{ locale === 'ar' ? template.description_ar : template.description }}</p>
                <template #foot>
                    <span class="start__count">{{ tn('builder.widgets', template.widget_count, { n: template.widget_count }) }}</span>
                    <UiButton :variant="index === 0 ? 'signal' : 'secondary'" size="sm" :aria-label="`${t('builder.start')}: ${nameIn(template)}`" @click="startFromTemplate(template.key)">{{ t('builder.start') }}</UiButton>
                </template>
            </Tile>
        </TileGrid>

        <template v-else>
            <!-- Said, not hidden: how much of this dashboard is closed to whoever is reading it. -->
            <AlertBanner v-if="!editing && refusedCount > 0" tone="info" :title="tn('builder.refusedTitle', refusedCount, { n: refusedCount })" :body="t('builder.refusedBody')" />

            <!-- What is being arranged stays there, with its acts, when its figures do not come: each part asks for its own. -->
            <PageComing v-if="rendered.blocked.value ? !editing : !answer" :state="rendered.blocked.value ? rendered.state.value : 'loading'" :rows="[120, 260]" @retry="rendered.load(selectedId)" />

            <!-- Arranging: what can be added at one side, the dashboard as it will be in the middle, and the settings of the chosen part at the other. -->
            <component :is="editing ? Workbench : 'div'" v-else class="canvas" v-bind="editing ? { label: t('builder.editingTitle'), toolsLabel: t('builder.addWidget'), handLabel: kindLabel(configuredSpec) || t('builder.configure'), hand: configured !== null } : {}" @update:hand="configIndex = null">
                <template v-if="editing" #bar>
                    <p class="canvas__said"><b>{{ t('builder.editingTitle') }}</b> {{ t('builder.editingBody') }}</p>
                    <span class="sr-only" role="status">{{ told }}</span>
                    <UiButton variant="ghost" @click="discard">{{ t('builder.discard') }}</UiButton>
                    <UiButton :variant="isChanged ? 'signal' : 'secondary'" :loading="saving" @click="saveLayout">{{ t('builder.save') }}</UiButton>
                </template>
                <template v-if="editing" #tools>
                    <p v-if="full" class="kinds__full">{{ t('builder.full', { n: limits.max_widgets }) }}</p>
                    <section v-for="shape in ['query', 'panel']" :key="shape" class="kinds">
                        <h3>{{ t(`builder.shape.${shape}`) }}</h3>
                        <button v-for="spec in kinds.filter((kind) => kind.shape === shape)" :key="spec.key" type="button" class="kind" :disabled="!spec.permitted || full" @click="addWidget(spec)">
                            <KindSketch :kind="spec.key" />
                            <span><b>{{ kindLabel(spec) }}</b><small v-if="!spec.permitted">{{ t('builder.closed') }}</small><small>{{ kindDescription(spec) }}</small></span>
                        </button>
                    </section>
                </template>
                <template v-if="configured" #hand>
                    <WidgetSettings :key="configured.id" :widget="configured" :spec="configuredSpec" :kinds="kinds" :metrics="metrics" :dimensions="dimensions" :grains="grains" :comparisons="comparisons" :limits="limits" @patch="patch" />
                    <UiButton class="kinds__done" @click="configIndex = null">{{ t('builder.done') }}</UiButton>
                </template>

                <!-- A part that is moved travels to its new place, so that the reader sees it is the one they moved. -->
                <TransitionGroup v-if="tiles.length" name="cells" tag="div" class="grid">
                    <div
                        v-for="tile in tiles" :key="tile.key" class="grid__cell" :class="[`grid__cell--w${spanOf(tile.config, limits.max_width ?? 4).width}`, `grid__cell--h${spanOf(tile.config, 4).height}`, { 'is-held': held === tile.key }]"
                        @dragover="over(tile, $event)" @drop.prevent="held = null"
                    >
                        <DashboardWidget
                            :widget="tile.widget" :spec="tile.spec" :editing="editing" :first="tile.index === 0" :last="tile.index === tiles.length - 1" :chosen="editing && configIndex === tile.index" v-bind="dress[tile.index]"
                            @edit="configIndex = configIndex === tile.index ? null : tile.index" @remove="remove(tile.index)" @move="step(tile, $event)" @hold="hold(tile, $event)" @drop="held = null"
                        />
                    </div>
                </TransitionGroup>
                <StateBlock v-else state="empty" :title="t('builder.emptyTitle')" :body="editing ? null : selected?.mine ? t('builder.emptyBody') : t('builder.emptyShared')" :retryable="false">
                    <UiButton v-if="selected?.mine && !editing" variant="signal" @click="startEditing">{{ t('builder.edit') }}</UiButton>
                </StateBlock>
            </component>
        </template>

        <!-- The dashboard's own settings, and the things that are done to a whole dashboard. -->
        <UiModal :open="settingsOpen" :title="t('builder.settings')" @close="settingsOpen = false">
            <div class="of-tile">
                <UiField :label="t('builder.name')" :error="errors.name?.[0]" for-id="dash-name" required>
                    <UiInput id="dash-name" v-model="form.name" :invalid="Boolean(errors.name)" />
                </UiField>

                <UiField :label="t('builder.nameAr')" for-id="dash-name-ar">
                    <UiInput id="dash-name-ar" v-model="form.name_ar" />
                </UiField>

                <UiField :label="t('builder.company')" :hint="t('builder.companyHint')" for-id="dash-company">
                    <UiSelect id="dash-company" v-model="form.company_id" :options="companyOptions" />
                </UiField>

                <UiSwitch v-model="form.shared" :label="t('builder.share')" />
                <p class="config__hint">{{ t('builder.shareHint') }}</p>

                <div class="config__acts">
                    <UiButton variant="secondary" size="sm" @click="duplicate">{{ t('builder.duplicate') }}</UiButton>
                    <UiButton v-if="selected?.template" variant="secondary" size="sm" @click="asked = 'reset'">
                        {{ t('builder.reset') }}
                    </UiButton>
                    <UiButton v-if="!selected?.is_default" variant="secondary" size="sm" @click="makeDefault">
                        {{ t('builder.makeDefault') }}
                    </UiButton>
                    <UiButton variant="danger-quiet" size="sm" @click="asked = 'delete'">{{ t('builder.delete') }}</UiButton>
                </div>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="settingsOpen = false">{{ t('builder.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" @click="saveSettings">{{ t('builder.save') }}</UiButton>
            </template>
        </UiModal>

        <!-- Asked once, with what follows from it. -->
        <UiModal :open="asked !== null" size="sm" :title="asked === 'reset' ? t('builder.reset') : t('builder.delete')" @close="asked = null">
            <p class="asked">{{ asked === 'reset' ? t('builder.resetConfirm') : t('builder.deleteConfirm', { name: nameOf(selected) }) }}</p>
            <template #footer>
                <UiButton variant="ghost" @click="asked = null">{{ t('builder.cancel') }}</UiButton>
                <UiButton variant="danger" @click="asked === 'reset' ? reset() : destroy()">{{ asked === 'reset' ? t('builder.reset') : t('builder.delete') }}</UiButton>
            </template>
        </UiModal>

        <!-- A new dashboard, from a template or from nothing: what each brings is seen before it is chosen. -->
        <UiModal :open="createOpen" :size="fromPattern ? 'md' : 'lg'" :title="t('builder.create')" @close="createOpen = false">
            <div class="of-tile">
                <div class="choices" :class="{ 'choices--one': fromPattern }" role="group" :aria-label="t('builder.template')">
                    <component
                        :is="fromPattern ? 'div' : 'button'" v-for="(template, index) in templates" v-show="!fromPattern || template.key === newForm.template" :key="template.key" class="choice"
                        v-bind="fromPattern ? {} : { type: 'button', 'aria-pressed': newForm.template === template.key ? 'true' : 'false', onClick: () => { newForm.template = template.key; } }"
                    >
                        <PlanCells :count="template.widget_count" :hue="PLAN_HUES[index % PLAN_HUES.length]" />
                        <b>{{ nameIn(template) }}</b><small>{{ locale === 'ar' ? template.description_ar : template.description }}</small>
                    </component>
                </div>
                <div class="config__row">
                    <UiField :label="t('builder.name')" :error="errors.name?.[0]" for-id="new-name">
                        <UiInput id="new-name" v-model="newForm.name" :placeholder="nameIn(templates.find((template) => template.key === newForm.template))" :invalid="Boolean(errors.name)" />
                    </UiField>
                    <UiField :label="t('builder.company')" :hint="t('builder.companyHint')" for-id="new-company">
                        <UiSelect id="new-company" v-model="newForm.company_id" :options="companyOptions" />
                    </UiField>
                </div>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="createOpen = false">{{ t('builder.cancel') }}</UiButton>
                <UiButton variant="signal" :loading="saving" @click="create">{{ t('builder.start') }}</UiButton>
            </template>
        </UiModal>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.boards { display: flex; gap: var(--space-1); overflow-x: auto; scrollbar-width: none; }
.board { display: flex; flex: none; align-items: baseline; gap: var(--space-2); min-block-size: 44px; padding: 0 var(--space-4); align-content: center; align-items: center; border: 0; border-radius: var(--corner-pill); background: var(--tile); color: var(--text-2); font: inherit; font-size: var(--type-2); cursor: pointer; }
.board small { font-size: var(--type-0); opacity: 0.8; }
.board:hover { color: var(--text); }
.board[aria-current='true'] { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
.board--new { background: none; box-shadow: inset 0 0 0 1.5px var(--line); }

.start__first { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); max-inline-size: 26ch; }
.start > :deep(.tile__body) { gap: var(--space-3); }
.start :deep(.plan) { flex: 1; }
.start__what { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.start :deep(.tile__foot) { display: flex; align-items: center; gap: var(--space-3); }
.start__count { margin-inline-end: auto; font-size: var(--type-1); color: var(--text-2); }

.canvas.bench :deep(.bench__piece) { container-type: inline-size; padding: var(--space-3); background: var(--ground); }
.canvas__said { flex: 1 1 320px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.canvas__said b { font-weight: var(--weight-name); color: var(--text); }
.kinds { display: grid; gap: var(--space-1); }
.kinds + .kinds { margin-block-start: var(--space-5); }
.kinds h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.kinds__full { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--watch); }
.kinds__done { inline-size: 100%; margin-block-start: var(--space-5); }
.kind { display: grid; grid-template-columns: 60px minmax(0, 1fr); align-items: center; gap: var(--space-3); padding: var(--space-2); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.kind:hover:not(:disabled) { background: var(--up); }
.kind:disabled { opacity: 0.5; cursor: default; }
.kind > .sketch { inline-size: 60px; block-size: 36px; color: var(--violet-ink); }
.kind b { display: block; font-size: var(--type-1); font-weight: var(--weight-name); }
.kind small { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }

/* Four columns, and a part takes as many as it asked for. In a narrower window it takes what there is. */
.grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-auto-rows: minmax(156px, auto); gap: var(--space-2); }
.grid__cell { display: grid; min-inline-size: 0; }
.grid__cell > :deep(*) { grid-column: auto !important; }
.grid__cell--w2 { grid-column: span 2; }
.grid__cell--w3 { grid-column: span 3; }
.grid__cell--w4 { grid-column: 1 / -1; }
.grid__cell--h2 { grid-row: span 2; }
.grid__cell--h3 { grid-row: span 3; }
.grid__cell.is-held { opacity: 0.35; }
.cells-move { transition: transform var(--time-base) var(--spring); }
/* Between what can be added and the settings of a part, the dashboard itself may be narrower than its window. */
@container (max-width: 640px) { .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .grid__cell--w3 { grid-column: 1 / -1; } }
@media (max-width: 1100px) { .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .grid__cell--w3 { grid-column: 1 / -1; } }
@media (max-width: 640px) { .grid { grid-template-columns: minmax(0, 1fr); grid-auto-rows: auto; } .grid__cell { grid-column: 1 / -1; grid-row: auto; } }
@media (prefers-reduced-motion: reduce) { .cells-move { transition: none; } }

.of-tile { display: grid; gap: var(--space-4); }
.config__row { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--space-4); }
.config__hint, .asked { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asked { font-size: var(--type-2); }
.config__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.choices { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: var(--space-2); }
.choice { display: grid; align-content: start; gap: var(--space-1); padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: var(--up); color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.choice b { margin-block-start: var(--space-1); font-weight: var(--weight-name); }
.choice small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.choice[aria-pressed='true'] { box-shadow: inset 0 0 0 3px var(--signal); }
/* The one already chosen is said, and no longer asked. */
.choices--one { grid-template-columns: minmax(0, 1fr); }
.choices--one .choice { box-shadow: none; cursor: default; }
/* In a small window a pattern is a row: its parts small at the end of it, its words beside them, and its act under both. */
@media (max-width: 640px) {
    .start--row > :deep(.tile__body) { display: grid; grid-template-columns: minmax(0, 1fr) 88px; align-items: start; }
    .start--row :deep(.plan) { order: 2; min-block-size: 48px; }
    .start--row :deep(.plan i), .choice :deep(.plan i) { min-block-size: 20px; }
    .choice { grid-template-columns: minmax(0, 1fr) 88px; column-gap: var(--space-3); }
    .choice > :deep(.plan) { grid-column: 2; grid-row: 1 / span 2; min-block-size: 48px; align-self: start; }
}
</style>
