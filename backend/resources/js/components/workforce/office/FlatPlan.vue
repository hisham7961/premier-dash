<script setup>
/*
 * The light plan: the same floors, rooms, people, signs and counts as the model, drawn flat and made of buttons.
 * It needs no graphics card, loads nothing besides and does everything that the model does. A whole house is
 * its floors above one another, each laid down as on a table, from the roof down; one floor is read straight from above.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import RoomPlate from './RoomPlate.vue';
import WhoFace from '../shared/WhoFace.vue';
import { floorOf, othersIn, signOf, whoIs } from '../../../lib/workforce/office.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { readPlan } from '../../../office/plan.js';
import { LAID, UPRIGHT, laidShape } from '../../../office/standing.js';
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
    /** What lies over the plan at its edges, in pixels. */
    rims: { type: Object, default: () => ({}) },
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
/** So many floors are read above one another in one window; more of them stand side by side, straight from above. */
const STACKED = 4;
const isLaid = computed(() => props.place.building && plan.value.floors.length <= STACKED);
const free = computed(() => { const { top = 0, bottom = 0, left = 0, right = 0 } = props.rims; return { paddingBlock: `${top + 14}px ${bottom + 14}px`, paddingLeft: `${left + 14}px`, paddingRight: `${right + 14}px` }; });
const sheets = computed(() => (props.place.building ? [...plan.value.floors].reverse() : plan.value.floors.filter(({ id }) => id === props.place.floor)).map((floor) => {
    const [wide, deep] = [floor.width + 2 * RIM, floor.depth + 2 * RIM];
    const at = ({ x, z }) => ({ left: `${((x + RIM) / wide) * 100}%`, top: `${((z + RIM) / deep) * 100}%` });

    return {
        floor, shape: (wide / deep).toFixed(3), laid: laidShape(wide, deep), name: nameOf.value.get(floor.id), count: props.picture.counts.floors[floor.id] ?? null,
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
  <div ref="root" class="flat" :class="{ 'flat--house': place.building && !isLaid, 'flat--laid': isLaid, 'flat--names': names }" :style="free">
    <div class="flat__free" :style="{ '--floors': sheets.length }">
      <section v-for="sheet in sheets" :key="sheet.floor.id" class="sheet" :aria-label="sheet.name" :style="isLaid ? { aspectRatio: sheet.laid.shape, width: `calc(${near} * min(100%, (100cqh - 20px - var(--between, 26px) * var(--floors)) / var(--floors) * ${sheet.laid.shape}))` } : null">
        <h2 v-if="place.building" class="sheet__head"><RoomPlate size="floor" :name="sheet.name" :count="sheet.count" @click="emit('place', { floor: sheet.floor.id })" /></h2>
        <div class="sheet__paper" :style="isLaid ? { width: sheet.laid.wide, left: sheet.laid.aside, transform: LAID } : { width: `calc(${near} * min(100%, (100cqh - ${place.building ? 70 : 6}px) * ${sheet.shape}))` }">
          <PlanDrawing :floor="sheet.floor" :seats="sheet.seats" :chosen="picked" :lit="lit" :held="held" :rim="RIM" :standing="isLaid" />
          <button
            v-for="{ one, style } in sheet.people" :key="one.id" type="button" class="one" :class="[`one--${signOf(one)}`, { 'one--chosen': one.id === picked, 'one--quiet': isQuiet(one.room) }]" :style="[style, isLaid ? { transform: `translate(-50%, -50%) ${UPRIGHT} translateY(-55%)` } : null]" :aria-pressed="one.id === picked"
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
  </div>
</template>

<style scoped>
.flat { height: 100%; overflow: auto; background: radial-gradient(75% 70% at 50% 42%, var(--hq-plan-ground-lit), var(--hq-plan-ground)); }
.flat__free { container-type: size; display: grid; align-content: safe center; gap: 20px; height: 100%; }
.flat--house .flat__free { grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr)); align-items: center; }
.flat--laid .flat__free { justify-items: center; gap: 26px; direction: ltr; }
.sheet { min-width: 0; }
.sheet__head { display: flex; justify-content: center; margin: 0 0 6px; }
.flat--laid .sheet { position: relative; }
/* Laid down, a floor leans away from its first corner, and its name stands in the room that this leaves. */
.flat--laid .sheet__head { position: absolute; z-index: 5; inset: -8px auto auto max(-96px, (100% - 100cqw) / 2); margin: 0; }
/* The plan is not mirrored: the house stands in Arabic as it stands in English. */
.sheet__paper { position: relative; container-type: inline-size; direction: ltr; margin-inline: auto; }
.flat--laid .sheet__paper { position: absolute; top: 0; margin: 0; transform-origin: 0 0; }
.sheet__plate { position: absolute; display: flex; justify-content: center; width: max-content; transform: translate(-50%, -58%); }
.sheet__plate > * { max-width: 100%; }
.sheet__plate :deep(.plate__name) { white-space: normal; overflow: visible; text-align: center; line-height: 1.35; }
.one { position: absolute; display: grid; justify-items: center; padding: 0; font: inherit; color: var(--hq-ink); background: none; border: 0; border-radius: 12px; cursor: pointer; transform: translate(-50%, -17px); }
.one__face { position: relative; display: block; border-radius: 12px; box-shadow: 0 0 0 2px var(--hq-sign-paper), 0 6px 12px -2px rgb(30 18 8 / 0.5); transition: transform 140ms var(--enter); }
/* Whoever is at work has light round them, and whoever waits for somebody a ring of the colour of their sign. */
.one--busy .one__face { box-shadow: 0 0 0 3px var(--hq-sign-busy), 0 0 22px 6px var(--hq-plan-lamp); }
.one--waits .one__face { box-shadow: 0 0 0 3px var(--hq-sign-waits), 0 6px 12px -2px rgb(30 18 8 / 0.5); }
.one--failed .one__face { box-shadow: 0 0 0 3px var(--hq-sign-failed), 0 6px 12px -2px rgb(30 18 8 / 0.5); }
.one__sign { position: absolute; inset-block-start: -8px; inset-inline-end: -9px; }
.one:hover { z-index: 2; }
.one:hover .one__face { transform: scale(1.08); }
.one:focus-visible { outline: 3px solid var(--hq-lead); outline-offset: 3px; }
.one--chosen { z-index: 6; }
.one--chosen .one__face { outline: 3px solid var(--hq-chosen); outline-offset: 3px; }
.one--quiet { opacity: 0.4; }
.one__name { margin-block-start: 5px; padding: 0 8px; font-size: 11.5px; line-height: 18px; font-weight: 600; white-space: nowrap; background: var(--hq-card); border-radius: 9px; box-shadow: 0 4px 10px rgb(6 30 40 / 0.25); }
.one--chosen .one__name { color: var(--hq-on-chosen); background: var(--hq-chosen); }
/* The faces keep to the scale of the plan, so that two at neighbouring desks never cover one another. */
@container (max-width: 860px) { .one { scale: 0.76; } }
@container (max-width: 860px) { .flat--laid .one { scale: 0.8; } }
@container (max-width: 560px) { .one, .flat--laid .one { scale: 0.56; } .one__face::after { content: ''; position: absolute; inset: -9px; } }
.flat__none { grid-column: 1 / -1; margin: 0; text-align: center; color: var(--hq-muted); }
@media (max-width: 999px) {
    .flat { padding: 22px 10px 70px !important; }
    .flat__free { gap: 14px; }
    /* No room beside a floor: its name stands above it. */
    .flat--laid .flat__free { --between: 42px; gap: 38px; }
    .flat--laid .sheet__head { inset: -34px auto auto 0; }
}
@media (max-width: 699px) {
    .flat--laid .flat__free { --between: 58px; gap: 54px; }
    .flat--laid .sheet__head { inset-block-start: -42px; }
}
</style>
