<script setup>
/*
 * The light plan: the same floors, rooms, people, signs and counts as the model, drawn flat and made of buttons.
 * It needs no graphics card, loads nothing besides and does everything that the model does. A whole house is
 * its floors on one sheet, from the roof down.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import RoomPlate from './RoomPlate.vue';
import WhoFace from '../shared/WhoFace.vue';
import { floorOf, othersIn, signOf, whoIs } from '../../../lib/workforce/office.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { readPlan } from '../../../office/plan.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    picture: { type: Object, required: true },
    picked: { type: String, default: null },
    /** `{ building, floor }`. */
    place: { type: Object, required: true },
    names: { type: Boolean, default: false },
    /** Rooms the page is narrowed to: what is in the others steps back. */
    narrowed: { type: Array, default: null },
    /** 1 fits the page; more is nearer. */
    near: { type: Number, default: 1 },
});
const emit = defineEmits(['pick', 'place']);

const RIM = 0.7;
const { t, locale } = useI18n();
const root = ref(null);
const plan = computed(() => readPlan(props.picture.layout));
/** The names in both languages are those of the answer; the reading of the plan keeps what is drawn. */
const nameOf = computed(() => new Map(props.picture.layout.floors.flatMap((floor) => [floor, ...floor.rooms]).map((one) => [one.id, inLocale(one, 'label', locale.value)])));
const picturedSeats = computed(() => [...plan.value.seats.values()]);

/** Where somebody is on their floor: at their seat, or beside the others in the middle of the room. */
const people = computed(() => {
    const loose = new Map();

    return props.picture.figures.filter((one) => one.room !== null).map((one) => {
        const seat = plan.value.seats.get(one.seat);
        const room = plan.value.rooms.get(one.room);
        if (!seat && !room) return null;
        const place = loose.get(one.room) ?? 0;
        if (!seat) loose.set(one.room, place + 1);

        return { one, floor: floorOf(props.picture.layout, one), at: seat ? { x: seat.x, z: seat.z } : { x: room.centre.x + ((place % 4) - 1.5) * 1.1, z: room.centre.z + Math.floor(place / 4) * 1.1 } };
    }).filter(Boolean);
});

const held = computed(() => new Set(props.picture.gatherings.map(({ room }) => room).filter(Boolean)));
const lit = computed(() => new Set(props.picture.figures.filter((one) => one.is_at_work && one.seat && one.posture !== 'stand').map(({ seat }) => seat)));
const sheets = computed(() => (props.place.building ? [...plan.value.floors].reverse() : plan.value.floors.filter(({ id }) => id === props.place.floor)).map((floor) => {
    const [wide, deep] = [floor.width + 2 * RIM, floor.depth + 2 * RIM];
    const at = ({ x, z }) => ({ left: `${((x + RIM) / wide) * 100}%`, top: `${((z + RIM) / deep) * 100}%` });

    return {
        floor, shape: (wide / deep).toFixed(3), name: nameOf.value.get(floor.id), count: props.picture.counts.floors[floor.id] ?? null,
        seats: picturedSeats.value.filter((seat) => seat.floor === floor.id && !['stand', 'entry', 'lift'].includes(seat.kind)),
        rooms: floor.rooms.map((room) => ({ ...room, style: { ...at({ x: room.centre.x, z: room.z }), maxWidth: `${(room.w / wide) * 104}%` } })),
        people: people.value.filter((one) => one.floor === floor.id).map(({ one, at: where }) => ({ one, style: at(where) })),
    };
}));
const isQuiet = (room) => props.narrowed !== null && !props.narrowed.includes(room);
const told = (one) => [inLocale(one, 'name', locale.value), saidIn(one.said, locale.value), one.doing?.title].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/** Whoever was chosen elsewhere is brought into view where the plan is larger than its place. */
const bring = () => nextTick(() => { if (props.near > 1) root.value?.querySelector('[aria-pressed="true"]')?.scrollIntoView?.({ block: 'nearest', inline: 'center' }); });
watch(() => [props.picked, props.place.floor, props.near], bring);
onMounted(bring);
</script>

<template>
  <div ref="root" class="flat" :class="{ 'flat--house': place.building, 'flat--names': names }">
    <section v-for="sheet in sheets" :key="sheet.floor.id" class="sheet" :aria-label="sheet.name">
      <h2 v-if="place.building" class="sheet__head"><RoomPlate size="floor" :name="sheet.name" :count="sheet.count" @click="emit('place', { floor: sheet.floor.id })" /></h2>
      <div class="sheet__paper" :style="{ width: `calc(${near} * min(100%, (100cqh - ${place.building ? 70 : 6}px) * ${sheet.shape}))` }">
        <PlanDrawing :floor="sheet.floor" :seats="sheet.seats" :chosen="picked" :lit="lit" :held="held" :rim="RIM" />
        <button
          v-for="{ one, style } in sheet.people" :key="one.id" type="button" class="one" :class="{ 'one--chosen': one.id === picked, 'one--quiet': isQuiet(one.room) }" :style="style" :aria-pressed="one.id === picked"
          :aria-label="told(one)" :title="told(one)" @click="emit('pick', { kind: 'figure', id: one.id })"
        >
          <span class="one__face"><WhoFace :who="whoIs(one)" :size="34" /><MarkSign v-if="signOf(one) !== 'none'" class="one__sign" :sign="signOf(one)" :size="17" /></span>
          <bdi v-if="!place.building && (names || one.id === picked)" class="one__name">{{ inLocale(one, 'name', locale) }}</bdi>
        </button>
        <template v-if="!place.building">
          <span v-for="room in sheet.rooms" :key="room.id" class="sheet__plate" :style="room.style"><RoomPlate :name="nameOf.get(room.id)" :count="picture.counts.rooms[room.id]" :others="othersIn(picture.gatherings, room.id)" :chosen="picked === room.id" :quiet="isQuiet(room.id)" @click="emit('pick', { kind: 'room', id: room.id })" /></span>
        </template>
      </div>
    </section>
    <p v-if="people.length === 0" class="flat__none">{{ t('workforce.office.plan.nobody') }}</p>
  </div>
</template>

<style scoped>
.flat { container-type: size; display: grid; align-content: safe center; gap: 20px; height: 100%; padding: 26px 28px 84px; overflow: auto; background: var(--hq-paper); }
.flat--house { grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr)); align-items: center; }
.sheet { min-width: 0; }
.sheet__head { display: flex; justify-content: center; margin: 0 0 6px; }
/* The plan is not mirrored: the house stands in Arabic as it stands in English. */
.sheet__paper { position: relative; container-type: inline-size; direction: ltr; margin-inline: auto; }
.sheet__plate { position: absolute; display: flex; justify-content: center; width: max-content; transform: translate(-50%, -58%); }
.sheet__plate > * { max-width: 100%; }
.one { position: absolute; display: grid; justify-items: center; padding: 0; font: inherit; color: var(--hq-ink); background: none; border: 0; border-radius: 12px; cursor: pointer; transform: translate(-50%, -17px); }
.one__face { position: relative; display: block; border-radius: 12px; box-shadow: var(--e2); transition: transform 140ms var(--enter); }
.one__sign { position: absolute; inset-block-start: -7px; inset-inline-end: -8px; }
.one:hover { z-index: 2; }
.one:hover .one__face { transform: scale(1.08); }
.one:focus-visible { outline: 3px solid var(--hq-teal-ink); outline-offset: 3px; }
.one--chosen { z-index: 3; }
.one--chosen .one__face { outline: 3px solid var(--hq-teal-ink); outline-offset: 2px; }
.one--quiet { opacity: 0.4; }
.one__name { margin-block-start: 3px; padding: 0 7px; font-size: 11.5px; line-height: 18px; font-weight: 600; white-space: nowrap; background: var(--hq-card); border-radius: 9px; box-shadow: var(--e2); }
.one--chosen .one__name { color: var(--hq-on-teal); background: var(--hq-teal); }
/* The faces keep to the scale of the plan, so that two at neighbouring desks never cover one another. */
@container (max-width: 860px) { .one { scale: 0.76; } }
@container (max-width: 560px) { .one { scale: 0.56; } .one__face::after { content: ''; position: absolute; inset: -9px; } }
.flat__none { grid-column: 1 / -1; margin: 0; text-align: center; color: var(--hq-muted); }
@media (max-width: 899px) { .flat { padding: 22px 10px 70px; gap: 14px; } }
</style>
