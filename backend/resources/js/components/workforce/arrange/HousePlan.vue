<script setup>
/* A floor of the house to look at: its plan with the names of the rooms and whoever sits there, and the way to the other floors. */
import { computed, ref, watch } from 'vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { namesIn, sittersOf } from '../../../lib/workforce/arrange.js';
import { readPlan } from '../../../office/plan.js';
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
const chosen = ref(null);
const floor = computed(() => world.value.floors.find(({ id }) => id === chosen.value) ?? world.value.floors[0]);
watch(() => props.layout, () => { if (!props.layout.floors.some(({ id }) => id === chosen.value)) chosen.value = null; });
const tabs = computed(() => world.value.floors.map(({ id }) => ({ value: id, label: names.value.get(id) })));
const seats = computed(() => [...world.value.seats.values()].filter((one) => one.floor === floor.value.id));
const at = ({ x, z }) => ({ left: `${((x + RIM) / (floor.value.width + 2 * RIM)) * 100}%`, top: `${((z + RIM) / (floor.value.depth + 2 * RIM)) * 100}%` });
const people = computed(() => props.seats.filter(({ seat, floor: on }) => seat && on === floor.value.id).map((one) => ({ who: sitters.value.get(one.key), room: one.room, seat: world.value.seats.get(one.seat) })).filter(({ who, seat }) => who && seat));
const rooms = computed(() => floor.value.rooms.map((room) => ({ id: room.id, at: { x: room.x + room.w / 2, z: room.z + room.d }, name: names.value.get(room.id), who: people.value.filter((one) => one.room === room.id).map(({ who }) => inLocale(who, 'name', locale.value)) })));
</script>

<template>
  <div class="house">
    <SegmentedTabs v-if="tabs.length > 1" :model-value="floor.id" :options="tabs" :aria-label="t('workforce.arrange.rooms.floors')" @update:model-value="(id) => { chosen = id; }" />
    <div class="house__plan" dir="ltr" aria-hidden="true">
      <PlanDrawing :floor="floor" :seats="seats" />
      <span v-for="room in rooms" :key="room.id" class="house__name" :style="at(room.at)"><bdi>{{ room.name }}</bdi></span>
      <span v-for="one in people" :key="one.who.id" class="house__who" :style="at(one.seat)" :title="inLocale(one.who, 'name', locale)"><WhoFace :who="one.who" :size="30" /></span>
    </div>
    <ul class="sr-only" :aria-label="label"><li v-for="room in rooms" :key="room.id">{{ room.name }}{{ room.who.length > 0 ? `: ${room.who.join(locale === 'ar' ? '، ' : ', ')}` : '' }}</li></ul>
  </div>
</template>

<style scoped>
.house { display: grid; gap: var(--space-3); justify-items: start; min-width: 0; }
.house__plan { container-type: inline-size; position: relative; width: 100%; padding: 0; border: 1px solid var(--hq-line); border-radius: var(--radius-lg); background: var(--hq-paper); overflow: hidden; }
.house__name { position: absolute; transform: translate(-50%, calc(-100% - 5px)); max-width: 32%; padding: var(--space-1) var(--space-2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; border: 1px solid var(--hq-plate-edge); border-radius: var(--corner-mark); background: var(--hq-plate); color: var(--hq-ink); font-size: var(--type-0); line-height: var(--leading-body); font-weight: 500; }
.house__who { position: absolute; transform: translate(-50%, -50%); }
@container (max-width: 600px) {
  .house__name { transform: translate(-50%, calc(-100% - 2px)); font-size: var(--type-0); padding: 0 var(--space-1); }
  .house__who { transform: translate(-50%, -50%) scale(0.55); }
}
</style>
