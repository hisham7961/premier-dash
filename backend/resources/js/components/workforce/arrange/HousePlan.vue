<script setup>
/* The house to look at: its floors laid above one another, or one of them from above with the names of its rooms, and whoever sits there. */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { namesIn, sittersOf } from '../../../lib/workforce/arrange.js';
import { readPlan } from '../../../office/plan.js';
import { LAID, UPRIGHT, laidShape, standApart } from '../../../office/standing.js';
import { inTheirRoom } from '../../../lib/workforce/plates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    layout: { type: Object, required: true },
    seats: { type: Array, default: () => [] },
    /** What this plan is, for whoever hears it: it says the rooms and who is in them. */
    label: { type: String, required: true },
    /** Rooms that differ from those of the plan beside it: they have an outline and a word. */
    marked: { type: Set, default: () => new Set() },
    /** One of them that is asked about. */
    chosen: { type: String, default: null },
    /** The page has the floors to choose from, for more than one plan. */
    bare: { type: Boolean, default: false },
});
const HOUSE = 'house';
/** The floor in view; `house` for all of them, which is also where one begins. */
const view = defineModel('floor', { type: String, default: null });

const { t, locale } = useI18n();
const RIM = 0.7;
const world = computed(() => readPlan(props.layout));
const names = computed(() => namesIn(props.layout, locale.value));
const sitters = computed(() => sittersOf(props.seats));
/** The whole house first, where its floors can be read above one another. */
const isHouse = computed(() => world.value.floors.length > 1 && world.value.floors.length <= 4 && (view.value === null || view.value === HOUSE));
watch(() => props.layout, () => { if (!props.bare && !props.layout.floors.some(({ id }) => id === view.value)) view.value = null; });
const floor = computed(() => (isHouse.value ? null : world.value.floors.find(({ id }) => id === view.value) ?? world.value.floors[0]));
const tabs = computed(() => [...(world.value.floors.length <= 4 ? [{ value: HOUSE, label: t('workforce.office.floors.house') }] : []), ...world.value.floors.map(({ id }) => ({ value: id, label: names.value.get(id) }))]);
/* So many pixels a metre has here: a face keeps to the scale of the plan, and whoever sits close together stands apart. */
const metre = ref(26);
const face = computed(() => Math.round(Math.max(18, Math.min(34, metre.value * (isHouse.value ? 1.12 : 1.05)))));
const size = () => ({ w: (face.value + 5) / metre.value, h: (face.value + 5) / metre.value });
const sheets = computed(() => (isHouse.value ? [...world.value.floors].reverse() : [floor.value]).map((one) => {
    const [wide, deep] = [one.width + 2 * RIM, one.depth + 2 * RIM];
    const at = ({ x, z }) => ({ left: `${((x + RIM) / wide) * 100}%`, top: `${((z + RIM) / deep) * 100}%` });
    const people = props.seats.filter(({ seat, floor: on }) => seat && on === one.id).map((sits) => ({ who: sitters.value.get(sits.key), room: sits.room, seat: world.value.seats.get(sits.seat) })).filter(({ who, seat }) => who && seat);

    return {
        floor: one, name: names.value.get(one.id), laid: laidShape(wide, deep), seats: [...world.value.seats.values()].filter((seat) => seat.floor === one.id),
        people: standApart(people.map(({ who, seat }) => ({ who, x: seat.x, z: seat.z })), size, { laid: isHouse.value, width: one.width, depth: one.depth }).map(({ who, x, z }) => ({ who, x, z, at: at({ x, z }) })),
        rooms: one.rooms.map((room) => ({ id: room.id, at: at({ x: room.x + room.w / 2, z: room.z + room.d }), name: names.value.get(room.id), who: people.filter((sits) => sits.room === room.id).map(({ who }) => inLocale(who, 'name', locale.value)) })),
    };
}));

/* The names stand where they cover nobody. They are measured, so that they are laid once they are there. */
const root = ref(null);
const plates = new Map();
let watching = null;
/** A name that becomes smaller or larger is laid again. */
const keep = (id) => (plate) => { if (plate) { if (plates.get(id) !== plate) watching?.observe(plate); plates.set(id, plate); } else plates.delete(id); };
const laid = ref(new Map());
function lay() {
    const paper = root.value?.querySelector?.('.house__plan');
    if (!paper?.offsetWidth) return;
    const [sheet] = sheets.value;
    const m = paper.offsetWidth / (sheet.floor.width + 2 * RIM);
    if (Math.abs(m - metre.value) > 0.2) { metre.value = m; nextTick(lay); return; }
    if (isHouse.value) return;
    const half = face.value / 2 + 2;
    laid.value = inTheirRoom(
        sheet.floor.rooms.map((room) => ({ id: room.id, x: (room.x + RIM) * m, y: (room.z + RIM) * m, w: room.w * m, h: room.d * m })), (id) => ({ width: plates.get(id)?.offsetWidth ?? 0, height: plates.get(id)?.offsetHeight ?? 0 }),
        sheet.people.map(({ x, z }) => ({ x: (x + RIM) * m - half, y: (z + RIM) * m - half, width: 2 * half, height: 2 * half })), { width: paper.offsetWidth, height: paper.offsetHeight },
    );
}
onMounted(() => {
    lay();
    if (typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(lay);
    for (const plate of plates.values()) watching.observe(plate);
    watch(sheets, () => { for (const paper of root.value?.querySelectorAll('.house__plan') ?? []) watching.observe(paper); }, { immediate: true, flush: 'post' });
});
onBeforeUnmount(() => watching?.disconnect());
watch([sheets, () => props.marked], () => nextTick(lay));
const plateAt = (room) => { const at = laid.value.get(room.id); return at ? { left: `${at.x}px`, top: `${at.y}px`, transform: 'none' } : room.at; };
</script>

<template>
  <div ref="root" class="house" :class="{ 'house--laid': isHouse }">
    <SegmentedTabs v-if="!bare && world.floors.length > 1" :model-value="floor?.id ?? HOUSE" :options="tabs" :aria-label="t('workforce.arrange.rooms.floors')" @update:model-value="(id) => { view = id; }" />
    <div v-for="sheet in sheets" :key="sheet.floor.id" class="house__sheet" dir="ltr" aria-hidden="true" :style="isHouse ? { aspectRatio: sheet.laid.shape, '--shape': sheet.laid.shape, '--floors': sheets.length } : null">
      <span v-if="isHouse" class="house__floor"><bdi>{{ sheet.name }}</bdi></span>
      <div class="house__plan" :style="isHouse ? { width: sheet.laid.wide, left: sheet.laid.aside, transform: LAID } : null">
        <PlanDrawing :floor="sheet.floor" :seats="sheet.seats" :standing="isHouse" :marked="marked" :chosen="chosen" />
        <template v-if="!isHouse"><span v-for="room in sheet.rooms" :key="room.id" :ref="keep(room.id)" class="house__name" :class="{ 'house__name--marked': marked.has(room.id), 'house__name--chosen': room.id === chosen }" :style="plateAt(room)"><bdi>{{ room.name }}</bdi><small v-if="marked.has(room.id)">{{ t('workforce.arrange.versions.altered') }}</small></span></template>
        <span v-for="one in sheet.people" :key="one.who.id" class="house__who" :style="[one.at, isHouse ? { transform: `translate(-50%, -50%) ${UPRIGHT} translateY(-55%)` } : null]" :title="inLocale(one.who, 'name', locale)"><WhoFace :who="one.who" :size="face" /></span>
      </div>
    </div>
    <ul class="sr-only" :aria-label="label"><template v-for="sheet in sheets" :key="sheet.floor.id"><li v-for="room in sheet.rooms" :key="room.id">{{ room.name }}{{ marked.has(room.id) ? ` (${t('workforce.arrange.versions.altered')})` : '' }}{{ room.who.length > 0 ? `: ${room.who.join(locale === 'ar' ? '، ' : ', ')}` : '' }}</li></template></ul>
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
.house__name small { display: block; font-size: var(--type-0); font-weight: var(--weight-word); color: var(--hq-muted); }
.house__name--marked { box-shadow: 0 0 0 2px var(--hq-chosen); }
.house__name--chosen { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.house__name--chosen small { color: inherit; }
.house__who :deep(.face__mark) { display: none; }
.house__who { position: absolute; transform: translate(-50%, -50%); }
.house__who > * { border-color: var(--hq-sign-paper); box-shadow: 0 5px 10px -2px rgb(30 18 8 / 0.5); }
@container (max-width: 600px) {
  .house__name { font-size: var(--type-0); line-height: var(--leading-head); padding: 0 var(--space-1); }
}
/* In a hand the word under each changed room would lie on its neighbours: the ring says it here, and the list under the plan in words. */
@container (max-width: 400px) { .house__name small { display: none; } }
@media (max-width: 699px) { .house { gap: var(--space-6); } .house__floor { inset-block-start: -22px; padding: var(--space-1) var(--space-3) var(--space-1); font-size: var(--type-0); } }
</style>
