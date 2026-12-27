<script setup>
/*
 * What is in view in the center, in one line above every page: the company, what the page is narrowed
 * to, and the views somebody saved. It offers only what the page being read follows.
 */
import { computed, ref, useId, watch } from 'vue';
import SeveralCompanies from './SeveralCompanies.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiSelect from '../UiSelect.vue';
import ViewSheet from './ViewSheet.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { formatDate, formatList } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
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
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const [companyId, viewId] = [useId(), useId()];

const SEVERAL = 'several';
const naming = ref(false);
const narrowing = ref(false);

const nameOf = (one) => inLocale(one, 'name', locale.value);
const isSeveral = computed(() => props.page.of !== 'company' && props.store.group !== null);
const mayCompare = computed(() => props.page.of !== 'company' && props.severalTakes.every((right) => auth.can(right))
    && props.store.companies.filter(props.store.isOpenFor).length > 1);

const told = (one) => {
    const company = nameOf(one);
    if (one.closed !== null) return t('strategy.web.view.companyClosed', { company });

    return one.is_on ? company : t('strategy.web.view.companyOff', { company });
};
const options = computed(() => [
    ...(props.page.of === 'group' ? [] : props.store.companies.map((one) => ({ value: one.id, label: told(one) }))),
    ...(isSeveral.value ? [{
        value: SEVERAL,
        label: t('strategy.web.view.severalNow', { companies: formatList(props.store.group.map((id) => nameOf(props.store.companies.find((one) => one.id === id))), locale.value) }),
    }] : []),
]);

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
  <section class="view" :class="{ 'view--named': options.length > 0 }":aria-label="t('strategy.web.view.label')">
    <UiField v-if="options.length > 0" class="view__company" :label="t('strategy.web.view.company')" :hint="hint" :for-id="companyId">
      <UiSelect :id="companyId" :model-value="isSeveral ? SEVERAL : store.company?.id ?? ''" :options="options" @update:model-value="choose" />
    </UiField>
    <UiField v-if="takes.length > 0" class="view__shown" :label="t('strategy.web.view.shownFor')" :for-id="viewId">
      <button :id="viewId" type="button" class="view__open" aria-haspopup="dialog" :title="t('strategy.web.view.change')" @click="narrowing = true">
        <span class="view__words"><template v-for="(word, index) in words" :key="index">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}<bdi>{{ word }}</bdi></template></span>
        <UiIcon class="view__caret" name="down" :size="14" />
      </button>
    </UiField>
    <div class="view__acts">
      <UiButton v-if="mayCompare" @click="naming = true">{{ t('strategy.web.several.choose') }}</UiButton>
      <slot name="saved" :several="isSeveral" />
    </div>

    <SeveralCompanies v-if="naming" :store="store" @close="naming = false" />
    <ViewSheet v-if="narrowing" :store="store" :takes="takes" :choices="choices" @close="narrowing = false" />
  </section>
</template>

<style scoped>
.view {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: var(--space-2) var(--space-4);
    max-width: 1320px;
    margin: 0 auto;
    padding: var(--space-4) var(--space-4) 0;
}
.view__company { flex: 1 1 190px; max-width: 420px; }
.view__shown { flex: 1 1 190px; max-width: 420px; }
/* Beside the two lists and not beside their labels. */
.view__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
/* The same boundary, height and ink as `UiSelect`, which it stands beside. */
.view__open {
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
.view__words { min-width: 0; overflow-wrap: anywhere; }
.view__caret { flex: none; color: var(--text-muted); }
@media (max-width: 599px) {
    .view__company, .view__shown { flex-basis: 100%; max-width: none; }
}
/* Too narrow for all of it in one line, so the acts stand in a line of their own. */
@media (max-width: 1259px) {
    .view__acts { flex-basis: 100%; margin-block-start: 0; }
}
/* On a phone the acts stand at the end of the line that names the company, and the page begins sooner. */
@media (max-width: 599px) {
    .view--named { position: relative; padding-block-start: var(--space-2); }
    .view--named .view__company :deep(.field__label) { display: flex; align-items: center; min-height: 34px; }
    .view--named .view__company { gap: var(--space-1); }
    .view--named .view__acts { position: absolute; inset-block-start: 8px; inset-inline-end: 16px; flex-basis: auto; gap: 0 var(--space-1); }
    .view--named .view__acts :deep(.btn) { min-height: 34px; padding-inline: var(--space-2); font-size: var(--type-1); color: var(--brand-ink); background: none; border-color: transparent; }
}
@media (min-width: 900px) {
    .view { padding: var(--space-5) var(--space-6) 0; }
}
</style>
