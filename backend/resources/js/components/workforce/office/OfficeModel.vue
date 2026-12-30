<script setup>
/*
 * The model of the office: the engine in a canvas, and over it the words of the page, which the engine never
 * draws. It is given what the server answered and nothing besides, and tells what was pressed. The engine is
 * loaded here and only here, when the model is shown.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import LeadLines from '../../office/LeadLines.vue';
import MarkSign from '../../office/MarkSign.vue';
import ProgressBar from '../../ProgressBar.vue';
import RoomPlate from './RoomPlate.vue';
import { asDrawn, floorOf, hourIn, othersIn, signOf } from '../../../lib/workforce/office.js';
import { besideTheHouse, namesOver, signs, withoutCovering } from '../../../lib/workforce/plates.js';
import { inLocale } from '../../../lib/bilingual.js';
import { motionAllowed } from '../../../lib/motion.js';
import { onceItIsSeen } from '../../../lib/firstPicture.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    picture: { type: Object, required: true },
    /** What is chosen, somebody or a room. */
    picked: { type: String, default: null },
    /** `{ building: true }` or `{ floor: 'f1' }`: what is seen first. */
    start: { type: Object, default: () => ({}) },
    /** Everybody's name over their head, and not only of who is chosen or pointed at. */
    names: { type: Boolean, default: false },
    /** Rooms the page is narrowed to: the names of the others step back. */
    narrowed: { type: Array, default: null },
    /** What lies over the picture at its edges, in pixels. */
    rims: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['pick', 'place', 'trouble', 'ready', 'slow', 'touched']);

const { t, locale } = useI18n();
const ui = useUiStore();
const [canvas, root] = [ref(null), ref(null)];
const plates = new Map();
/** Where the plate of each room gave way to last. */
const last = new Map();
const lastNames = new Map();
const lines = shallowRef([]);
const part = ref(0);
const isReady = ref(false);
const hovered = ref(null);
/** The room one looks into from near: the others are no longer named, and nobody in them is. */
const near = ref(null);
/** Whoever the keyboard was on in the plan that stood here first: their name stands for as long as it is on it. */
const held = ref(null);
const place = ref({ building: Boolean(props.start.building), floor: props.start.floor ?? null });
let office = null;
let isGone = false;
let spots = null;
let clock = null;
let slowFor = 0;
const TOO_SLOW = 140;

const floors = computed(() => props.picture.layout.floors);
const shownRooms = computed(() => (place.value.building ? [] : (floors.value.find(({ id }) => id === place.value.floor)?.rooms ?? []).filter(({ id }) => near.value === null || id === near.value)));
/** People whose name stands: the chosen first, then who is pointed at, then everybody of the chosen room, or of the floor where all names are asked for. */
const named = computed(() => {
    if (place.value.building) return [];
    const here = props.picture.figures.filter((one) => one.room !== null && floorOf(props.picture.layout, one) === place.value.floor);
    const first = [props.picked, hovered.value, held.value];

    return [...first.map((id) => here.find((one) => one.id === id)).filter(Boolean), ...here.filter((one) => !first.includes(one.id) && (near.value === null || one.room === near.value) && (props.names || one.room === props.picked))]
        .filter((one, index, all) => all.indexOf(one) === index);
});

const sizeOf = (id) => {
    const plate = plates.get(id);

    return { width: plate?.offsetWidth ?? 0, height: plate?.offsetHeight ?? 0 };
};
const keep = (id) => (plate) => { const one = plate?.$el ?? plate; if (one) plates.set(id, one); else plates.delete(id); };

/** Lays the words where the engine says that things are. Written past Vue: it happens with every picture. */
function lay() {
    if (!spots || !root.value) return;
    // The words keep to the part of the picture that is free, and are laid as if there were no other.
    const { left = 0, right = 0, top = 0, bottom = 0 } = props.rims;
    const box = { width: root.value.clientWidth - left - right, height: root.value.clientHeight - top - bottom };
    const inFree = (one) => ({ ...one, x: one.x - left, y: one.y - top });
    const shown = new Map();
    if (place.value.building) {
        const beside = besideTheHouse(spots.floors.filter(({ id }) => plates.has(`floor:${id}`)).map(inFree), (id) => sizeOf(`floor:${id}`), box);
        beside.forEach((one) => shown.set(`floor:${one.id}`, one));
        lines.value = beside.filter(({ line }) => line !== null).map(({ id, line }) => ({ id, points: line.map(([x, y]) => [x + left, y + top]), chosen: id === hovered.value }));
    } else {
        const figures = spots.figures.map(inFree);
        const at = new Map(figures.map((one) => [one.id, one]));
        const people = named.value.map(({ id }) => at.get(id)).filter(Boolean);
        const inTheWay = signs(figures.filter(({ id }) => near.value === null || props.picture.figures.find((one) => one.id === id)?.room === near.value));
        const written = namesOver(people, (id) => sizeOf(`who:${id}`), box, [], inTheWay, lastNames);
        lines.value = written.filter(({ line }) => line !== null).map(({ id, line }) => ({ id, points: line.map(([x, y]) => [x + left, y + top]), chosen: id === props.picked, short: true }));
        const own = new Map(shownRooms.value.map((room, index) => [room.id, index]));
        const rooms = spots.rooms.filter(({ id }) => own.has(id)).map(({ id, wall }) => ({ ...inFree(wall), id })).sort((a, b) => Number(b.id === props.picked) - Number(a.id === props.picked) || Number(props.picture.counts.rooms[b.id]?.of ?? 0) - Number(props.picture.counts.rooms[a.id]?.of ?? 0));
        const laid = withoutCovering(rooms, (id) => sizeOf(`room:${id}`), box, written, 60, { free: inTheWay, last });
        laid.forEach((one) => shown.set(`room:${one.id}`, one));
        written.forEach((one) => shown.set(`who:${one.id}`, one));
    }
    for (const [id, plate] of plates) {
        const at = shown.get(id);
        plate.style.visibility = at ? 'visible' : 'hidden';
        if (at) plate.style.transform = `translate(${at.x + left}px, ${at.y + top}px)`;
    }
    handOn(shown);
}

function show(picture) {
    office.setFigures(asDrawn(picture.figures));
    office.setGatherings(picture.gatherings.filter(({ room }) => room !== null).map(({ id, room, figures, speaking }) => ({ id, room, figures, speaking })));
    office.setCounts(picture.counts.pieces);
}

const colourOf = (style, name) => style.getPropertyValue(`--hq-sign-${name}`).trim();
const tellTheHour = () => office?.setHour(hourIn(props.picture.office.zone));

async function open() {
    try {
        await onceItIsSeen();
        const { openOffice } = await import('../../../office/engine.js');
        if (isGone) return;
        const style = getComputedStyle(root.value);
        office = openOffice(canvas.value, {
            light: ui.resolvedTheme, motion: motionAllowed() ? 'full' : 'still', quality: 'auto', start: props.start, rims: props.rims,
            sign: { name: inLocale(props.picture.office, 'name', locale.value) ?? '', font: style.fontFamily },
            marks: Object.fromEntries(['busy', 'waits', 'review', 'stopped', 'failed', 'done', 'old', 'off'].map((name) => [name, colourOf(style, name)])),
            onPick: (what) => { emit('touched'); emit('pick', what); },
            onHover: (what) => { hovered.value = what?.id ?? null; canvas.value.style.cursor = what ? 'pointer' : ''; },
            onPlace: (where) => { place.value = where; emit('place', where); nextTick(lay); },
            onSpots: (all) => { spots = all; near.value = all.near ?? null; lay(); },
            onLoading: (so) => { part.value = so; },
            onReady: () => { isReady.value = true; emit('ready'); nextTick(lay); },
            onTrouble: (what) => emit('trouble', what),
        });
        office.setLayout(props.picture.layout);
        show(props.picture);
        office.select(props.picked);
        tellTheHour();
        clock = setInterval(() => {
            tellTheHour();
            // Two minutes in a row: a moment in which something else was busy says nothing about the device.
            slowFor = isReady.value && office.stats().frame_ms > TOO_SLOW ? slowFor + 1 : 0;
            if (slowFor === 2) emit('slow');
        }, 60000);
    } catch {
        if (!isGone) emit('trouble', 'no_graphics');
    }
}

onMounted(open);
onBeforeUnmount(() => {
    isGone = true;
    clearInterval(clock);
    office?.close();
});

watch(() => props.picture, (next, last) => {
    if (!office) return;
    if (next.layout.id !== last.layout.id || next.layout.version !== last.layout.version) office.setLayout(next.layout);
    show(next);
    nextTick(lay);
});
watch(() => ui.resolvedTheme, (light) => office?.setLight(light));
watch(() => props.picked, (id) => { office?.select(id); nextTick(lay); });
watch([named, locale, () => props.narrowed], () => nextTick(lay));
watch(hovered, () => nextTick(lay));
watch(() => props.rims, (rims) => { office?.setRims(rims); nextTick(lay); });

/** The keyboard was on somebody or something in the plan: it is given the same here. */
let wanted = null;
async function take({ kind, id }) {
    if (kind === 'figure') held.value = id;
    wanted = `${kind === 'figure' ? 'who' : kind}:${id}`;
    canvas.value?.focus?.({ preventScroll: true });
    await nextTick();
    lay();
}
/** Their plate has the keyboard as soon as it is written, unless it was taken elsewhere meanwhile. */
function handOn(shown) {
    if (wanted === null || !shown.has(wanted)) return;
    const plate = plates.get(wanted);
    wanted = null;
    // A plate can be entered from the picture after the one it is first shown in.
    requestAnimationFrame(() => requestAnimationFrame(() => { if (document.activeElement === canvas.value) plate?.focus?.({ preventScroll: true }); }));
}

defineExpose({
    take,
    goTo: (where) => office?.view.goTo(where),
    follow: (id) => office?.view.follow(id),
    nearer: (steps) => office?.view.zoomBy(steps > 0 ? 1.35 : 1 / 1.35),
    whole: () => office?.view.home(),
    bring: (errand) => office?.bring(errand),
});
</script>

<template>
  <div ref="root" class="model" :class="{ 'model--ready': isReady }" @pointerdown.capture="emit('touched')" @wheel.passive="emit('touched')" @keydown="emit('touched')">
    <canvas ref="canvas" class="model__canvas" tabindex="0" role="img" :aria-label="t('workforce.office.model.label')" aria-describedby="office-model-keys" />
    <p id="office-model-keys" class="sr-only">{{ t('workforce.office.model.keys') }}</p>
    <LeadLines v-if="isReady" :lines="lines" />
    <div v-show="isReady" class="model__plates">
      <template v-if="place.building">
        <RoomPlate
          v-for="floor in floors" :key="floor.id" :ref="keep(`floor:${floor.id}`)" class="model__plate" size="floor" :name="inLocale(floor, 'label', locale)" :count="picture.counts.floors[floor.id]"
          @click="emit('pick', { kind: 'floor', id: floor.id })"
        />
      </template>
      <template v-else>
        <RoomPlate
          v-for="room in shownRooms" :key="room.id" :ref="keep(`room:${room.id}`)" class="model__plate" :name="inLocale(room, 'label', locale)" :count="picture.counts.rooms[room.id]" :others="othersIn(picture.gatherings, room.id)" :chosen="picked === room.id"
          :quiet="narrowed !== null && !narrowed.includes(room.id)" @click="emit('pick', { kind: 'room', id: room.id })"
        />
        <button
          v-for="one in named" :key="one.id" :ref="keep(`who:${one.id}`)" type="button" :dir="locale === 'ar' ? 'rtl' : 'ltr'" class="model__plate who" :class="{ 'who--chosen': one.id === picked }" :aria-pressed="one.id === picked"
          @click="emit('pick', { kind: 'figure', id: one.id })" @blur="held = null"
        >
          <MarkSign v-if="signOf(one) !== 'none'" :sign="signOf(one)" :size="13" /><bdi class="who__name">{{ inLocale(one, 'name', locale) }}</bdi><span v-if="one.id === picked || one.id === hovered" class="who__state">{{ one.said[locale] }}</span>
        </button>
      </template>
    </div>
    <div v-if="!isReady" class="model__opening" role="status">
      <p>{{ t('workforce.office.model.opening') }}</p>
      <ProgressBar :percent="part * 100" :height="4" aria-hidden="true" />
    </div>
  </div>
</template>

<style scoped>
.model { position: relative; height: 100%; overflow: hidden; background: var(--hq-paper); }
.model__canvas { display: block; width: 100%; height: 100%; opacity: 0; touch-action: none; transition: opacity var(--time-slow) var(--spring); }
.model--ready .model__canvas { opacity: 1; }
.model__canvas:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -3px; border-radius: var(--corner-inner); }
/* The picture is not mirrored, so its words are placed from its left edge in both languages. */
.model__plates { position: absolute; inset: 0; pointer-events: none; direction: ltr; }
/* From the same corner whichever way its own words run. */
.model__plate { position: absolute; inset: 0 auto auto 0; visibility: hidden; }
.who {
    border: 0;
    font-family: inherit;
    cursor: pointer;
    pointer-events: auto;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    padding-block: var(--space-1);
    padding-inline: var(--space-1) var(--space-2);
    font-size: var(--type-0);
    line-height: var(--leading-body);
    font-weight: var(--weight-name);
    white-space: nowrap;
    color: var(--hq-ink);
    background: var(--hq-card);
    border-radius: var(--corner-small);
    box-shadow: 0 4px 12px rgb(6 30 40 / 0.25);
}
.who:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.who__state { font-weight: 500; color: var(--hq-muted); }
.who--chosen { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.who--chosen .who__state { color: inherit; opacity: 0.86; }
.model__opening { position: absolute; z-index: 2; inset-block-end: calc(var(--space-4) + v-bind("`${rims.bottom ?? 0}px`")); inset-inline: 0; display: grid; justify-items: center; gap: var(--space-2); pointer-events: none; }
.model__opening > :last-child { width: 160px; }
.model__opening p { margin: 0; padding: var(--space-2) var(--space-4); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--hq-ink); background: var(--hq-glass); border-radius: var(--corner-pill); box-shadow: var(--hq-glass-shade); }
</style>
