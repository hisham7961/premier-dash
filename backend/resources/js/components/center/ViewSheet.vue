<script setup>
/*
 * What a page of the center is narrowed to, chosen together and taken up only by the button, so that a
 * half chosen span of days asks nothing. It holds the filters the page follows and no other.
 */
import { computed, reactive, ref, useId } from 'vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiModal from '../UiModal.vue';
import UiSelect from '../UiSelect.vue';
import { inLocale } from '../../lib/bilingual.js';
import { countryOptions } from '../../lib/countries.js';
import { useAuthStore } from '../../stores/auth.js';
import { RANGE_PRESETS, useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What is in view, a store of `centerInView.js`. */
    store: { type: Object, required: true },
    takes: { type: Array, required: true },
    /** What the profile of the company names, a `useResource`: `{ data: { brand: [{ value, name, name_ar }] } }`. */
    choices: { type: Object, required: true },
});
const emit = defineEmits(['close']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const id = useId();

const others = computed(() => props.takes.filter((name) => name !== 'days'));
const chosen = reactive(Object.fromEntries(others.value.map((name) => [name, props.store.valueOf(name) ?? ''])));
const days = reactive({ range: filters.range, start: filters.start ?? '', end: filters.end ?? '' });
const refusal = ref(null);

const presets = computed(() => [...RANGE_PRESETS, 'custom'].map((value) => ({ value, label: t(`range.${value}`) })));
/** The ones in use here, and not a list of every currency there is. */
const currencies = computed(() => [...new Set([auth.reportingCurrency, ...auth.companies.map((one) => one.currency_code), filters.currency].filter(Boolean))].sort());
const isKnown = computed(() => props.choices.state.value === 'ready');
const hasFailed = computed(() => props.choices.blocked.value);
const namedIn = (name) => props.choices.data.value?.data?.[name] ?? [];

function optionsOf(name) {
    if (name === 'basis') return ['excluding_tax', 'including_tax'].map((value) => ({ value, label: t(value === 'including_tax' ? 'filters.includingTax' : 'filters.excludingTax') }));

    const every = { value: '', label: t(`strategy.web.view.any.${name}`) };
    if (name === 'country') return [every, ...countryOptions(locale.value)];
    if (name === 'currency') return [every, ...currencies.value.map((value) => ({ value, label: value }))];
    const named = namedIn(name).map((one) => {
        const label = inLocale(one, 'name', locale.value);

        return { value: one.value, label: one.is_planned ? t('strategy.web.view.planned', { market: label }) : label };
    });
    // Something chosen before that the profile no longer names is still what the page is narrowed by.
    const isGone = chosen[name] !== '' && !named.some(({ value }) => value === chosen[name]);

    return [every, ...named, ...(isGone ? [{ value: chosen[name], label: t('strategy.web.view.chosen') }] : [])];
}

const isOwn = (name) => props.store.ofACompany.includes(name);
const hintOf = (name) => (isOwn(name) && isKnown.value && namedIn(name).length === 0 ? t('strategy.web.view.noneNamed') : null);

const plainly = (name) => (name === 'basis' ? 'excluding_tax' : '');
const isNarrowed = computed(() => others.value.some((name) => chosen[name] !== plainly(name)));
function clear() {
    others.value.forEach((name) => { chosen[name] = plainly(name); });
}

function apply() {
    const isWrong = props.takes.includes('days') && days.range === 'custom' && !(days.start && days.end && days.start <= days.end);
    refusal.value = isWrong ? t('strategy.web.view.daysWrong') : null;
    if (isWrong) return;

    props.store.narrow({
        ...(props.takes.includes('days') ? { days: { ...days } } : {}),
        ...Object.fromEntries(others.value.map((name) => [name, chosen[name] === '' ? null : chosen[name]])),
    });
    emit('close');
}
</script>

<template>
  <UiModal lightly open :title="t('strategy.web.view.shownFor')" @close="$emit('close')">
    <form :id="`${id}-form`" class="sheet" @submit.prevent="apply">
      <template v-if="takes.includes('days')">
        <UiField :label="t('strategy.web.view.filters.days')" :for-id="`${id}-days`" :error="refusal">
          <UiSelect :id="`${id}-days`" v-model="days.range" :options="presets" />
        </UiField>
        <div v-if="days.range === 'custom'" class="sheet__two">
          <UiField :label="t('strategy.web.view.filters.from')" :for-id="`${id}-from`"><UiInput :id="`${id}-from`" v-model="days.start" type="date" /></UiField>
          <UiField :label="t('strategy.web.view.filters.to')" :for-id="`${id}-to`"><UiInput :id="`${id}-to`" v-model="days.end" type="date" /></UiField>
        </div>
      </template>
      <UiField v-for="name in others" :key="name" :label="t(`strategy.web.view.filters.${name}`)" :for-id="`${id}-${name}`" :hint="hintOf(name)">
        <UiSelect :id="`${id}-${name}`" v-model="chosen[name]" :options="optionsOf(name)" :disabled="isOwn(name) && !isKnown" />
      </UiField>
      <p v-if="hasFailed && others.some(isOwn)" class="sheet__failed" role="alert">
        {{ t('strategy.web.view.choicesFailed') }}
        <UiButton size="sm" variant="ghost" @click="choices.load()">{{ t('app.retry') }}</UiButton>
      </p>
    </form>
    <template #footer>
      <UiButton v-if="others.length > 0" variant="ghost" :disabled="!isNarrowed" @click="clear">{{ t('strategy.web.view.clear') }}</UiButton>
      <UiButton variant="primary" type="submit" :form="`${id}-form`" @click.prevent="apply">{{ t('strategy.web.view.apply') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.sheet { display: grid; gap: var(--space-3); }
.sheet__two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3); }
.sheet__failed { margin: 0; color: var(--text-muted); font-size: var(--type-1); }
</style>
