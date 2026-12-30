<script setup>
/*
 * What is in view in the center, in one line above every page: the office, what the page is narrowed to,
 * which way it is read, and the views somebody saved. It offers only what the page being read follows.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import KeptViews from './KeptViews.vue';
import OfficeSheet from './OfficeSheet.vue';
import SegmentedTabs from '../SegmentedTabs.vue';
import UiSelect from '../UiSelect.vue';
import { workforce as api } from '../../api/workforce.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';
import { VIEWS, leavingAnOffice } from '../../lib/workforce/filters.js';
import { useFilterStore } from '../../stores/filters.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { keyOf, useWorkforceStore } from '../../stores/workforce.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The page being read, as its piece lists it. */
    page: { type: Object, required: true },
});

const { t, locale } = useI18n();
const filters = useFilterStore();
const store = useWorkforceStore();
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const [officeId, shownId] = [useId(), useId()];
const narrowing = ref(false);

const word = (key, values) => t(`workforce.shell.bar.${key}`, values);
const nameOf = (one) => inLocale(one, 'name', locale.value);
const isAboutAnOffice = computed(() => props.page.of === 'office');
const isGroup = computed(() => isAboutAnOffice.value && store.office?.kind === 'group');

/** An office by its name, a group as one, and in words whatever keeps it from opening. */
function told(one) {
    const name = one.kind === 'group' ? word('group', { name: nameOf(one) }) : nameOf(one);
    const why = one.why ?? null;
    const state = why !== null && why !== 'off' ? 'closed' : one.id === null ? 'none' : one.state;

    return state === 'on' ? name : word(`states.${state}`, { name });
}
const options = computed(() => store.offices.map((one) => ({ value: keyOf(one), label: told(one) })));

/** A record belongs to one office. In another one its list is opened, and not a record of the same number. */
async function choose(key) {
    if (key === keyOf(store.office)) return;
    const { id } = store.offices.find((one) => keyOf(one) === key);
    const list = id !== null && props.page.within && Object.keys(route.params).length > 0 ? opens({ name: props.page.within, query: { office: id } }) : null;
    // The address of the list chooses the office with it.
    if (list !== null) return router.push(list);
    // Whom a link narrowed the page to, or opened a form for, belongs to the office that is left.
    const query = leavingAnOffice(route.query);
    if (Object.keys(query).length < Object.keys(route.query).length) await router.replace({ query });
    store.choose(key);

    return null;
}

const takes = computed(() => props.page.takes.filter((name) => name !== 'entity' || isGroup.value));

/* The names of the departments and roles, asked for once somebody looks at them or one is chosen. */
const own = computed(() => takes.value.filter((name) => ['department', 'role'].includes(name)));
const isAsked = computed(() => store.openId !== null && own.value.length > 0 && (narrowing.value || own.value.some((name) => store.valueOf(name) !== null)));
const choices = useResource((signal) => api.choices(store.openId, signal), { ready: () => isAsked.value });
let askedOf = null;
watch(() => [isAsked.value, store.openId], ([asked, id]) => {
    if (askedOf !== id) choices.clear();
    if (!asked || (askedOf === id && choices.state.value !== 'idle')) return;
    askedOf = id;
    choices.load();
}, { immediate: true, flush: 'sync' });

const nameIn = (list, value) => {
    const found = (list ?? []).find((one) => String(one.value ?? one.id) === String(value));

    return found ? nameOf(found) : word('chosen');
};

/** Each choice in words. Where none is made, that nothing is left out. */
const words = computed(() => {
    const said = takes.value.map((name) => {
        const value = store.valueOf(name);
        if (name === 'days') return filters.isCustom ? `${formatDate(filters.start, locale.value)} – ${formatDate(filters.end, locale.value)}` : t(`range.${filters.range}`);
        if (value === null) return null;

        return nameIn(name === 'entity' ? store.office.companies : choices.data.value?.data?.[name], value);
    }).filter(Boolean);

    return said.length > 0 ? said : [word('everybody')];
});

const views = computed(() => VIEWS.map((value) => ({ value, label: word(`views.${value}`) })));
</script>

<template>
  <section class="bar" :class="{ 'bar--wide': page.drawn }" :aria-label="word('label')">
    <div v-if="isAboutAnOffice" class="bar__one">
      <div class="bar__pill"><label :for="officeId">{{ word('office') }}</label><UiSelect :id="officeId" :model-value="keyOf(store.office)" :options="options" @update:model-value="choose" /><span aria-hidden="true" class="bar__caret bar__caret--over" /></div>
      <p v-if="isGroup" class="bar__what">{{ word('groupOf', { companies: formatList(store.office.companies.map((one) => asWritten(nameOf(one))), locale) }) }}</p>
    </div>
    <div v-if="takes.length > 0" class="bar__one bar__pill">
      <label :for="shownId">{{ word('shownFor') }}</label>
      <button :id="shownId" type="button" class="bar__open" aria-haspopup="dialog" :title="word('change')" @click="narrowing = true">
        <span class="bar__words"><template v-for="(one, index) in words" :key="index">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}<bdi>{{ one }}</bdi></template></span>
        <span aria-hidden="true" class="bar__caret" />
      </button>
    </div>
    <div v-if="isAboutAnOffice && store.openId !== null" class="bar__acts">
      <SegmentedTabs v-if="page.drawn" :model-value="store.view" :options="views" :aria-label="word('views.label')" @update:model-value="store.setView" />
      <KeptViews :page="page" />
    </div>

    <OfficeSheet v-if="narrowing" :takes="takes" :choices="choices" @close="narrowing = false" />
  </section>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); padding: var(--space-3) 0 0; }
.bar:not(.bar--wide) { padding-block-end: var(--space-2); }
.bar__one { min-width: 0; }
.bar__what { margin: var(--space-1) var(--space-4) 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
/* A name and what is chosen under it, in one line. */
.bar__pill { display: flex; align-items: center; min-width: 0; min-height: 44px; padding-inline-start: var(--space-4); color: var(--text); background: var(--surface); border-radius: var(--corner-pill); }
.bar__pill label { flex: none; font-size: var(--type-1); color: var(--text-3); }
.bar__pill :deep(select), .bar__open { flex: 1; min-width: 0; min-height: 44px; font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); text-align: start; color: var(--text); background-color: transparent; border: 0; border-radius: var(--corner-pill); box-shadow: none; cursor: pointer; }
.bar__open { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding: var(--space-2) var(--space-3); }
.bar__pill:hover { background: var(--up); }
.bar__pill:has(:focus-visible) { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
.bar__pill :focus-visible { outline: none; }
.bar__words { min-width: 0; overflow-wrap: anywhere; }
.bar__caret { flex: none; inline-size: 7px; block-size: 7px; margin-inline: var(--space-1) var(--space-2); margin-block-start: calc(-1 * var(--space-1)); border: solid var(--text-3); border-width: 0 1.8px 1.8px 0; rotate: 45deg; }
.bar__caret--over { display: none; }
.bar__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); min-height: 44px; margin-inline-start: auto; }
@media (max-width: 899px) { .bar { padding-inline: var(--space-4); } }
@media (max-width: 599px) {
    /* The office and what the page is narrowed to share a row. A long name goes on in a second line, and the mark stands beside it. */
    .bar { align-items: stretch; }
    .bar__one { flex: 5 1 0; }
    .bar__one.bar__pill { flex: 3 1 0; }
    .bar__one > .bar__pill { height: 100%; }
    .bar__one:only-of-type { flex: 1 1 100%; }
    .bar__pill { flex-wrap: wrap; padding: var(--space-2) 0 0 0; border-radius: var(--corner-tile); }
    .bar__pill label { flex-basis: 100%; padding-inline: var(--space-4); font-size: var(--type-0); line-height: var(--leading-body); }
    .bar__pill { align-content: start; }
    .bar__pill :deep(select), .bar__open { min-height: 40px; padding-block: 0 var(--space-2); padding-inline: var(--space-4) var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); white-space: normal; }
    .bar__pill :deep(select) { padding-inline-end: var(--space-6); background-image: none; }
    .bar__pill :deep(select::picker-icon) { display: none; }
    .bar__pill:has(.bar__caret--over) { position: relative; }
    .bar__caret--over { display: block; position: absolute; inset-block-end: 24px; inset-inline-end: var(--space-3); pointer-events: none; }
    .bar__acts { flex: 1 1 100%; justify-content: space-between; }
}
</style>
