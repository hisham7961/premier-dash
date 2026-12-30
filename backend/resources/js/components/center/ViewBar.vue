<script setup>
/*
 * What is in view in the center, in one line above every page: the company, what the page is narrowed
 * to, and the views somebody saved. It offers only what the page being read follows.
 */
import { computed, ref, useId, watch } from 'vue';
import SeveralCompanies from './SeveralCompanies.vue';
import UiButton from '../UiButton.vue';
import BarField from '../frame/BarField.vue';
import InBar from '../frame/InBar.vue';
import UiSelect from '../UiSelect.vue';
import ViewSheet from './ViewSheet.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { formatDate, formatList } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import UiIcon from '../UiIcon.vue';

const props = defineProps({
    /** The page being read, as its piece lists it. */
    page: { type: Object, required: true },
    /** What is in view, a store of `centerInView.js`. */
    store: { type: Object, required: true },
    /** Which rights it takes to see several companies beside one another here. */
    severalTakes: { type: Array, default: () => ['reports.view_combined'] },
    /** `(company, signal)`: what the filters of a company can be narrowed to, or null where the page has none of those. */
    askChoices: { type: Function, default: null },
    /** Which companies there are is still on its way: each choice has its place, as wide as those the reader has by their own rights. */
    coming: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const [companyId, viewId] = [useId(), useId()];

const SEVERAL = 'several';
/** In a small window several companies are counted here, and named by the page that sets them side by side. */
const narrow = useNarrow();
const naming = ref(false);
const narrowing = ref(false);

const nameOf = (one) => inLocale(one, 'name', locale.value);
const isSeveral = computed(() => props.page.of !== 'company' && props.store.group !== null);
const mayCompare = computed(() => props.page.of !== 'company' && props.severalTakes.every((right) => auth.can(right))
    && (props.coming ? auth.companies : props.store.companies.filter(props.store.isOpenFor)).length > 1);

const told = (one) => {
    const company = nameOf(one);
    if (one.closed !== null) return t('strategy.web.view.companyClosed', { company });

    return one.is_on ? company : t('strategy.web.view.companyOff', { company });
};
const options = computed(() => (props.coming ? auth.companies.map((one) => ({ value: one.id, label: nameOf(one) })) : [
    ...(props.page.of === 'group' ? [] : props.store.companies.map((one) => ({ value: one.id, label: told(one) }))),
    ...(isSeveral.value ? [{
        value: SEVERAL,
        label: t('strategy.web.view.severalNow', { companies: narrow.value ? tn('filters.nCompanies', props.store.group.length) : formatList(props.store.group.map((id) => nameOf(props.store.companies.find((one) => one.id === id))), locale.value) }),
    }] : []),
]));

function choose(chosen) {
    if (chosen === SEVERAL) return;
    if (props.page.of === 'either') props.store.chooseSeveral(null);
    props.store.choose(Number(chosen));
}

const hint = computed(() => (props.page.of === 'company' && props.store.group !== null ? t('strategy.web.view.oneHere') : null));

/** Several companies have no brand and no market in common to narrow them by. */
const takes = computed(() => (isSeveral.value ? props.page.takes.filter((name) => !props.store.ofACompany.includes(name)) : props.page.takes));

/* The names of what a company can be narrowed to, asked for once somebody looks at them or one is chosen. */
const own = computed(() => takes.value.filter((name) => props.store.ofACompany.includes(name)));
const isAsked = computed(() => props.askChoices !== null && props.store.company !== null && props.store.isOpenFor(props.store.company) && own.value.length > 0 && (narrowing.value || own.value.some((name) => props.store.valueOf(name) !== null)));
const choices = useResource((signal) => props.askChoices(props.store.company.id, signal), { ready: () => isAsked.value });
let askedOf = null;
watch(() => [isAsked.value, props.store.company?.id], ([asked, id]) => {
    if (askedOf !== null && askedOf !== id) choices.clear();
    if (!asked || (askedOf === id && choices.state.value === 'ready')) return;
    askedOf = id;
    choices.load();
}, { immediate: true });

const nameIn = (filter, value) => {
    const found = (choices.data.value?.data?.[filter] ?? []).find((one) => one.value === value);

    return found ? nameOf(found) : t('strategy.web.view.chosen');
};

const days = computed(() => (filters.isCustom
    ? `${formatDate(filters.start, locale.value)} – ${formatDate(filters.end, locale.value)}`
    : t(`range.${filters.range}`)));

/** Each choice in words. Where none is made, that nothing is left out. */
const words = computed(() => {
    const said = takes.value.map((name) => {
        const value = props.store.valueOf(name);
        if (name === 'days') return days.value;
        if (value === null) return null;
        if (name === 'basis') return t(value === 'including_tax' ? 'filters.includingTax' : 'filters.excludingTax');
        if (name === 'currency') return value;

        return name === 'country' ? countryName(value, locale.value) : nameIn(name, value);
    }).filter(Boolean);

    return said.length > 0 ? said : [t('strategy.web.view.everything')];
});
</script>

<template>
  <section class="view" :aria-label="t('strategy.web.view.label')">
    <BarField v-if="options.length > 0" :label="t('strategy.web.view.company')" :hint="hint" :for-id="companyId" :coming="coming">
      <UiSelect :id="companyId" :disabled="coming" :model-value="isSeveral ? SEVERAL : store.company?.id ?? ''" :options="options" @update:model-value="choose" />
    </BarField>
    <BarField v-if="takes.length > 0" :label="t('strategy.web.view.shownFor')" :for-id="viewId" :coming="coming">
      <button :id="viewId" type="button" class="view__open" aria-haspopup="dialog" @click="narrowing = true">
        <span class="view__words"><template v-for="(word, index) in words" :key="index">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}<bdi>{{ word }}</bdi></template></span>
        <UiIcon class="view__caret" name="down" :size="14" />
      </button>
    </BarField>
    <InBar v-if="mayCompare" place="scope" :coming="coming">
      <UiButton class="view__beside" variant="ghost" :title="t('strategy.web.several.choose')" @click="naming = true"><UiIcon class="view__mark" name="beside" /><span>{{ t('strategy.web.several.choose') }}</span></UiButton>
    </InBar>
    <slot name="saved" :several="isSeveral" />

    <SeveralCompanies v-if="naming" :store="store" @close="naming = false" />
    <ViewSheet v-if="narrowing" :store="store" :takes="takes" :choices="choices" @close="narrowing = false" />
  </section>
</template>

<style scoped>
/* All of it stands in the command bar. In a small window it is a row over the page. */
.view { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-inline: var(--space-4); }
.view__open { display: inline-flex; align-items: center; gap: var(--space-2); padding: 0 var(--space-4); cursor: pointer; }
.view__words { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.view__caret { flex: none; color: var(--text-3); }
.view__mark { display: none; }
@media (min-width: 900px) { .view { padding-inline: 0; } }
/* Between a small window and a wide one the way to several companies is its mark, and says its words to whoever hears the page. */
@media (min-width: 900px) and (max-width: 1239px) {
    .view__beside { flex: none; inline-size: 40px; padding: 0; }
    .view__mark { display: block; }
    .view__mark + span { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
</style>
