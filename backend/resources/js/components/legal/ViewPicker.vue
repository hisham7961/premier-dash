<script setup>
/*
 * What this page is narrowed to, in words, and the way to change it: the country, the activity, the
 * legal form and the day the center remembers from page to page. It names only what the page's own
 * answer follows, so it never claims a list was narrowed that was not.
 */
import { computed, ref, useId } from 'vue';
import DateFilterSheet from '../DateFilterSheet.vue';
import UiField from '../UiField.vue';
import { useFilterStore } from '../../stores/filters.js';
import { useLegalPlaceStore } from '../../stores/legalPlaces.js';
import { inLocale } from '../../lib/bilingual.js';
import { placeName } from '../../lib/legalPlaces.js';
import { formatDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import UiIcon from '../UiIcon.vue';

const props = defineProps({
    follows: { type: Array, required: true }, // place | activity | day | form
});

const { t, locale } = useI18n();
const filters = useFilterStore();
const directory = useLegalPlaceStore();
const id = useId();
const open = ref(false);

directory.ensure();

const place = computed(() => directory.place(filters.jurisdiction));
const country = computed(() => directory.countryOf(filters.jurisdiction));
const activity = computed(() => directory.activities.find(({ code }) => code === filters.activity) ?? null);

/**
 * Each choice in words. Where none is made, the first says that nothing is left out. A choice whose
 * name has not come yet is still said to be one.
 */
const words = computed(() => {
    const chosen = {
        place: filters.jurisdiction !== null && (place.value
            ? placeName({ ...place.value, parent: directory.place(place.value.parent_id) }, locale.value)
            : t('legal.view.chosenPlace')),
        activity: filters.activity !== null && (activity.value ? inLocale(activity.value, 'label', locale.value) : t('legal.view.chosenActivity')),
        day: filters.asOf && t('legal.view.on', { date: formatDate(filters.asOf, locale.value) }),
        form: filters.legalForm,
    };
    const said = props.follows.map((part) => chosen[part]).filter(Boolean);

    return said.length > 0 ? said : [t({ place: 'legal.view.everyPlace', activity: 'legal.view.everyActivity', day: 'legal.view.today', form: 'legal.view.everyForm' }[props.follows[0]])];
});

/** A part of a country leaves out what is recorded for the whole of it, and that is worth saying. */
const hint = computed(() => (props.follows.includes('place') && place.value && country.value && place.value.id !== country.value.id
    ? t('legal.view.partOnly', { country: inLocale(country.value, 'name', locale.value) })
    : null));
</script>

<template>
  <UiField :label="t('legal.view.shownFor')" :hint="hint" :for-id="id">
    <button :id="id" type="button" class="picker" aria-haspopup="dialog" @click="open = true">
      <span class="picker__words"><template v-for="(word, index) in words" :key="index">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}<bdi>{{ word }}</bdi></template></span>
      <UiIcon class="picker__caret" name="down" :size="14" />
    </button>
    <DateFilterSheet :open="open" section="jurisdiction" :follows="follows" @close="open = false" />
  </UiField>
</template>

<style scoped>
/* The same boundary, height and ink as `UiSelect`, which it stands beside. */
.picker {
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
.picker__words { min-width: 0; overflow-wrap: anywhere; }
.picker__caret { flex: none; color: var(--text-muted); }
</style>
