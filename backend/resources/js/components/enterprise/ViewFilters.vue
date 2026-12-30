<script setup>
/*
 * What a view is asked: the days, what they are compared with, and what the view can be narrowed by. The everyday ones
 * stand in a row; the others behind a line that says how many of them are set. Where there is little room all of them do,
 * so that the first figure of the page is in sight.
 */
import { computed, ref, useId, watch } from 'vue';
import FilterBar from '../legal/FilterBar.vue';
import SearchField from '../legal/SearchField.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiIcon from '../UiIcon.vue';
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';
import { COMPARISONS, FILTERS, TAX } from '../../lib/enterprise/filters.js';
import { daysOf, sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { RANGE_PRESETS } from '../../stores/filters.js';

const props = defineProps({
    /** What `useViewQuestion` gave. */
    question: { type: Object, required: true },
    /** The view and the choices of its last answer. */
    view: { type: Object, required: true },
    choices: { type: Object, required: true },
    folded: { type: Boolean, default: false },
    /** The row over the page has a place for the way to them, where none of them is an everyday one. */
    beside: Boolean,
});
const { t, tn, locale } = useI18n();
const id = useId();
const asked = computed(() => props.question.asked.value);
const word = (key) => t(`enterprise.ground.filter.${key}`);

/** In a row at once. Beyond these a phone has more questions than answers in view. */
const AT_ONCE = 2;

const isCustom = ref(asked.value.range === 'custom');
const days = ref({ start: asked.value.start ?? '', end: asked.value.end ?? '' });
const wrong = computed(() => (days.value.start && days.value.end && days.value.start > days.value.end ? word('daysTurned') : null));
watch(() => [asked.value.range, asked.value.start, asked.value.end], ([range, start, end]) => {
    isCustom.value = range === 'custom';
    if (range === 'custom') days.value = { start: start ?? '', end: end ?? '' };
});
function chooseRange(range) {
    isCustom.value = range === 'custom';
    if (range !== 'custom') props.question.chooseDays({ range });
}
function chooseDay(side, day) {
    days.value = { ...days.value, [side]: day };
    // Half a span is not asked for, and neither is one that runs backwards.
    if (days.value.start && days.value.end && wrong.value === null) props.question.chooseDays({ range: 'custom', ...days.value });
}

const ranges = computed(() => [...RANGE_PRESETS, 'custom'].map((value) => ({ value, label: t(`range.${value}`) })));
const comparisons = computed(() => COMPARISONS.map((value) => ({ value, label: t(`enterprise.ground.against.${value}`) })));
const currencies = computed(() => [{ value: '', label: word('ownCurrency') }, ...(props.choices.currency ?? []).map(({ value }) => ({ value, label: value }))]);
const taxes = computed(() => TAX.map((value) => ({ value, label: t(`enterprise.ground.tax.${value}`) })));

/** Those of this view that have something to choose, or are set already. */
const lists = computed(() => FILTERS.filter((name) => name !== 'search' && props.view.filters.includes(name) && ((props.choices[name] ?? []).length > 0 || asked.value[name]))
    .map((name) => ({
        name,
        label: word(name),
        options: [{ value: '', label: t(`enterprise.ground.filter.any`) }, ...(props.choices[name] ?? []).map(({ value, title }) => ({ value: String(value), label: sentenceOf(title, locale.value) }))],
    })));
const first = computed(() => lists.value.slice(0, AT_ONCE));
const others = computed(() => lists.value.slice(AT_ONCE));
const hidden = computed(() => others.value.filter(({ name }) => asked.value[name]).length + Number(Boolean(asked.value.currency)) + Number(asked.value.tax_basis === 'including_tax'));

const isOpen = ref(false);
/** Nothing of it is chosen every day: the way to it is one button in the row of the pages, and it opens under that row. */
const isRare = computed(() => props.beside && !props.view.is_of_days && first.value.length === 0 && !props.view.filters.includes('search'));
/** Everything that is set besides the days, wherever it stands. */
const set = computed(() => FILTERS.filter((name) => props.view.filters.includes(name) && asked.value[name]).length
    + Number(props.view.is_of_days && Boolean(asked.value.against)) + Number(Boolean(asked.value.currency)) + Number(asked.value.tax_basis === 'including_tax'));
const inDays = computed(() => (props.view.is_of_days ? (asked.value.range === 'custom' ? daysOf({ start: asked.value.start, end: asked.value.end }, locale.value) : t(`range.${asked.value.range}`)) : null));
const line = computed(() => [
    inDays.value,
    set.value > 0 || !props.view.is_of_days ? tn('enterprise.ground.filtersSet', set.value, { n: formatNumber(set.value, { locale: locale.value }) }) : null,
].filter(Boolean).join(t('enterprise.ground.apart')));
</script>

<template>
  <Teleport v-if="isRare" defer to="#view-acts">
    <button type="button" class="filters__way" :aria-expanded="isOpen ? 'true' : 'false'" :aria-controls="`${id}-all`" :aria-label="t('enterprise.ground.filters')" :title="t('enterprise.ground.filters')" @click="isOpen = !isOpen"><UiIcon name="sliders" :size="18" /><span v-if="set > 0" class="filters__count num">{{ formatNumber(set, { locale }) }}</span></button>
  </Teleport>
  <!-- On a phone the days stand in the row of the views, and pressed open what else there is to choose: the answer begins one line higher. -->
  <Teleport v-else-if="folded && beside" defer to="#view-acts">
    <button type="button" class="filters__days" :aria-expanded="isOpen ? 'true' : 'false'" :aria-controls="`${id}-all`" :title="line" @click="isOpen = !isOpen">
      <UiIcon name="sliders" :size="16" /><span class="sr-only">{{ t('enterprise.ground.filters') }} {{ isolateFigures(line) }}</span>
      <span v-if="view.is_of_days" class="filters__short figures" aria-hidden="true">{{ isolateFigures(inDays) }}</span><span v-if="set > 0" class="filters__set num" aria-hidden="true">{{ formatNumber(set, { locale }) }}</span>
    </button>
  </Teleport>
  <UiButton v-else-if="folded" variant="secondary" class="filters__line" :aria-expanded="isOpen ? 'true' : 'false'" :aria-controls="`${id}-all`" @click="isOpen = !isOpen">
    <span class="filters__word">{{ t('enterprise.ground.filters') }}</span><span class="filters__is figures">{{ isolateFigures(line) }}</span>
  </UiButton>
  <FilterBar v-show="(!folded && !isRare) || isOpen" :id="`${id}-all`" class="filters__all" :hidden="hidden">
    <template v-if="view.is_of_days">
      <UiField :label="word('days')" :for-id="`${id}-days`"><UiSelect :id="`${id}-days`" :model-value="isCustom ? 'custom' : asked.range" :options="ranges" @update:model-value="chooseRange" /></UiField>
      <template v-if="isCustom">
        <UiField :label="word('from')" :for-id="`${id}-from`" :error="wrong"><UiInput :id="`${id}-from`" type="date" :model-value="days.start" @update:model-value="chooseDay('start', $event)" /></UiField>
        <UiField :label="word('to')" :for-id="`${id}-to`"><UiInput :id="`${id}-to`" type="date" :model-value="days.end" @update:model-value="chooseDay('end', $event)" /></UiField>
      </template>
      <UiField :label="word('against')" :for-id="`${id}-against`"><UiSelect :id="`${id}-against`" :model-value="asked.against ?? 'none'" :options="comparisons" @update:model-value="question.narrow({ against: $event === 'none' ? null : $event })" /></UiField>
    </template>
    <UiField v-for="one in first" :key="one.name" :label="one.label" :for-id="`${id}-${one.name}`"><UiSelect :id="`${id}-${one.name}`" :model-value="asked[one.name] ?? ''" :options="one.options" @update:model-value="question.narrow({ [one.name]: $event || null })" /></UiField>
    <SearchField v-if="view.filters.includes('search')" :id="`${id}-search`" :label="word('search')" :placeholder="word('searchFor')" :model-value="asked.search ?? ''" @update:model-value="question.narrow({ search: $event || null })" />
    <UiButton v-if="question.isNarrowed.value" variant="ghost" class="filters__clear" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
    <template v-if="!isRare" #more>
      <UiField v-for="one in others" :key="one.name" :label="one.label" :for-id="`${id}-${one.name}`"><UiSelect :id="`${id}-${one.name}`" :model-value="asked[one.name] ?? ''" :options="one.options" @update:model-value="question.narrow({ [one.name]: $event || null })" /></UiField>
      <UiField :label="word('currency')" :for-id="`${id}-currency`"><UiSelect :id="`${id}-currency`" :model-value="asked.currency ?? ''" :options="currencies" @update:model-value="question.chooseMoney({ currency: $event || null })" /></UiField>
      <UiField :label="word('tax_basis')" :for-id="`${id}-tax`"><UiSelect :id="`${id}-tax`" :model-value="asked.tax_basis ?? 'excluding_tax'" :options="taxes" @update:model-value="question.chooseMoney({ tax_basis: $event })" /></UiField>
    </template>
    <template v-if="isRare">
      <UiField :label="word('currency')" :for-id="`${id}-currency`"><UiSelect :id="`${id}-currency`" :model-value="asked.currency ?? ''" :options="currencies" @update:model-value="question.chooseMoney({ currency: $event || null })" /></UiField>
      <UiField :label="word('tax_basis')" :for-id="`${id}-tax`"><UiSelect :id="`${id}-tax`" :model-value="asked.tax_basis ?? 'excluding_tax'" :options="taxes" @update:model-value="question.chooseMoney({ tax_basis: $event })" /></UiField>
    </template>
  </FilterBar>
</template>

<style scoped>
/* Few choices stand as wide as many: a list of three words is not half a page. */
@media (min-width: 481px) { .filters__all :deep(.filters__row) { grid-template-columns: repeat(auto-fill, minmax(min(100%, 190px), 1fr)); } }
.filters__clear { align-self: end; }
.filters__line { justify-content: space-between; width: 100%; height: auto; min-height: 44px; padding-block: var(--space-2); line-height: var(--leading-body); white-space: normal; text-align: start; }
.filters__way { position: relative; display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.filters__way:hover, .filters__way[aria-expanded='true'] { background: var(--up); color: var(--text); }
.filters__set { flex: none; }
.filters__count { position: absolute; inset-block-start: 0; inset-inline-end: 0; }
.filters__set, .filters__count { display: grid; place-items: center; min-inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-0); line-height: var(--leading-tight); }
.filters__days { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; max-inline-size: 148px; padding: 0 var(--space-2); border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
.filters__days[aria-expanded='true'] { color: var(--text); font-weight: var(--weight-name); }
.filters__days > svg { flex: none; }
.filters__short { min-inline-size: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.filters__word { color: var(--text-muted); font-weight: 500; }
.filters__is { min-width: 0; text-align: end; }
</style>
