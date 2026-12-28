<script setup>
/*
 * The picture in the middle of the page: the model where this device can draw it, else the light plan, and
 * either of them by choice. It holds what belongs to looking, and never what belongs to the office.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import FlatPlan from './FlatPlan.vue';
import HousesTable from './HousesTable.vue';
import OfficeModel from './OfficeModel.vue';
import StageTools from './StageTools.vue';
import { floorOf, pickedIn, roundThrough } from '../../../lib/workforce/office.js';
import { motionAllowed } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const props = defineProps({
    picture: { type: Object, required: true },
    picked: { type: String, default: null },
    /** `{ building, floor }`. */
    place: { type: Object, required: true },
    narrowed: { type: Array, default: null },
    /** The houses of the table once they are known, or null where there is only this one. */
    all: { type: Array, default: null },
    /** What lies over the picture at its edges, `{ top, bottom, left, right }` in pixels: the house keeps to the rest. */
    rims: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['choose', 'place', 'open']);
const isFull = defineModel('full', { type: Boolean });
const houses = defineModel('houses', { type: Boolean });

const { t, locale } = useI18n();
const store = useWorkforceStore();
const word = (key) => t(`workforce.office.stage.${key}`);
const EACH = 7000;
const [NEAREST, STEP] = [2.8, 0.45];

/** Why this device gets the plan although nobody chose it: no graphics, less motion asked for, a saved connection, or too slow. */
const cannot = ref(typeof WebGL2RenderingContext === 'undefined' ? 'no_graphics' : null);
const isTender = () => !motionAllowed() || globalThis.navigator?.connection?.saveData === true;
const isModel = computed(() => cannot.value === null && (store.drawing === null ? !isTender() : store.drawing === 'model'));
const said = ref(cannot.value);
const model = ref(null);
/** Until the model stands the house is seen as its plan, and can be used as that. */
const stands = ref(false);
watch([isModel, () => props.picture.office.id, locale, houses], () => { stands.value = false; });
const [names, near, rounds] = [ref(false), ref(1), ref(false)];

function draw(as) {
    if (as === 'model') cannot.value = typeof WebGL2RenderingContext === 'undefined' ? 'no_graphics' : null;
    said.value = cannot.value;
    store.setDrawing(as);
}
function trouble(what) {
    if (!['no_graphics', 'lost', 'files_missing'].includes(what)) return;
    cannot.value = what;
    said.value = what;
}
function slow() {
    // Only where nobody asked for the model: whoever did keeps it and is told.
    if (store.drawing === null) cannot.value = 'slow';
    said.value = 'slow';
}

/** Goes to a floor, or out before the house. The model tells of it when it is there (`place`). */
const show = (where) => model.value?.goTo(where);
function goTo(id) {
    const found = pickedIn(props.picture, id);
    if (found === null) return;
    const floor = found.kind === 'room' ? found.room.floor : found.figure.room === null ? null : floorOf(props.picture.layout, found.figure);
    if (floor === null) return;
    if (props.place.floor !== floor) emit('place', { floor });
    model.value?.goTo(found.kind === 'room' ? { room: id } : { figure: id });
}
function pick(what) {
    if (what === null) { if (props.picked !== null) emit('choose', null); return; }
    if (what.kind === 'floor') { emit('place', { floor: what.id }); show({ floor: what.id }); return; }
    emit('choose', what.id);
}
/** The model stands and is what the tools act on; until then they act on the plan that is seen. */
const isSeen = computed(() => isModel.value && stands.value);
/** Whoever was in the plan with the keyboard goes on in the model, at the same person, room or floor. */
function ready() {
    const at = document.activeElement?.closest?.('.stage__first [data-at]')?.dataset.at;
    stands.value = true;
    if (near.value > 1) { model.value?.nearer(1); near.value = 1; }
    if (at) nextTick(() => model.value?.take({ kind: at.split(':')[0], id: at.slice(at.indexOf(':') + 1) }));
}
function nearer(steps) {
    if (isSeen.value) model.value?.nearer(steps);
    else near.value = Math.max(1, Math.min(NEAREST, near.value + steps * STEP));
}
function whole() {
    near.value = 1;
    if (isSeen.value) model.value?.whole();
}

/* A round through the house: from one who works to the next, until the last of them or until somebody touches the picture. */
let timer = null;
const stop = () => { rounds.value = false; };
watch(rounds, (goes) => {
    clearInterval(timer);
    if (!goes) return;
    const way = roundThrough(props.picture);
    const next = () => {
        const id = way.shift();
        if (id === undefined) { stop(); emit('choose', null); if (props.picture.layout.floors.length > 1) { emit('place', { building: true }); show({ building: true }); } return; }
        if (id !== props.picked) emit('choose', id);
    };
    next();
    timer = setInterval(next, EACH);
});
onBeforeUnmount(() => clearInterval(timer));
const canRound = computed(() => roundThrough(props.picture).length > 1);

defineExpose({ isModel, goTo, show, bring: (errand) => model.value?.bring(errand) });
</script>

<template>
  <section class="stage" :class="{ 'stage--full': isFull }" :aria-label="word('label')" @pointerdown="(event) => { if (!event.target.closest('.stage__tools')) stop(); }">
    <HousesTable v-if="houses && all !== null" :key="isModel" :houses="all" :here="`o${picture.office.id}`" :model="isModel" :rims="rims" @open="(house) => emit('open', house)" @trouble="trouble" />
    <OfficeModel
      v-else-if="isModel" :key="`${picture.office.id}/${locale}`" ref="model" :picture="picture" :picked="picked" :start="place.building ? { building: true } : { floor: place.floor }" :names="names" :narrowed="narrowed" :rims="rims"
      @pick="pick" @place="(where) => emit('place', where)" @trouble="trouble" @slow="slow" @touched="stop" @ready="ready"
    />
    <FlatPlan v-else :picture="picture" :picked="picked" :place="place" :names="names" :narrowed="narrowed" :near="near" :rims="rims" @pick="pick" @place="(where) => emit('place', where)" />

    <Transition name="stage__first"><FlatPlan v-if="isModel && !stands && !(houses && all !== null)" class="stage__first" :picture="picture" :picked="picked" :place="place" :names="names" :near="near" :narrowed="narrowed" :rims="rims" @pick="pick" @place="(where) => emit('place', where)" /></Transition>

    <p v-if="said" class="stage__said" role="status">{{ word(`trouble.${said}`) }} <button type="button" @click="said = null">{{ word('understood') }}</button></p>
    <StageTools
      v-model:names="names" v-model:rounds="rounds" v-model:houses="houses" v-model:full="isFull" class="stage__tools" :style="{ '--from': `${rims.top ?? 0}px`, '--to': houses && all !== null && !isModel ? '38%' : `${rims.bottom ?? 0}px` }" :drawing="isModel ? 'model' : 'plan'" :can-round="canRound" :has-houses="all !== null"
      @nearer="nearer" @whole="whole" @draw="draw"
    />
  </section>
</template>

<style scoped>
.stage { position: relative; height: 100%; min-width: 0; overflow: hidden; background: var(--hq-paper); }
.stage__first { position: absolute; inset: 0; z-index: 1; }
.stage__first-leave-active { transition: opacity var(--time-slow) var(--spring); }
.stage__first-leave-to { opacity: 0; }
.stage__tools { position: absolute; inset-block-end: 12px; inset-inline: 0; z-index: 4; margin-inline: auto; }
.stage__said { position: absolute; inset-block-start: 12px; inset-inline: 12px; z-index: 4; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; width: fit-content; max-width: 560px; margin: 0 auto; padding: 8px 16px; font-size: 13.5px; line-height: 1.5; color: var(--hq-ink); background: var(--hq-card); border-radius: 20px; box-shadow: var(--hq-glass-shade); }
.stage__said button { min-height: 32px; padding: 2px 8px; font: inherit; font-weight: 600; color: var(--hq-lead); background: none; border: 0; border-radius: 12px; cursor: pointer; }
.stage__said button:focus-visible { outline: 2px solid var(--hq-lead); }
@media (min-width: 1000px) {
    /* At the edge the reading starts from, one above another. */
    .stage__tools { inset-block: var(--from) var(--to); inset-inline: 14px auto; margin-block: auto; height: fit-content; }
    .stage__said { inset-block-start: 132px; inset-inline: 116px 336px; }
}
</style>
