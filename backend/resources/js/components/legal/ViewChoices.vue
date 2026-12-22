<script setup>
/*
 * What the registers of the Legal & Compliance Center are narrowed to: a country and, where parts of
 * it are on record, one of them; an activity; and the day they are read on. A part of the filter
 * sheet, which offers those the page behind it follows.
 */
import { computed, useId } from 'vue';
import StateBlock from '../StateBlock.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSelect from '../UiSelect.vue';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { inLocale } from '../../lib/bilingual.js';
import { toApiDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ jurisdiction, activity, asOf }`, each null where nothing is chosen. */
    modelValue: { type: Object, required: true },
    follows: { type: Array, required: true }, // place | activity | day
});
const emit = defineEmits(['update:modelValue']);

const { t, locale } = useI18n();
const directory = useLegalPlaceStore();
const id = useId();

directory.ensure();

const set = (changes) => emit('update:modelValue', { ...props.modelValue, ...changes });
const named = (place) => ({ value: place.id, label: inLocale(place, 'name', locale.value) });
const byName = (a, b) => a.label.localeCompare(b.label, locale.value);

/** A country, or a bloc of them: whatever is not a part of something else here. */
const isWhole = (place) => directory.countryOf(place.id)?.id === place.id;
const country = computed(() => directory.countryOf(props.modelValue.jurisdiction)?.id ?? '');

const countries = computed(() => {
    const whole = directory.places.filter(isWhole);
    const own = whole.filter((place) => place.is_yours).map(named).sort(byName);
    const others = whole.filter((place) => !place.is_yours).map(named).sort(byName);

    return [
        { value: '', label: t('legal.view.everyPlace') },
        ...own,
        ...(own.length > 0 && others.length > 0 ? [{ value: 'others', label: t('legal.view.otherPlaces'), disabled: true }] : []),
        ...others,
    ];
});

const parts = computed(() => (country.value === '' ? [] : directory.places
    .filter((place) => !isWhole(place) && directory.countryOf(place.id)?.id === country.value)
    .map((place) => {
        const above = directory.place(place.parent_id);
        const { value, label } = named(place);

        return { value, label: above === null || above.id === country.value ? label : `${label} (${named(above).label})` };
    })
    .sort(byName)));

const activities = computed(() => [
    { value: '', label: t('legal.view.everyActivity') },
    ...directory.activities.map((one) => ({ value: one.code, label: inLocale(one, 'label', locale.value) })).sort(byName),
]);

const failed = computed(() => (['error', 'forbidden', 'offline'].includes(directory.state) ? directory.state : null));
const waits = computed(() => directory.state !== 'ready');
</script>

<template>
  <div class="view">
    <p class="view__note">{{ t('legal.view.note') }}</p>
    <StateBlock v-if="failed" :state="failed" @retry="directory.load()" />
    <template v-else>
      <div v-if="follows.includes('place')" class="view__row">
        <UiField :label="t('legal.view.place')" :for-id="`${id}-place`">
          <UiSelect
            :id="`${id}-place`"
            :model-value="country"
            :options="countries"
            :disabled="waits"
            @update:model-value="set({ jurisdiction: $event ? Number($event) : null })"
          />
        </UiField>
        <UiField v-if="parts.length > 0" :label="t('legal.view.part')" :for-id="`${id}-part`">
          <UiSelect
            :id="`${id}-part`"
            :model-value="modelValue.jurisdiction === country ? '' : modelValue.jurisdiction"
            :options="[{ value: '', label: t('legal.view.wholeCountry') }, ...parts]"
            @update:model-value="set({ jurisdiction: Number($event || country) })"
          />
        </UiField>
      </div>
      <div v-if="follows.includes('activity') || follows.includes('day')" class="view__row">
        <UiField v-if="follows.includes('activity')" :label="t('legal.view.activity')" :for-id="`${id}-activity`">
          <UiSelect
            :id="`${id}-activity`"
            :model-value="modelValue.activity ?? ''"
            :options="activities"
            :disabled="waits"
            @update:model-value="set({ activity: $event || null })"
          />
        </UiField>
        <UiField v-if="follows.includes('day')" :label="t('legal.view.day')" :hint="t('legal.view.dayHint')" :for-id="`${id}-day`">
          <UiInput :id="`${id}-day`" type="date" :max="toApiDate(new Date())" :model-value="modelValue.asOf ?? ''" @update:model-value="set({ asOf: $event || null })" />
        </UiField>
      </div>
    </template>
  </div>
</template>

<style scoped>
.view { display: grid; gap: 16px; }
.view__note { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.view__row { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 14px; }
</style>
