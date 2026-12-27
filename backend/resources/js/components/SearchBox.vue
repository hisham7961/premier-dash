<script setup>
/*
 * One search box: in the top bar over every record the reader may open, and in the legal center over
 * the records of the center. A page is found in it by its name in either language, before any record:
 * at once where this client names the page, and with the answer where only the server does.
 *
 * Three things it deliberately does not do. It does not show amounts, because every figure in
 * this product sits behind a field permission and a result list that printed a total would be
 * a second path to it. It does not hide a group the reader cannot search — it says so, because
 * an empty gap reads as "there are none" and that is a different, untrue statement. And it does
 * not search until there are two characters, because one character matches most of the mirror.
 */
import { inLocale } from '../lib/bilingual.js';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { search as searchApi } from '../api/endpoints.js';
import { pagesCalled } from '../lib/pagesByName.js';
import { hitAddress } from '../lib/searchHits.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** Whom to ask: every record, or those of one part of the application. */
    ask: { type: Function, default: searchApi.all },
    /** The pages it finds by name, from `useNamedPages()`: those this reader may open and no others. */
    pages: { type: Array, default: () => [] },
    /** Its own, because two can stand on one page. */
    name: { type: String, default: 'global-search' },
    label: { type: String, default: null },
    placeholder: { type: String, default: null },
    /** The answers push down what follows, where there is no page beside the box to lie over. */
    inline: { type: Boolean, default: false },
});

const router = useRouter();
const { t, tn, locale } = useI18n();

/*
 * What this business calls the things it is searching for — V3 §15. A retail install heads its
 * sales orders with its own word for a sale, and a services install heads its catalogue
 * "Services". The search box was the last place on the web writing these three words bare.
 *
 * `customer` has no entry because the group's label is the plural "Customers"/"العملاء" and the
 * registry declares only the singular; a key outside `TERM_KEYS` resolves to the default, so
 * passing an empty one for that group needs no branch here.
 */
const terminology = useTerminologyStore();

const SEARCH_TERMS = { order: 'orders', product: 'products' };
const groupLabel = (type) => terminology.term(SEARCH_TERMS[type] ?? '', t('search.groups.' + type));

/** A kind of record this client has no word for comes with the server's own. */
const headingOf = (group) => (group.label ? inLocale(group, 'label', locale.value) : groupLabel(group.type));

const term = ref('');
const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const records = ref([]);
/** Pages that only the server has a name for. */
const areas = ref([]);
const skipped = ref([]);
const active = ref(-1);
const box = ref(null);
const field = ref(null);

let timer = null;
let inflight = null;

/** More than this of one name is a word that everything is called by, and another word tells them apart. */
const PAGES_SHOWN = 6;

const called = computed(() => [...pagesCalled(props.pages, term.value), ...areas.value]
    .map(({ to, title, within }) => ({ id: to, to, title, subtitle: within })));
const groups = computed(() => [
    ...(called.value.length > 0 ? [{ type: 'page', total: called.value.length, results: called.value.slice(0, PAGES_SHOWN) }] : []),
    ...records.value,
]);

/** Every result, in display order, so the arrow keys can walk across group boundaries. */
const flat = computed(() =>
    groups.value.flatMap((group) => group.results.map((result) => ({ ...result, type: group.type, route: group.route }))),
);

const nothingFound = computed(
    () => !loading.value && !failed.value && term.value.trim().length >= 2 && flat.value.length === 0,
);

function reset() {
    records.value = [];
    areas.value = [];
    skipped.value = [];
    active.value = -1;
    failed.value = false;
}

async function run(query) {
    inflight = new AbortController();
    const { signal } = inflight;
    // The menu has asked already on most pages, and then nothing is asked again.
    terminology.load();

    try {
        const { data, meta } = await props.ask({ q: query, per_group: 5 }, signal);
        if (signal.aborted) return;
        records.value = data.groups;
        areas.value = data.pages ?? [];
        skipped.value = meta.skipped ?? [];
    } catch {
        if (signal.aborted) return;
        // A failed search says it failed. Showing an empty list would claim there is nothing
        // called that, which is not what happened.
        failed.value = true;
    }

    loading.value = false;
}

const filters = useFilterStore();

// The same words find other records in another company.
watch([term, () => filters.companies], ([value], [before]) => {
    clearTimeout(timer);
    inflight?.abort();
    // What the last words found is not what these find, and a row that is no longer on show must
    // not be opened by the arrow keys.
    reset();
    const query = value.trim();
    loading.value = query.length >= 2;
    if (!loading.value) return;

    if (value !== before) open.value = true;
    // Typing is faster than answering. Without this every keystroke is a scan of every kind of record.
    timer = setTimeout(() => run(query), 220);
});

function go(result) {
    open.value = false;
    term.value = '';
    reset();
    router.push(result.to ?? hitAddress(result));
}

function move(delta) {
    if (flat.value.length === 0) return;
    open.value = true;
    active.value = (active.value + delta + flat.value.length) % flat.value.length;
}

function onKeydown(event) {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (event.key === 'Enter') {
        if (active.value >= 0 && flat.value[active.value]) {
            event.preventDefault();
            go(flat.value[active.value]);
        }
    } else if (event.key === 'Escape') {
        open.value = false;
        active.value = -1;
    }
}

/** The index of a result within the flattened list, for highlighting and aria. */
function indexOf(groupIndex, resultIndex) {
    let index = resultIndex;
    for (let i = 0; i < groupIndex; i += 1) index += groups.value[i].results.length;
    return index;
}

function onDocumentPointerDown(event) {
    if (box.value && !box.value.contains(event.target)) open.value = false;
}

document.addEventListener('pointerdown', onDocumentPointerDown);

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    clearTimeout(timer);
    inflight?.abort();
});

async function focusField() {
    open.value = true;
    await nextTick();
    field.value?.focus();
}

defineExpose({ focusField });
</script>

<template>
    <div ref="box" class="search" :class="{ 'search--inline': inline }">
        <label class="search__label" :for="name">{{ label ?? t('search.label') }}</label>
        <input
            :id="name"
            ref="field"
            v-model="term"
            type="search"
            class="search__field"
            autocomplete="off"
            role="combobox"
            :aria-controls="`${name}-results`"
            :aria-expanded="open && (flat.length > 0 || nothingFound || failed)"
            :placeholder="placeholder ?? t('search.placeholder')"
            @focus="open = true"
            @keydown="onKeydown"
        />

        <div
            v-if="open && (loading || flat.length > 0 || nothingFound || failed || skipped.length > 0)"
            :id="`${name}-results`"
            class="search__panel"
            role="listbox"
        >
            <section v-for="(group, groupIndex) in groups" :key="group.type" class="search__group">
                <h3 class="search__heading">
                    {{ headingOf(group) }}
                    <span class="search__count">{{ group.total }}</span>
                </h3>
                <button
                    v-for="(result, resultIndex) in group.results"
                    :key="group.type + result.id"
                    type="button"
                    role="option"
                    class="search__hit"
                    :class="{ 'search__hit--active': active === indexOf(groupIndex, resultIndex) }"
                    :aria-selected="active === indexOf(groupIndex, resultIndex)"
                    @mouseenter="active = indexOf(groupIndex, resultIndex)"
                    @click="go({ ...result, route: group.route })"
                >
                    <span class="search__title">{{ result.title }}</span>
                    <span v-if="result.subtitle" class="search__sub">{{ result.subtitle }}</span>
                    <span v-if="result.date" class="datetime search__date">{{ result.date }}</span>
                </button>
                <p v-if="group.total > group.results.length" class="search__more">
                    {{ tn('search.more', group.total - group.results.length) }}
                </p>
            </section>

            <p v-if="loading" class="search__note">{{ t('search.searching') }}</p>
            <p v-else-if="failed" class="search__note search__note--bad">{{ t('search.failed') }}</p>
            <p v-else-if="nothingFound" class="search__note">
                {{ t('search.nothing', { term: term.trim() }) }}
            </p>

            <p v-if="skipped.length > 0" class="search__skipped">
                {{ t('search.skipped', { groups: skipped.map(headingOf).join(locale === 'ar' ? '، ' : ', ') }) }}
            </p>
        </div>
    </div>
</template>

<style scoped>
.search {
    position: relative;
    /*
     * It takes the slack, but it asks for a usable width first. With a plain `flex: 1` the
     * top bar squeezed it to 26px on a 414px phone — a search box too narrow to show a
     * single character — and pushed the rest of the bar off the side of the page.
     */
    flex: 1 1 180px;
    min-width: 0;
    max-width: 420px;
}
.search__label {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
.search__field {
    width: 100%;
    min-height: 34px;
    padding: var(--space-2) var(--space-3);
    /* The same boundary token as UiInput and UiSelect, so the three controls agree. */
    border: 1px solid var(--border-control);
    border-radius: var(--corner-pill);
    background: var(--surface-sunken);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
}
.search__field::placeholder { color: var(--text-subtle); }
.search__field:focus-visible {
    outline: 2px solid var(--brand-600);
    outline-offset: 1px;
    background: var(--surface);
}
.search__panel {
    position: absolute;
    inset-block-start: calc(100% + 8px);
    inset-inline-start: 0;
    /* As wide as the field, or as whoever draws a narrow field asks for. */
    width: var(--search-panel, 100%);
    max-height: min(70vh, 480px);
    overflow-y: auto;
    background: var(--surface-raised);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    box-shadow: var(--e3);
    padding: var(--space-2);
    z-index: 40;
}
.search__note {
    margin: 0;
    padding: var(--space-3) var(--space-2);
    font-size: var(--type-1);
    color: var(--text-muted);
}
.search__note--bad { color: var(--danger-text); }
.search__group + .search__group { margin-block-start: var(--space-2); }
.search__heading {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin: 0 0 var(--space-1);
    padding: var(--space-2) var(--space-2) var(--space-1);
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
}
.search__count {
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}
.search__hit {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 0 var(--space-2);
    width: 100%;
    text-align: start;
    border: 0;
    background: transparent;
    font: inherit;
    color: var(--text);
    padding: var(--space-2) var(--space-2);
    border-radius: var(--radius-sm);
    cursor: pointer;
}
.search__hit--active { background: var(--surface-sunken); }
.search__title {
    font-size: var(--type-1);
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.search__sub {
    grid-column: 1;
    font-size: var(--type-0);
    color: var(--text-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.search__date {
    grid-row: 1 / span 2;
    grid-column: 2;
    align-self: center;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.search__more,
.search__skipped {
    margin: 0;
    padding: var(--space-1) var(--space-2) var(--space-2);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.search__skipped {
    margin-block-start: var(--space-1);
    padding-block-start: var(--space-2);
    border-block-start: 1px solid var(--border);
}
.search--inline { max-width: none; }
.search--inline .search__panel {
    position: static;
    max-height: none;
    margin-block-start: var(--space-2);
    box-shadow: none;
}
@media (max-width: 640px) {
    .search { max-width: none; }
}
</style>
