<script setup>
/*
 * The light plan: the same floors, rooms, people, signs and counts as the model, drawn flat and made of buttons.
 * It needs no graphics card, loads nothing besides and does everything that the model does. A whole house is
 * its floors above one another, each laid down as on a table, from the roof down; one floor is read straight from above.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import RoomPlate from './RoomPlate.vue';
import WhoFace from '../shared/WhoFace.vue';
import { floorOf, othersIn, signOf, whoIs } from '../../../lib/workforce/office.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { readPlan } from '../../../office/plan.js';
import { LAID, UPRIGHT, laidShape, standApart } from '../../../office/standing.js';
import { inTheirRoom } from '../../../lib/workforce/plates.js';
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
/** So many pixels a metre of the plan has: a face keeps to the scale of the plan, and whoever sits close together stands apart. */
const metre = ref(24);
const face = computed(() => Math.round(Math.max(24, Math.min(34, metre.value * (isLaid.value ? 1.12 : 1.2)))));
const isNamed = (id) => !props.place.building && (props.names || id === props.picked);
/** How large somebody is drawn, with their sign and, where it stands there, their name; in metres of the plan. */
function sizeOf({ one }) {
    const [sign, name] = [face.value * 0.36, isNamed(one.id) ? Math.min(150, 20 + (inLocale(one, 'name', locale.value) ?? '').length * 6.6) : 0];

    return { w: Math.max(face.value + sign + 6, name + 4) / metre.value, h: (face.value + 10 + (name ? 24 : 0)) / metre.value };
}
const sheets = computed(() => (props.place.building ? [...plan.value.floors].reverse() : plan.value.floors.filter(({ id }) => id === props.place.floor)).map((floor) => {
    const [wide, deep] = [floor.width + 2 * RIM, floor.depth + 2 * RIM];
    const at = ({ x, z }) => ({ left: `${((x + RIM) / wide) * 100}%`, top: `${((z + RIM) / deep) * 100}%` });

    return {
        floor, shape: (wide / deep).toFixed(3), laid: laidShape(wide, deep), name: nameOf.value.get(floor.id), count: props.picture.counts.floors[floor.id] ?? null,
        seats: picturedSeats.value.filter((seat) => seat.floor === floor.id && !['stand', 'entry', 'lift'].includes(seat.kind)),
        rooms: floor.rooms.map((room) => ({ ...room, style: { ...at({ x: room.centre.x, z: room.z }), maxWidth: `${(room.w / wide) * 104}%` } })),
        people: standApart(people.value.filter((one) => one.floor === floor.id).map(({ one, at: where }) => ({ one, ...where })), sizeOf, { laid: isLaid.value, width: floor.width, depth: floor.depth }).map(({ one, x, z }) => ({ one, x, z, style: at({ x, z }) })),
    };
}));
const isQuiet = (room) => props.narrowed !== null && !props.narrowed.includes(room);
const told = (one) => [inLocale(one, 'name', locale.value), saidIn(one.said, locale.value), one.doing?.title].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/** Whoever was chosen elsewhere is brought into view where the plan is larger than its place. */
const bring = () => nextTick(() => { if (props.near > 1) root.value?.querySelector('[aria-pressed="true"]')?.scrollIntoView?.({ block: 'nearest', inline: 'center' }); });
watch(() => [props.picked, props.place.floor, props.near], bring);
onMounted(bring);

/* The plates of the rooms of a floor stand where they cover nobody. They are measured, so that they are laid once they are there. */
const plates = new Map();
let watching = null;
/** A plate that becomes smaller or larger, as with its letters, is laid again. */
const keep = (id) => (plate) => { if (plate) { if (plates.get(id) !== plate) watching?.observe(plate); plates.set(id, plate); } else plates.delete(id); };
const laid = ref(new Map());
/** No room beside the floors for their names. A window below 1000 pixels never has it. */
const isTight = ref(false);
function lay() {
    const paper = root.value?.querySelector?.('.sheet__paper');
    if (!paper?.offsetWidth) return;
    isTight.value = root.value.firstElementChild.clientWidth < 720 || globalThis.innerWidth < 1000;
    const sheet = sheets.value[0];
    if (!sheet) return;
    const now = paper.offsetWidth / (sheet.floor.width + 2 * RIM);
    if (Math.abs(now - metre.value) > 0.2) { metre.value = now; nextTick(lay); return; }
    if (props.place.building) return;
    const [m, half] = [now, face.value / 2];
    const seen = sheet.people.map(({ one, x, z }) => {
        const name = isNamed(one.id) ? sizeOf({ one }).w * m : 0;

        return { x: (x + RIM) * m - Math.max(half, name / 2) - 2, y: (z + RIM) * m - half - 8, width: Math.max(2 * half + 12, name) + 4, height: 2 * half + 10 + (name ? 24 : 0) };
    });
    laid.value = inTheirRoom(sheet.floor.rooms.map((room) => ({ id: room.id, x: (room.x + RIM) * m, y: (room.z + RIM) * m, w: room.w * m, h: room.d * m })), (id) => ({ width: plates.get(id)?.offsetWidth ?? 0, height: plates.get(id)?.offsetHeight ?? 0 }), seen, { width: paper.offsetWidth, height: paper.offsetHeight });
}
onMounted(() => {
    lay();
    if (typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(lay);
    // What the panels leave of the picture changes without the picture itself changing.
    for (const one of [root.value, root.value.firstElementChild, ...plates.values()]) watching.observe(one);
    watch(sheets, () => { for (const paper of root.value?.querySelectorAll('.sheet__paper') ?? []) watching.observe(paper); }, { immediate: true, flush: 'post' });
});
onBeforeUnmount(() => watching?.disconnect());
watch([sheets, () => props.near, () => props.rims], () => nextTick(lay));
const plateAt = (room) => { const at = laid.value.get(room.id); return at ? { left: `${at.x}px`, top: `${at.y}px`, transform: 'none' } : room.style; };
</script>

<template>
  <div ref="root" class="flat" :class="{ 'flat--house': place.building && !isLaid, 'flat--laid': isLaid, 'flat--tight': isTight, 'flat--names': names }" :style="free">
    <div class="flat__free" :style="{ '--floors': sheets.length }">
      <section v-for="sheet in sheets" :key="sheet.floor.id" class="sheet" :aria-label="sheet.name" :style="isLaid ? { aspectRatio: sheet.laid.shape, width: `calc(${near} * min(100%, (100cqh - 20px - var(--between, 24px) * var(--floors)) / var(--floors) * ${sheet.laid.shape}))` } : null">
        <h2 v-if="place.building" class="sheet__head"><RoomPlate size="floor" :data-at="`floor:${sheet.floor.id}`" :name="sheet.name" :count="sheet.count" @click="emit('place', { floor: sheet.floor.id })" /></h2>
        <div class="sheet__paper" :style="isLaid ? { width: sheet.laid.wide, left: sheet.laid.aside, transform: LAID } : { width: `calc(${near} * min(100%, (100cqh - ${place.building ? 70 : 6}px) * ${sheet.shape}))` }">
          <PlanDrawing :floor="sheet.floor" :seats="sheet.seats" :chosen="picked" :lit="lit" :held="held" :rim="RIM" :standing="isLaid" />
          <button
            v-for="{ one, style } in sheet.people" :key="one.id" :data-at="`figure:${one.id}`" type="button" class="one" :class="[`one--${signOf(one)}`, { 'one--chosen': one.id === picked, 'one--quiet': isQuiet(one.room) }]" :style="[style, { '--face': `${face}px` }, isLaid ? { transform: `translate(-50%, -50%) ${UPRIGHT} translateY(-55%)` } : null]" :aria-pressed="one.id === picked"
            :aria-label="told(one)" :title="told(one)" @click="emit('pick', { kind: 'figure', id: one.id })"
          >
            <span class="one__face"><WhoFace :who="whoIs(one)" :size="face" /><MarkSign v-if="signOf(one) !== 'none'" class="one__sign" :sign="signOf(one)" :size="Math.max(12, Math.round(face / 2))" /></span>
            <bdi v-if="isNamed(one.id)" class="one__name">{{ inLocale(one, 'name', locale) }}</bdi>
          </button>
          <template v-if="!place.building">
            <span v-for="room in sheet.rooms" :key="room.id" :ref="keep(room.id)" class="sheet__plate" :style="plateAt(room)"><RoomPlate :data-at="`room:${room.id}`" :name="nameOf.get(room.id)" :count="picture.counts.rooms[room.id]" :others="othersIn(picture.gatherings, room.id)" :chosen="picked === room.id" :quiet="isQuiet(room.id)" @click="emit('pick', { kind: 'room', id: room.id })" /></span>
          </template>
        </div>
      </section>
      <p v-if="people.length === 0 && picture.figures.length > 0" class="flat__none">{{ t('workforce.office.plan.nobody') }}</p>
    </div>
  </div>
</template>

<style scoped>
.flat { height: 100%; overflow: auto; background: var(--hq-plan-sky); }
.flat__free { container-type: size; display: grid; align-content: safe center; gap: var(--space-5); height: 100%; }
.flat--house .flat__free { grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr)); align-items: center; }
.flat--laid .flat__free { justify-items: center; gap: var(--space-5); direction: ltr; }
.sheet { min-width: 0; }
.sheet__head { display: flex; justify-content: center; margin: 0 0 var(--space-2); }
.flat--laid .sheet { position: relative; }
/* Laid down, a floor leans away from its first corner, and its name stands in the room that this leaves. */
.flat--laid .sheet__head { position: absolute; z-index: 5; inset: -8px auto auto max(-96px, (100% - 100cqw) / 2); margin: 0; }
/* The plan is not mirrored: the house stands in Arabic as it stands in English. */
.sheet__paper { position: relative; container-type: inline-size; direction: ltr; margin-inline: auto; }
.flat--laid .sheet__paper { position: absolute; top: 0; margin: 0; transform-origin: 0 0; }
.sheet__plate { position: absolute; display: flex; justify-content: center; width: max-content; transform: translate(-50%, -58%); }
.sheet__plate > * { max-width: 100%; }
.sheet__plate :deep(.plate__name) { white-space: normal; overflow: visible; text-align: center; line-height: 1.35; }
.one { position: absolute; display: grid; justify-items: center; padding: 0; font: inherit; color: var(--hq-ink); background: none; border: 0; border-radius: 12px; cursor: pointer; transform: translate(-50%, calc(var(--face) / -2)); }
.one__face { position: relative; display: grid; border-radius: 30%; box-shadow: 0 0 0 2px var(--hq-sign-paper), 0 6px 12px -2px rgb(30 18 8 / 0.5); transition: transform 140ms var(--enter); }
/* Whoever is at work has light round them, and whoever waits for somebody a ring of the colour of their sign. */
.one--busy .one__face { box-shadow: 0 0 0 3px var(--hq-sign-busy), 0 0 22px 6px var(--hq-plan-lamp); }
.one--waits .one__face { box-shadow: 0 0 0 3px var(--hq-sign-waits), 0 6px 12px -2px rgb(30 18 8 / 0.5); }
.one--failed .one__face { box-shadow: 0 0 0 3px var(--hq-sign-failed), 0 6px 12px -2px rgb(30 18 8 / 0.5); }
.one__sign { position: absolute; inset-block-start: calc(var(--face) * -0.24); inset-inline-end: calc(var(--face) * -0.26); }
.one:hover { z-index: 2; }
.one:hover .one__face { transform: scale(1.08); }
.one:focus-visible { outline: 3px solid var(--hq-lead); outline-offset: 3px; }
.one--chosen { z-index: 6; }
.one--chosen .one__face { outline: 3px solid var(--hq-chosen); outline-offset: 3px; }
.one--quiet { opacity: 0.4; }
.one__name { margin-block-start: var(--space-1); padding: 0 var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); white-space: nowrap; background: var(--hq-card); border-radius: var(--corner-small); box-shadow: 0 4px 10px rgb(6 30 40 / 0.25); }
.one--chosen .one__name { color: var(--hq-on-chosen); background: var(--hq-chosen); }
/* A small face is still pressed with a finger. */
.one__face::after { content: ''; position: absolute; inset: min(0px, (var(--face) - 34px) / 2); }
.one__face :deep(.face__mark) { display: none; }
.flat__none { grid-column: 1 / -1; margin: 0; text-align: center; color: var(--hq-muted); }
/* Where no room is left beside a floor, its name stands above it, clear of whoever sits at the back wall. */
.flat--tight.flat--laid .flat__free { --between: 52px; gap: var(--space-7); }
.flat--tight.flat--laid .sheet__head { inset: -48px auto auto 0; }
.flat--tight.flat--laid .sheet__head :deep(.plate) { min-width: 0; gap: var(--space-2); }
@media (max-width: 999px) {
    .flat { padding: var(--space-7) var(--space-3) calc(var(--space-8) + var(--space-2)) !important; }
    .flat__free { gap: var(--space-4); }
    .flat--tight.flat--laid .flat__free { --between: 72px; gap: var(--space-8); }
    .flat--tight.flat--laid .sheet__head { inset-block-start: calc(-1 * var(--space-8)); }
}
</style>
