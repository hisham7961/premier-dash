<script setup>
/* The floors of the house from the roof down, with the house itself above them: where one is, and how many work on each. */
import { computed, onMounted, ref, watch } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import UiIcon from '../../UiIcon.vue';
import { signOf } from '../../../lib/workforce/office.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    layout: { type: Object, required: true },
    counts: { type: Object, required: true },
    /** Everybody of the house, to stand in their floor as a row of signs. */
    figures: { type: Array, default: () => [] },
    /** The meetings that are held now, each in its room. */
    gatherings: { type: Array, default: () => [] },
    /** `{ building, floor }`: what is in view. */
    place: { type: Object, required: true },
    /** Whether the house can be looked at from outside. */
    outside: { type: Boolean, default: true },
    /** Names and counts only, where the place is needed for whoever was chosen. */
    brief: { type: Boolean, default: false },
});
defineEmits(['go']);

const { t, locale } = useI18n();
const floors = computed(() => [...props.layout.floors].reverse().map((floor) => ({
    id: floor.id, name: inLocale(floor, 'label', locale.value), count: props.counts.floors[floor.id] ?? null,
    meets: props.gatherings.some(({ room }) => floor.rooms.some(({ id }) => id === room)),
    all: props.figures.filter((one) => floor.rooms.some(({ id }) => id === (one.desk?.room ?? one.room))).map((one) => ({ id: one.id, sign: signOf(one) })).sort((a, b) => a.sign.localeCompare(b.sign)),
    rooms: floor.rooms.filter(({ department }) => department).map((room) => inLocale(room, 'label', locale.value)),
})));

/** On a phone the floors stand in a row that is longer than the screen: the one in view is brought into it, and the page stays where it is. */
const root = ref(null);
function bring() {
    const here = root.value?.querySelector?.('[aria-current="location"]')?.getBoundingClientRect?.();
    const row = root.value?.getBoundingClientRect?.();
    if (here && row && root.value.scrollWidth > row.width) root.value.scrollBy({ left: here.left + here.width / 2 - row.left - row.width / 2 });
}
onMounted(bring);
watch(() => props.place, bring, { flush: 'post' });
const isHere = (id) => !props.place.building && props.place.floor === id;
</script>

<template>
  <nav ref="root" class="floors" :class="{ 'floors--brief': brief }" :aria-label="t('workforce.office.floors.label')">
    <button v-if="outside" type="button" class="floors__one" :class="{ 'floors__one--here': place.building }" :aria-current="place.building ? 'location' : undefined" @click="$emit('go', { building: true })">
      <span class="floors__name">{{ t('workforce.office.floors.house') }}</span>
      <span class="floors__count">{{ isolateFigures(t('workforce.office.of', { n: counts.at_work, of: counts.employees + counts.people })) }}</span>
    </button>
    <button v-for="floor in floors" :key="floor.id" type="button" class="floors__one" :class="{ 'floors__one--here': isHere(floor.id) }" :aria-current="isHere(floor.id) ? 'location' : undefined" @click="$emit('go', { floor: floor.id })">
      <span class="floors__name"><bdi>{{ floor.name }}</bdi><small v-if="!brief && floor.rooms.length > 0" ><bdi v-for="(room, index) in floor.rooms" :key="room">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}{{ room }}</bdi></small><small v-if="floor.meets" class="floors__meets"><UiIcon name="meeting" :size="14" />{{ t('workforce.office.floors.meets') }}</small></span>
      <span v-if="floor.count?.of" class="floors__count" :title="t('workforce.office.atWorkOf', { n: floor.count.at_work, of: floor.count.of })">{{ isolateFigures(t('workforce.office.of', { n: floor.count.at_work, of: floor.count.of })) }}</span>
      <span v-if="!brief && floor.all.length > 0" class="floors__all" aria-hidden="true"><MarkSign v-for="one in floor.all" :key="one.id" :sign="one.sign" :size="11" /></span>
    </button>
  </nav>
</template>

<style scoped>
.floors { display: grid; gap: var(--space-1); }
.floors__one {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: 0 var(--space-2);
    width: 100%;
    min-height: 44px;
    padding: var(--space-2) var(--space-3) var(--space-2);
    font: inherit;
    text-align: start;
    color: var(--hq-ink);
    background: none;
    border: 0;
    border-radius: var(--corner-inner);
    cursor: pointer;
}
.floors--brief .floors__one { min-height: 38px; padding-block: var(--space-1); }
.floors__one:hover { background: var(--hq-tint); }
.floors__one:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -2px; }
.floors__name { display: contents; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-lead); }
.floors__name small { grid-column: 1 / -1; font-size: var(--type-0); line-height: var(--leading-body); font-weight: 500; color: var(--hq-muted); }
.floors__name .floors__meets { display: flex; align-items: center; gap: var(--space-1); font-weight: var(--weight-name); color: var(--hq-lead); }
.floors__count { grid-area: 1 / 2; font-size: var(--type-1); font-weight: var(--weight-name); font-variant-numeric: tabular-nums; }
/* Everybody of a floor in a row, each with the colour of how they stand. The words and the counts beside it say the same. */
.floors__all { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: var(--space-1); margin-block: var(--space-1) var(--space-1); }
.floors__all :deep(.sign) { width: 11px; height: 11px; }
.floors__one--here, .floors__one--here:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.floors__one--here .floors__name small { color: inherit; opacity: 0.8; }
.floors__one--here .floors__name .floors__meets { color: inherit; opacity: 1; }
/* In a low window what the words and the counts say is not said by signs as well. */
@media (min-width: 1000px) and (max-height: 859px) { .floors__all { display: none; } .floors__one { padding-block: var(--space-1); } }
@media (max-width: 999px) {
    .floors { display: flex; gap: var(--space-2); overflow-x: auto; scrollbar-width: none; }
    .floors__one { flex: none; align-items: center; width: auto; min-height: 44px; padding: var(--space-1) var(--space-4); border-radius: var(--corner-pill); }
    .floors__one:not(.floors__one--here) { background: var(--hq-card); }
    .floors__name small, .floors__all { display: none; }
    .floors__name .floors__meets { display: flex; }
}
</style>
