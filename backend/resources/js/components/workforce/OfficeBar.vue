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
import UiField from '../UiField.vue';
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
import UiIcon from '../UiIcon.vue';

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
    <UiField
      v-if="isAboutAnOffice" class="bar__one" :label="word('office')" :for-id="officeId"
      :hint="isGroup ? word('groupOf', { companies: formatList(store.office.companies.map((one) => asWritten(nameOf(one))), locale) }) : null"
    >
      <UiSelect :id="officeId" :model-value="keyOf(store.office)" :options="options" @update:model-value="choose" />
    </UiField>
    <UiField v-if="takes.length > 0" class="bar__one" :label="word('shownFor')" :for-id="shownId">
      <button :id="shownId" type="button" class="bar__open" aria-haspopup="dialog" :title="word('change')" @click="narrowing = true">
        <span class="bar__words"><template v-for="(one, index) in words" :key="index">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}<bdi>{{ one }}</bdi></template></span>
        <UiIcon class="bar__caret" name="down" :size="14" />
      </button>
    </UiField>
    <div v-if="isAboutAnOffice && store.openId !== null" class="bar__acts">
      <SegmentedTabs v-if="page.drawn" :model-value="store.view" :options="views" :aria-label="word('views.label')" @update:model-value="store.setView" />
      <KeptViews :page="page" />
    </div>

    <OfficeSheet v-if="narrowing" :takes="takes" :choices="choices" @close="narrowing = false" />
  </section>
</template>

<style scoped>
.bar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: var(--space-2) var(--space-4);
    max-width: 1320px;
    margin: 0 auto;
    padding: var(--space-3) var(--space-4) 0;
}
/* Over a page that is a picture, which takes the width there is. */
.bar--wide { max-width: 1760px; }
.bar--wide :deep(.field__hint) { color: var(--hq-muted); }
.bar__one { flex: 1 1 220px; max-width: 420px; }
/* Beside the two lists and not beside their labels. */
.bar__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-5); }
/* The same boundary, height and ink as `UiSelect`, which it stands beside. */
.bar__open {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
    width: 100%;
    min-height: 38px;
    padding: var(--space-2) var(--space-3);
    font: inherit;
    text-align: start;
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-control);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.bar__words { min-width: 0; overflow-wrap: anywhere; }
.bar__caret { flex: none; color: var(--text-muted); }
/* Too narrow for all of it in one line, so the acts stand in a line of their own. */
@media (max-width: 1259px) { .bar__acts { flex-basis: 100%; margin-block-start: 0; } }
/* On a phone the saved views stand at the end of the line that names the office, and the page begins sooner. */
@media (max-width: 599px) {
    .bar { position: relative; padding-block-start: var(--space-2); }
    .bar__one { flex-basis: 100%; max-width: none; gap: var(--space-1); }
    .bar__one:first-child :deep(.field__label) { display: flex; align-items: center; min-height: 34px; }
    .bar__acts:not(:has(.seg)) { flex-basis: 0; gap: 0; }
    .bar__acts > :last-child { position: absolute; inset-block-start: 8px; inset-inline-end: 16px; }
    .bar__acts > :last-child :deep(> .btn) { min-height: 34px; padding-inline: var(--space-2); font-size: var(--type-1); color: var(--brand-ink); background: none; border-color: transparent; }
}
@media (max-width: 599px) {
    /* The picture comes sooner where both lists stand in one line and the acts in the next. */
    .bar--wide .bar__one { flex: 1 1 calc(50% - 8px); min-width: 0; }
    .bar--wide .bar__one:first-child :deep(.field__label) { display: block; min-height: 0; }
    .bar--wide .bar__acts:not(:has(.seg)), .bar--wide .bar__acts { flex-flow: nowrap; flex-basis: 100%; justify-content: space-between; gap: var(--space-1); }
    .bar--wide .bar__acts > :last-child { position: static; flex: none; }
}
@media (min-width: 900px) { .bar { padding: var(--space-5) var(--space-6) 0; } }
</style>
