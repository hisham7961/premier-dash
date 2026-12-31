<script setup>
/*
 * What is in view in the center, in the command bar over every page: the office, what the page is narrowed to,
 * which way it is read, and the views somebody saved. It offers only what the page being read follows.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BarField from '../frame/BarField.vue';
import InBar from '../frame/InBar.vue';
import KeptViews from './KeptViews.vue';
import OfficeSheet from './OfficeSheet.vue';
import SegmentedTabs from '../SegmentedTabs.vue';
import UiIcon from '../UiIcon.vue';
import UiSelect from '../UiSelect.vue';
import { workforce as api } from '../../api/workforce.js';
import { asWritten, comma, inLocale, inOneLine } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';
import { VIEWS, leavingAnOffice } from '../../lib/workforce/filters.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { keyOf, useWorkforceStore } from '../../stores/workforce.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The page being read, as its piece lists it. */
    page: { type: Object, required: true },
    /** Which offices there are is still on its way: each choice has its place, as wide as the names of the reader's companies ask. */
    coming: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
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
const options = computed(() => (props.coming ? auth.companies.map((one) => ({ value: one.id, label: nameOf(one) })) : store.offices.map((one) => ({ value: keyOf(one), label: told(one) }))));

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

/** The hint under the pointer: all that is chosen, and that this is where it is changed. */
const shown = computed(() => `${inOneLine(words.value, locale.value)}. ${word('change')}`);

const views = computed(() => VIEWS.map((value) => ({ value, label: word(`views.${value}`) })));
</script>

<template>
  <section class="office" :aria-label="word('label')">
    <BarField v-if="isAboutAnOffice" :label="word('office')" :hint="isGroup ? word('groupOf', { companies: formatList(store.office.companies.map((one) => asWritten(nameOf(one))), locale) }) : null" :for-id="officeId" :coming="coming">
      <UiSelect :id="officeId" :disabled="coming" :model-value="keyOf(store.office)" :options="options" @update:model-value="choose" />
    </BarField>
    <BarField v-if="takes.length > 0" :label="word('shownFor')" :for-id="shownId" :coming="coming">
      <button :id="shownId" type="button" class="office__open" aria-haspopup="dialog" :title="shown" @click="narrowing = true">
        <span class="office__words"><template v-for="(one, index) in words" :key="index">{{ index > 0 ? comma(locale) : '' }}<bdi>{{ one }}</bdi></template></span>
        <UiIcon class="office__caret" name="down" :size="14" />
      </button>
    </BarField>
    <template v-if="isAboutAnOffice && (coming || store.openId !== null)">
      <InBar v-if="page.drawn" place="acts" :coming="coming"><SegmentedTabs :model-value="store.view" :options="views" :aria-label="word('views.label')" @update:model-value="store.setView" /></InBar>
      <InBar v-if="coming" place="kept" coming /><KeptViews v-else :page="page" :shows="words" />
    </template>

    <OfficeSheet v-if="narrowing" :takes="takes" :choices="choices" @close="narrowing = false" />
  </section>
</template>

<style scoped>
/* All of it stands in the command bar. In a small window it is in the row over the page, and the two ways to see the office stand under that. */
.office { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-inline: var(--space-4); }
.office__open { display: inline-flex; align-items: center; gap: var(--space-2); padding: 0 var(--space-4); cursor: pointer; }
/* What is chosen goes on in a second line like the name of the office beside it. What is longer than two lines is said by the hint and in the window it opens. */
.office__words { display: -webkit-box; padding-block: 1px; min-width: 0; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; text-align: start; line-height: var(--leading-tight); text-wrap: balance; }
.office__caret { flex: none; color: var(--text-3); }
.office :deep(.choice__hint) { margin-block-end: var(--space-2); }
@media (min-width: 900px) { .office { padding-inline: 0; } }
</style>
