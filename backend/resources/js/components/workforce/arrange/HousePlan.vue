<script setup>
/* The house to look at: its floors laid above one another, or one of them from above with the names of its rooms, and whoever sits there. */
import { computed, ref, watch } from 'vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { namesIn, sittersOf } from '../../../lib/workforce/arrange.js';
import { readPlan } from '../../../office/plan.js';
import { LAID, UPRIGHT, laidShape } from '../../../office/standing.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    layout: { type: Object, required: true },
    seats: { type: Array, default: () => [] },
    /** What this plan is, for whoever hears it: it says the rooms and who is in them. */
    label: { type: String, required: true },
});

const { t, locale } = useI18n();
const RIM = 0.7;
const world = computed(() => readPlan(props.layout));
const names = computed(() => namesIn(props.layout, locale.value));
const sitters = computed(() => sittersOf(props.seats));
const HOUSE = 'house';
const chosen = ref(null);
/** The whole house first, where its floors can be read above one another. */
const isHouse = computed(() => world.value.floors.length > 1 && world.value.floors.length <= 4 && (chosen.value === null || chosen.value === HOUSE));
watch(() => props.layout, () => { if (!props.layout.floors.some(({ id }) => id === chosen.value)) chosen.value = null; });
const floor = computed(() => (isHouse.value ? null : world.value.floors.find(({ id }) => id === chosen.value) ?? world.value.floors[0]));
const tabs = computed(() => [...(world.value.floors.length <= 4 ? [{ value: HOUSE, label: t('workforce.office.floors.house') }] : []), ...world.value.floors.map(({ id }) => ({ value: id, label: names.value.get(id) }))]);
const sheets = computed(() => (isHouse.value ? [...world.value.floors].reverse() : [floor.value]).map((one) => {
    const [wide, deep] = [one.width + 2 * RIM, one.depth + 2 * RIM];
    const at = ({ x, z }) => ({ left: `${((x + RIM) / wide) * 100}%`, top: `${((z + RIM) / deep) * 100}%` });
    const people = props.seats.filter(({ seat, floor: on }) => seat && on === one.id).map((sits) => ({ who: sitters.value.get(sits.key), room: sits.room, seat: world.value.seats.get(sits.seat) })).filter(({ who, seat }) => who && seat);

    return {
        floor: one, name: names.value.get(one.id), laid: laidShape(wide, deep), seats: [...world.value.seats.values()].filter((seat) => seat.floor === one.id),
        people: people.map(({ who, seat }) => ({ who, at: at(seat) })),
        rooms: one.rooms.map((room) => ({ id: room.id, at: at({ x: room.x + room.w / 2, z: room.z + room.d }), name: names.value.get(room.id), who: people.filter((sits) => sits.room === room.id).map(({ who }) => inLocale(who, 'name', locale.value)) })),
    };
}));
</script>

<template>
  <div class="house" :class="{ 'house--laid': isHouse }">
    <SegmentedTabs v-if="world.floors.length > 1" :model-value="floor?.id ?? HOUSE" :options="tabs" :aria-label="t('workforce.arrange.rooms.floors')" @update:model-value="(id) => { chosen = id; }" />
    <div v-for="sheet in sheets" :key="sheet.floor.id" class="house__sheet" dir="ltr" aria-hidden="true" :style="isHouse ? { aspectRatio: sheet.laid.shape, '--shape': sheet.laid.shape, '--floors': sheets.length } : null">
      <span v-if="isHouse" class="house__floor"><bdi>{{ sheet.name }}</bdi></span>
      <div class="house__plan" :style="isHouse ? { width: sheet.laid.wide, left: sheet.laid.aside, transform: LAID } : null">
        <PlanDrawing :floor="sheet.floor" :seats="sheet.seats" :standing="isHouse" />
        <template v-if="!isHouse"><span v-for="room in sheet.rooms" :key="room.id" class="house__name" :style="room.at"><bdi>{{ room.name }}</bdi></span></template>
        <span v-for="one in sheet.people" :key="one.who.id" class="house__who" :style="[one.at, isHouse ? { transform: `translate(-50%, -50%) ${UPRIGHT} translateY(-55%)` } : null]" :title="inLocale(one.who, 'name', locale)"><WhoFace :who="one.who" :size="30" /></span>
      </div>
    </div>
    <ul class="sr-only" :aria-label="label"><template v-for="sheet in sheets" :key="sheet.floor.id"><li v-for="room in sheet.rooms" :key="room.id">{{ room.name }}{{ room.who.length > 0 ? `: ${room.who.join(locale === 'ar' ? '، ' : ', ')}` : '' }}</li></template></ul>
  </div>
</template>

<style scoped>
.house { display: grid; gap: var(--space-5); justify-items: start; min-width: 0; }
.house__sheet { position: relative; width: 100%; }
/* Where the page says how high it may stand (`--tall`), all its floors are seen in one window. */
.house--laid .house__sheet { width: min(100%, (var(--tall, 4000px) - 22px * (var(--floors) - 1)) / var(--floors) * var(--shape)); margin-inline: auto; }
.house__plan { container-type: inline-size; position: relative; width: 100%; }
.house--laid .house__plan { position: absolute; top: 0; transform-origin: 0 0; }
/* Laid down, a floor leans away from its first corner, and its name stands in the room that this leaves. */
.house__floor { position: absolute; z-index: 2; inset: -8px auto auto -10px; padding: var(--space-1) var(--space-4) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-lead); color: var(--hq-ink); background: var(--hq-plate); border-radius: var(--corner-pill); box-shadow: 0 5px 14px -3px rgb(6 30 40 / 0.34); }
.house__name { position: absolute; transform: translate(-50%, calc(-100% - 5px)); max-width: 32%; padding: var(--space-1) var(--space-3); text-align: center; border-radius: var(--corner-inner); background: var(--hq-plate); color: var(--hq-ink); font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-lead); box-shadow: 0 4px 12px -3px rgb(6 30 40 / 0.34); }
.house__who { position: absolute; transform: translate(-50%, -50%); }
.house__who > * { border-color: var(--hq-sign-paper); box-shadow: 0 5px 10px -2px rgb(30 18 8 / 0.5); }
@container (max-width: 600px) {
  .house__name { transform: translate(-50%, calc(-100% - 2px)); font-size: var(--type-0); padding: 0 var(--space-1); }
  .house__who > * { zoom: 0.6; }
}
@media (max-width: 699px) { .house { gap: var(--space-6); } .house__floor { inset-block-start: -22px; padding: var(--space-1) var(--space-3) var(--space-1); font-size: var(--type-0); } }
</style>
