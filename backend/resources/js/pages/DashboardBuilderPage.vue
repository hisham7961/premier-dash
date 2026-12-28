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
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import DashboardWidget from '../components/DashboardWidget.vue';
import AlertBanner from '../components/AlertBanner.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiCard from '../components/UiCard.vue';
import UiField from '../components/UiField.vue';
import UiIcon from '../components/UiIcon.vue';
import UiInput from '../components/UiInput.vue';
import UiModal from '../components/UiModal.vue';
import UiSelect from '../components/UiSelect.vue';
import UiSwitch from '../components/UiSwitch.vue';
import { dashboards as api, intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore, RANGE_PRESETS, TAX_PRESENTATIONS } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { metricLabel } from '../lib/analysis.js';
import { formatFacts } from '../lib/format.js';
import { spanOf } from '../lib/widgets.js';
import { useI18n } from '../i18n/index.js';

/* Fetched by whoever chooses a part of a page of the connectivity center. */
const WhichPart = defineAsyncComponent(() => import('../components/enterprise/dashboard/WhichPart.vue'));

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
const addOpen = ref(false);
const settingsOpen = ref(false);
const createOpen = ref(false);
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

const answer = computed(() => rendered.data.value?.data ?? null);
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
        // The answer is to the SAVED question, and the draft is the one being written: the
        // size and the order come from the draft so a resize moves the tile at once, while
        // the figures stay the last ones the server actually answered.
        widget: answers.value.get(config.id) ?? { ...config, state: 'pending' },
        config,
        spec: specOf(config.kind),
    }));
});

const full = computed(() => draft.value.length >= (limits.value.max_widgets ?? 24));

const companyOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...auth.companies.map((company) => ({ value: String(company.id), label: company.display_name || company.name })),
]);

const currencyOptions = computed(() => {
    const codes = new Set();
    if (auth.reportingCurrency) codes.add(auth.reportingCurrency);
    auth.companies.forEach((company) => company.currency_code && codes.add(company.currency_code));
    return [
        { value: '', label: t('builder.followPage') },
        ...[...codes].sort().map((code) => ({ value: code, label: code })),
    ];
});

const presetOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...RANGE_PRESETS.map((key) => ({ value: key, label: t(`range.${key}`) })),
]);

const taxOptions = computed(() => [
    { value: '', label: t('builder.followPage') },
    ...TAX_PRESENTATIONS.map((id) => ({ value: id, label: t(`taxPresentation.${id}`) })),
]);

const comparisonOptions = computed(() =>
    comparisons.value.map((mode) => ({ value: mode.id, label: locale.value === 'ar' ? mode.ar : mode.en })),
);

const grainOptions = computed(() =>
    grains.value.map((grain) => ({ value: grain.id, label: locale.value === 'ar' ? grain.ar : grain.en })),
);

const dashboardOptions = computed(() =>
    all.value.map((row) => ({
        value: String(row.id),
        label: row.is_default ? `${nameOf(row)} (${t('builder.isDefault')})` : nameOf(row),
    })),
);

const subtitle = computed(() => {
    if (!selected.value) return t('builder.subtitle');

    const parts = [];
    if (!selected.value.mine) parts.push(t('builder.sharedBy', { name: selected.value.owner ?? '' }));
    if (selected.value.company) parts.push(selected.value.company.name);
    parts.push(tn('builder.widgets', selected.value.widget_count ?? 0, { n: selected.value.widget_count ?? 0 }));

    return formatFacts(parts, locale.value);
});

/* ---------------------------------------------------------------- loading */

async function openDashboard(id) {
    selectedId.value = id;
    editing.value = false;
    const payload = await api.show(id);
    savedLayout.value = payload?.data?.widgets ?? [];
    draft.value = JSON.parse(JSON.stringify(savedLayout.value));
    await rendered.load(id);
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
}

function move(index, delta) {
    const to = index + delta;
    if (to < 0 || to >= draft.value.length) return;
    const copy = [...draft.value];
    [copy[index], copy[to]] = [copy[to], copy[index]];
    draft.value = copy;
}

function remove(index) {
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
    addOpen.value = false;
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

/** The kinds this widget could become without throwing away what it is already asking. */
const swapOptions = computed(() => {
    const widget = configured.value;
    const spec = configuredSpec.value;
    if (!widget || !spec || spec.shape !== 'query') return [];

    const chosen = widget.metrics?.length ?? 0;
    const grouped = widget.dimensions?.length ?? 0;

    return kinds.value
        .filter((candidate) => candidate.shape === 'query' && candidate.permitted)
        .filter(
            (candidate) =>
                chosen >= candidate.metrics[0]
                && chosen <= candidate.metrics[1]
                && grouped >= candidate.dimensions[0]
                && grouped <= candidate.dimensions[1],
        )
        .map((candidate) => ({ value: candidate.key, label: kindLabel(candidate) }));
});

/*
 * Ninety-odd figures is a catalogue, not a menu. The chips are searchable and the list is
 * capped so that the period, the comparison and the size stay reachable without scrolling
 * past every metric the product has.
 */
const metricSearch = ref('');

const metricGroups = computed(() => {
    const term = metricSearch.value.trim().toLowerCase();
    const groups = new Map();

    metrics.value.forEach((metric) => {
        const matches = term === ''
            || metric.id.includes(term)
            || String(metric.label ?? '').toLowerCase().includes(term)
            || String(metric.label_ar ?? '').includes(metricSearch.value.trim());

        if (!matches) return;
        if (!groups.has(metric.group)) groups.set(metric.group, []);
        groups.get(metric.group).push(metric);
    });

    return [...groups.entries()].map(([id, items]) => ({ id, label: t(`metricGroup.${id}`, {}, id), items }));
});

/** A grouping every chosen figure is recorded against. Said here rather than refused later. */
const offeredDimensions = computed(() => {
    const widget = configured.value;
    if (!widget) return [];

    return dimensions.value.map((dimension) => {
        const missing = (widget.metrics ?? []).filter(
            (id) => !metrics.value.find((metric) => metric.id === id)?.dimensions?.includes(dimension.id),
        );

        return {
            ...dimension,
            offered: missing.length === 0,
            why: missing.length ? t('builder.notRecordedFor', { n: missing.length }) : null,
        };
    });
});

const sortOptions = computed(() => {
    const widget = configured.value;
    if (!widget) return [];

    return [
        { value: '', label: t('builder.sortDefault') },
        ...(widget.metrics ?? []).map((id) => ({
            value: id,
            label: metricLabel(metrics.value.find((metric) => metric.id === id), locale.value) || id,
        })),
    ];
});

const sizeOptions = computed(() => ({
    width: Array.from({ length: limits.value.max_width ?? 4 }, (_, i) => ({
        value: String(i + 1),
        label: tn('builder.columns', i + 1, { n: i + 1 }),
    })),
    height: Array.from({ length: limits.value.max_height ?? 3 }, (_, i) => ({
        value: String(i + 1),
        label: tn('builder.rows', i + 1, { n: i + 1 }),
    })),
}));

function patch(changes) {
    if (configIndex.value === null) return;
    const copy = [...draft.value];
    copy[configIndex.value] = { ...copy[configIndex.value], ...changes };
    draft.value = copy;
}

function toggleMetric(id) {
    const widget = configured.value;
    const spec = configuredSpec.value;
    if (!widget || !spec) return;

    let chosen = [...(widget.metrics ?? [])];
    const at = chosen.indexOf(id);

    if (at >= 0) {
        if (chosen.length <= spec.metrics[0]) return;
        chosen.splice(at, 1);
    } else if (spec.metrics[1] === 1) {
        // A widget that holds exactly one figure should SWAP when another is picked. Refusing
        // the click because the single slot is taken reads as a broken control.
        chosen = [id];
    } else {
        if (chosen.length >= spec.metrics[1]) return;
        chosen.push(id);
    }

    patch({
        metrics: chosen,
        // Dropping a figure can make the chosen grouping or sort impossible; drop those with
        // it rather than sending a question the server will refuse.
        sort: chosen.includes(widget.sort) ? widget.sort : null,
        dimensions: (widget.dimensions ?? []).filter((dimension) =>
            chosen.every((metric) => metrics.value.find((m) => m.id === metric)?.dimensions?.includes(dimension)),
        ),
    });
}

function toggleDimension(id) {
    const widget = configured.value;
    const spec = configuredSpec.value;
    if (!widget || !spec) return;

    const chosen = [...(widget.dimensions ?? [])];
    const at = chosen.indexOf(id);

    if (at >= 0) {
        if (chosen.length <= spec.dimensions[0]) return;
        chosen.splice(at, 1);
    } else {
        if (chosen.length >= spec.dimensions[1]) return;
        chosen.push(id);
    }

    patch({ dimensions: chosen });
}

function setPreset(preset) {
    patch({ range: preset ? { preset } : null });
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
    createOpen.value = true;
}

function openCreate() {
    newForm.value = { name: '', name_ar: '', template: templates.value[0]?.key ?? 'blank', company_id: '' };
    errors.value = {};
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

async function reset() {
    if (!window.confirm(t('builder.resetConfirm'))) return;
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
    if (!window.confirm(t('builder.deleteConfirm', { name: nameOf(selected.value) }))) return;
    await api.remove(selected.value.id);
    settingsOpen.value = false;
    editing.value = false;
    await reloadList({ keep: false });
    ui.toast(t('builder.deleted'), 'success');
}
</script>

<template>
    <PageBody>
        <PageHeader
            :title="selected ? nameOf(selected, t('builder.title')) : t('builder.title')"
            :subtitle="subtitle"
            show-range
            @open-filters="filterOpen = true"
        >
            <template #actions>
                <div class="head">
                    <UiSelect
                        v-if="all.length > 1"
                        class="head__pick"
                        :model-value="String(selectedId ?? '')"
                        :options="dashboardOptions"
                        :aria-label="t('builder.dashboard')"
                        @update:model-value="openDashboard(Number($event))"
                    />

                    <template v-if="selected">
                        <UiButton v-if="!editing && selected.mine" variant="secondary" size="sm" @click="startEditing">
                            {{ t('builder.edit') }}
                        </UiButton>

                        <template v-if="editing">
                            <UiButton variant="secondary" size="sm" :disabled="full" @click="addOpen = true">
                                {{ t('builder.addWidget') }}
                            </UiButton>
                            <UiButton variant="ghost" size="sm" @click="discard">{{ t('builder.discard') }}</UiButton>
                            <UiButton variant="primary" size="sm" :loading="saving" @click="saveLayout">
                                {{ t('builder.save') }}
                            </UiButton>
                        </template>

                        <button
                            v-if="selected.mine"
                            type="button"
                            class="head__tool"
                            :title="t('builder.settings')"
                            @click="openSettings"
                        >
                            <UiIcon name="sliders" :size="15" />
                            <span class="sr-only">{{ t('builder.settings') }}</span>
                        </button>
                    </template>

                    <button type="button" class="head__tool" :title="t('builder.create')" @click="openCreate">
                        <UiIcon name="plus" :size="15" />
                        <span class="sr-only">{{ t('builder.create') }}</span>
                    </button>
                </div>
            </template>
        </PageHeader>

        <StateBlock v-if="list.blocked.value" :state="list.state.value" @retry="list.load" />
        <StateBlock v-else-if="list.isLoading.value && !all.length" state="loading" :rows="4" />

        <!-- Nothing built yet: the templates, named and sized, rather than an empty grid. -->
        <UiCard v-else-if="!all.length" :title="t('builder.noneTitle')" :subtitle="t('builder.noneBody')">
            <div class="templates">
                <button
                    v-for="template in templates"
                    :key="template.key"
                    type="button"
                    class="template"
                    @click="startFromTemplate(template.key)"
                >
                    <span class="template__name">{{ locale === 'ar' ? template.label_ar : template.label }}</span>
                    <span class="template__body">{{ locale === 'ar' ? template.description_ar : template.description }}</span>
                    <span class="template__count">{{ tn('builder.widgets', template.widget_count, { n: template.widget_count }) }}</span>
                </button>
            </div>
        </UiCard>

        <template v-else>
            <AlertBanner
                v-if="editing"
                tone="info"
                :title="t('builder.editingTitle')"
                :body="t('builder.editingBody')"
            />

            <!-- Said, not hidden: how much of this dashboard is closed to whoever is reading it. -->
            <AlertBanner
                v-else-if="refusedCount > 0"
                tone="info"
                :title="tn('builder.refusedTitle', refusedCount, { n: refusedCount })"
                :body="t('builder.refusedBody')"
            />

            <StateBlock v-if="rendered.blocked.value" :state="rendered.state.value" @retry="rendered.load(selectedId)" />
            <StateBlock v-else-if="rendered.isLoading.value && !answer" state="loading" :rows="6" />

            <!--
                While the dashboard is being edited, a widget that is moved travels to its new
                cell rather than appearing there: the reader has to be able to see that the
                thing that moved is the thing they moved.
            -->
            <TransitionGroup v-else-if="tiles.length" name="cells" tag="div" class="grid">
                <div
                    v-for="tile in tiles"
                    :key="tile.key"
                    class="grid__cell"
                    :class="[
                        `grid__cell--w${spanOf(tile.config, limits.max_width ?? 4).width}`,
                        `grid__cell--h${spanOf(tile.config, 4).height}`,
                    ]"
                >
                    <DashboardWidget
                        :widget="tile.widget"
                        :spec="tile.spec"
                        :editing="editing"
                        :first="tile.index === 0"
                        :last="tile.index === tiles.length - 1"
                        @edit="configIndex = tile.index"
                        @remove="remove(tile.index)"
                        @move="move(tile.index, $event)"
                    />
                </div>
            </TransitionGroup>

            <StateBlock
                v-else
                state="empty"
                :title="t('builder.emptyTitle')"
                :body="selected?.mine ? t('builder.emptyBody') : t('builder.emptyShared')"
            />
        </template>

        <!-- Which widget to add. Kinds the reader may not use are listed and said to be closed. -->
        <UiModal :open="addOpen" :title="t('builder.addTitle')" size="lg" @close="addOpen = false">
            <div class="kinds">
                <section v-for="shape in ['query', 'panel']" :key="shape" class="kinds__group">
                    <h3 class="kinds__heading">{{ t(`builder.shape.${shape}`) }}</h3>
                    <div class="kinds__row">
                        <button
                            v-for="spec in kinds.filter((kind) => kind.shape === shape)"
                            :key="spec.key"
                            type="button"
                            class="kind"
                            :class="{ 'kind--off': !spec.permitted }"
                            :disabled="!spec.permitted || full"
                            @click="addWidget(spec)"
                        >
                            <span class="kind__name">{{ kindLabel(spec) }}</span>
                            <span class="kind__body">{{ kindDescription(spec) }}</span>
                            <StatusChip v-if="!spec.permitted" tone="neutral" :label="t('builder.closed')" />
                        </button>
                    </div>
                </section>
                <p v-if="full" class="kinds__full">{{ t('builder.full', { n: limits.max_widgets }) }}</p>
            </div>
        </UiModal>

        <!-- One widget's own question. -->
        <UiModal
            :open="configured !== null"
            :title="kindLabel(configuredSpec) || t('builder.configure')"
            size="lg"
            @close="configIndex = null"
        >
            <div v-if="configured" class="config">
                <div class="config__row">
                    <UiField :label="t('builder.titleLabel')" for-id="widget-title">
                        <UiInput
                            id="widget-title"
                            :model-value="configured.title ?? ''"
                            :placeholder="kindLabel(configuredSpec)"
                            @update:model-value="patch({ title: $event || null })"
                        />
                    </UiField>
                    <UiField :label="t('builder.titleArLabel')" for-id="widget-title-ar">
                        <UiInput
                            id="widget-title-ar"
                            :model-value="configured.title_ar ?? ''"
                            @update:model-value="patch({ title_ar: $event || null })"
                        />
                    </UiField>
                </div>

                <WhichPart v-if="configured.kind === 'enterprise_view'" :view="configured.view ?? null" :block="configured.block ?? null" @choose="patch($event)" />

                <template v-if="configuredSpec?.shape === 'query'">
                    <section class="config__group">
                        <h3 class="config__heading">
                            {{ t('builder.figures') }}
                            <span class="config__count">
                                {{ (configured.metrics ?? []).length }}/{{ configuredSpec.metrics[1] }}
                            </span>
                        </h3>
                        <UiInput
                            :model-value="metricSearch"
                            :placeholder="t('builder.findFigure')"
                            @update:model-value="metricSearch = $event"
                        />
                        <div class="config__scroll">
                        <div v-for="group in metricGroups" :key="group.id" class="chips">
                            <p class="chips__label">{{ group.label }}</p>
                            <div class="chips__row">
                                <button
                                    v-for="metric in group.items"
                                    :key="metric.id"
                                    type="button"
                                    class="chip"
                                    :class="{ 'chip--on': (configured.metrics ?? []).includes(metric.id) }"
                                    :aria-pressed="(configured.metrics ?? []).includes(metric.id) ? 'true' : 'false'"
                                    :title="locale === 'ar' ? metric.description_ar : metric.description"
                                    @click="toggleMetric(metric.id)"
                                >
                                    {{ metricLabel(metric, locale) }}
                                </button>
                            </div>
                        </div>
                        <p v-if="!metricGroups.length" class="config__hint">{{ t('builder.noFigure') }}</p>
                        </div>
                    </section>

                    <section v-if="configuredSpec.dimensions[1] > 0" class="config__group">
                        <h3 class="config__heading">
                            {{ t('builder.grouping') }}
                            <span class="config__count">
                                {{ (configured.dimensions ?? []).length }}/{{ configuredSpec.dimensions[1] }}
                            </span>
                        </h3>
                        <div class="chips__row">
                            <button
                                v-for="dimension in offeredDimensions"
                                :key="dimension.id"
                                type="button"
                                class="chip"
                                :class="{
                                    'chip--on': (configured.dimensions ?? []).includes(dimension.id),
                                    'chip--off': !dimension.offered,
                                }"
                                :disabled="!dimension.offered"
                                :title="dimension.why ?? undefined"
                                @click="toggleDimension(dimension.id)"
                            >
                                {{ locale === 'ar' ? dimension.label_ar : dimension.label }}
                            </button>
                        </div>
                    </section>
                </template>

                <div class="config__row">
                    <UiField v-if="swapOptions.length > 1" :label="t('builder.kindLabel')">
                        <UiSelect
                            :model-value="configured.kind"
                            :options="swapOptions"
                            @update:model-value="patch({ kind: $event })"
                        />
                    </UiField>

                    <UiField :label="t('builder.period')" :hint="t('builder.periodHint')">
                        <UiSelect
                            :model-value="configured.range?.preset ?? ''"
                            :options="presetOptions"
                            @update:model-value="setPreset($event)"
                        />
                    </UiField>

                    <UiField v-if="configuredSpec?.grain" :label="t('builder.bucket')">
                        <UiSelect
                            :model-value="configured.grain ?? 'month'"
                            :options="grainOptions"
                            @update:model-value="patch({ grain: $event })"
                        />
                    </UiField>

                    <template v-if="configuredSpec?.shape === 'query'">
                        <UiField :label="t('builder.compare')">
                            <UiSelect
                                :model-value="configured.compare ?? 'none'"
                                :options="comparisonOptions"
                                @update:model-value="patch({ compare: $event })"
                            />
                        </UiField>

                        <UiField :label="t('builder.tax')">
                            <UiSelect
                                :model-value="configured.tax ?? ''"
                                :options="taxOptions"
                                @update:model-value="patch({ tax: $event || null })"
                            />
                        </UiField>

                        <UiField :label="t('builder.currency')">
                            <UiSelect
                                :model-value="configured.currency ?? ''"
                                :options="currencyOptions"
                                @update:model-value="patch({ currency: $event || null })"
                            />
                        </UiField>

                        <UiField v-if="configuredSpec.dimensions[1] > 0" :label="t('builder.sortBy')">
                            <UiSelect
                                :model-value="configured.sort ?? ''"
                                :options="sortOptions"
                                @update:model-value="patch({ sort: $event || null })"
                            />
                        </UiField>

                        <UiField v-if="configured.sort" :label="t('builder.direction')">
                            <UiSelect
                                :model-value="configured.direction ?? 'desc'"
                                :options="[
                                    { value: 'desc', label: t('builder.highestFirst') },
                                    { value: 'asc', label: t('builder.lowestFirst') },
                                ]"
                                @update:model-value="patch({ direction: $event })"
                            />
                        </UiField>

                        <UiField v-if="configuredSpec.dimensions[1] > 0" :label="t('builder.rowsLabel')">
                            <UiSelect
                                :model-value="String(configured.limit ?? 10)"
                                :options="[5, 10, 20, 50].map((n) => ({ value: String(n), label: String(n) }))"
                                @update:model-value="patch({ limit: Number($event) })"
                            />
                        </UiField>
                    </template>

                    <UiField :label="t('builder.width')">
                        <UiSelect
                            :model-value="String(configured.width ?? 1)"
                            :options="sizeOptions.width"
                            @update:model-value="patch({ width: Number($event) })"
                        />
                    </UiField>

                    <UiField :label="t('builder.height')">
                        <UiSelect
                            :model-value="String(configured.height ?? 1)"
                            :options="sizeOptions.height"
                            @update:model-value="patch({ height: Number($event) })"
                        />
                    </UiField>
                </div>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="configIndex = null">{{ t('builder.done') }}</UiButton>
            </template>
        </UiModal>

        <!-- The dashboard's own settings, and the things that are done to a whole dashboard. -->
        <UiModal :open="settingsOpen" :title="t('builder.settings')" @close="settingsOpen = false">
            <div class="config">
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
                    <UiButton v-if="selected?.template" variant="secondary" size="sm" @click="reset">
                        {{ t('builder.reset') }}
                    </UiButton>
                    <UiButton v-if="!selected?.is_default" variant="secondary" size="sm" @click="makeDefault">
                        {{ t('builder.makeDefault') }}
                    </UiButton>
                    <UiButton variant="danger" size="sm" @click="destroy">{{ t('builder.delete') }}</UiButton>
                </div>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="settingsOpen = false">{{ t('builder.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" @click="saveSettings">{{ t('builder.save') }}</UiButton>
            </template>
        </UiModal>

        <!-- A new dashboard, from a template or from nothing. -->
        <UiModal :open="createOpen" :title="t('builder.create')" @close="createOpen = false">
            <div class="config">
                <UiField :label="t('builder.template')" for-id="new-template">
                    <UiSelect
                        id="new-template"
                        v-model="newForm.template"
                        :options="templates.map((template) => ({
                            value: template.key,
                            label: locale === 'ar' ? template.label_ar : template.label,
                        }))"
                    />
                </UiField>

                <p class="config__hint">
                    {{
                        locale === 'ar'
                            ? templates.find((template) => template.key === newForm.template)?.description_ar
                            : templates.find((template) => template.key === newForm.template)?.description
                    }}
                </p>

                <UiField :label="t('builder.name')" :error="errors.name?.[0]" for-id="new-name">
                    <UiInput
                        id="new-name"
                        v-model="newForm.name"
                        :placeholder="locale === 'ar'
                            ? templates.find((template) => template.key === newForm.template)?.label_ar
                            : templates.find((template) => template.key === newForm.template)?.label"
                        :invalid="Boolean(errors.name)"
                    />
                </UiField>

                <UiField :label="t('builder.company')" :hint="t('builder.companyHint')" for-id="new-company">
                    <UiSelect id="new-company" v-model="newForm.company_id" :options="companyOptions" />
                </UiField>
            </div>

            <template #footer>
                <UiButton variant="ghost" @click="createOpen = false">{{ t('builder.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" @click="create">{{ t('builder.create') }}</UiButton>
            </template>
        </UiModal>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.head { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; }
.head__pick { min-width: 180px; }
.head__tool {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: var(--radius-md);
    background: var(--surface);
    color: var(--text-muted);
    cursor: pointer;
}
.head__tool:hover { color: var(--text); background: var(--up); }

/*
 * Four columns, and a widget spans as many as it asked for. A span wider than the grid is
 * clamped by the browser, which is what makes the same layout readable on a phone without a
 * second set of sizes stored per screen width.
 */
.grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: var(--space-3);
    /* Each tile keeps its own height: a signpost beside a chart should not be stretched into
       a tall empty box to match it. */
    align-items: start;
}
.grid__cell { min-width: 0; display: flex; }
.grid__cell > * { flex: 1; min-width: 0; }
.grid__cell--w2 { grid-column: span 2; }
.grid__cell--w3 { grid-column: span 3; }
.grid__cell--w4 { grid-column: span 4; }
.grid__cell--h2 { min-height: 260px; }
.grid__cell--h3 { min-height: 380px; }

/*
 * A span wider than the grid is NOT clamped: the browser adds implicit columns for it, which
 * is how a four-wide table in a one-column phone layout silently turned the whole page into
 * two uneven columns. Every span is therefore narrowed explicitly at each width.
 */
@media (max-width: 1100px) {
    .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .grid__cell--w4 { grid-column: span 3; }
}
@media (max-width: 860px) {
    .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .grid__cell--w3,
    .grid__cell--w4 { grid-column: span 2; }
}
/*
 * Two columns on a phone rather than one. Four figures stacked in a single column is most of
 * a screen of scrolling before the first chart; side by side they are one glance, which is
 * the whole point of a figure. Anything wider than a figure takes the full width.
 */
@media (max-width: 560px) {
    .grid { gap: var(--space-2); }
    .grid__cell--w3,
    .grid__cell--w4 { grid-column: span 2; }
    .grid__cell--h2,
    .grid__cell--h3 { min-height: 0; }
}

.templates { display: grid; gap: var(--space-2); grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
.template {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    padding: var(--space-3) var(--space-4);
    text-align: start;
    border-radius: var(--radius-lg);
    background: var(--up);
    cursor: pointer;
}
.template:hover { background: var(--body); }
.template__name { font-weight: 500; font-size: var(--type-1); color: var(--text); }
.template__body { font-size: var(--type-0); color: var(--text-muted); }
.template__count { font-size: var(--type-0); color: var(--text-subtle); }

.kinds { display: flex; flex-direction: column; gap: var(--space-4); }
.kinds__heading { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.kinds__row { display: grid; gap: var(--space-2); grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
.kinds__full { margin: 0; font-size: var(--type-0); color: var(--warning-text); }
.kind {
    display: flex;
    flex-direction: column;
    align-items: start;
    gap: var(--space-1);
    padding: var(--space-3) var(--space-3);
    text-align: start;
    border-radius: var(--radius-md);
    background: var(--up);
    cursor: pointer;
}
.kind:hover:not(:disabled) { background: var(--body); }
.kind:disabled { cursor: default; opacity: 0.75; }
.kind__name { font-weight: 500; font-size: var(--type-1); color: var(--text); }
.kind__body { font-size: var(--type-0); color: var(--text-muted); }

.config { display: flex; flex-direction: column; gap: var(--space-3); }
.config__row { display: grid; gap: var(--space-3); grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); }
.config__group { display: flex; flex-direction: column; gap: var(--space-2); }
.config__heading {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-2);
    margin: 0;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
.config__count { font-size: var(--type-0); color: var(--text-subtle); font-variant-numeric: tabular-nums; }
.config__hint { margin: 0; font-size: var(--type-0); color: var(--text-muted); }
.config__scroll {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    max-height: 250px;
    overflow-y: auto;
    padding-inline-end: var(--space-1);
}
.config__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-top: var(--space-1); border-top: 1px solid var(--border); }

.chips { display: flex; flex-direction: column; gap: var(--space-1); }
.chips__label { margin: 0; font-size: var(--type-0); color: var(--text-subtle); }
.chips__row { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.chip {
    padding: var(--space-1) var(--space-3);
    border-radius: var(--corner-pill);
    background: var(--up);
    color: var(--text-muted);
    font-size: var(--type-0);
    cursor: pointer;
}
.chip--on {
    background: var(--bone);
    color: var(--on-bone);
    font-weight: 500;
}
.chip--off { opacity: 0.45; cursor: default; }
</style>
