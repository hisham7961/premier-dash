<script setup>
/*
 * The office while it is arranged, as the model or as the light plan: the same tools over either (`office/arrange`), the
 * words of the page over both. It tells what was done and never saves. The engine is loaded only for the model; where it
 * cannot draw, `trouble` is told and the page takes the plan.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import IconAct from './IconAct.vue';
import PlanDrawing from '../../office/PlanDrawing.vue';
import PlanMarks from '../../office/PlanMarks.vue';
import UiIcon from '../../UiIcon.vue';
import { asSitting, nameAt } from '../../../lib/workforce/arrange.js';
import { withoutCovering } from '../../../lib/workforce/plates.js';
import { inLocale } from '../../../lib/bilingual.js';
import { motionAllowed } from '../../../lib/motion.js';
import { onceItIsSeen } from '../../../lib/firstPicture.js';
import { readPlan } from '../../../office/plan.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** What one begins with. Later layouts come in through the tools. */
    layout: { type: Object, required: true },
    seats: { type: Array, required: true },
    /** Every room by its id, as it is called now. */
    names: { type: Map, required: true },
    /** `model` or `plan`. */
    as: { type: String, required: true },
    /** `arrange`, or a look at it: `day`, `evening`, `outside`. */
    look: { type: String, default: 'arrange' },
    floor: { type: String, default: null },
    snap: { type: Boolean, default: true },
    office: { type: Object, default: null },
    /** A sentence for a problem. */
    saying: { type: Function, required: true },
});
const emit = defineEmits(['change', 'problems', 'pick', 'place', 'ready', 'trouble', 'held', 'remove']);

const { t, locale } = useI18n();
const ui = useUiStore();
const word = (key, values) => t(`workforce.arrange.stage.${key}`, values);
const [root, box, canvas, over, bar] = [ref(null), ref(null), ref(null), ref(null), ref(null)];
const plates = new Map();
const signs = new Map();
const lastPlaces = new Map();
/** Nothing has to be left free but the other names, and they may still give way along their wall. */
const NOBODY = [{ x: -1, y: -1, width: 0, height: 0 }];
const drawn = shallowRef(null);
const wrong = shallowRef([]);
const chosen = shallowRef(null);
const isReady = ref(false);
const isPlan = computed(() => props.as === 'plan');
/** Until the model stands its floor is seen as it is drawn. */
const first = computed(() => {
    if (isPlan.value || isReady.value) return null;
    const plan = readPlan(props.layout);
    const floor = plan.floors.find(({ id }) => id === props.floor) ?? plan.floors[0];
    return floor ? { floor, seats: [...plan.seats.values()].filter((seat) => seat.floor === floor.id && !['stand', 'entry', 'lift'].includes(seat.kind)) } : null;
});
const canTurn = computed(() => chosen.value?.kind === 'piece');
let tools = null;
let picture = null;
let plan = null;
let sizes = null;
let isGone = false;
let isHeld = false;
const keyOf = ({ code, id, other }) => [code, id, other].join(' ');

const keep = (map, id) => (plate) => { if (plate) map.set(id, plate); else map.delete(id); };
/** `down`: where it goes instead when there is no room above. */
const put = (plate, at, { up = 0, down = -up } = {}) => {
    if (!plate) return;
    const width = box.value?.clientWidth ?? 0;
    const half = (plate.offsetWidth ?? 0) / 2;
    plate.style.visibility = at?.seen ? 'visible' : 'hidden';
    if (at?.seen) plate.style.transform = `translate(${Math.round(Math.max(4, Math.min(width - 2 * half - 4, at.x - half)))}px, ${Math.round(Math.max(4, at.y - up < 4 ? at.y + down : at.y - up))}px)`;
};
/** Written past Vue: it happens with every picture. */
const lay = {
    rooms(spots) {
        const frame = { width: box.value?.clientWidth ?? 0, height: box.value?.clientHeight ?? 0 };
        const sizeOf = (id) => ({ width: plates.get(id)?.offsetWidth ?? 0, height: plates.get(id)?.offsetHeight ?? 0 });
        // Each where it belongs, and a little aside where another stands there already.
        const wanted = spots.filter(({ id, seen }) => seen && plates.has(id)).map((one) => { const size = sizeOf(one.id); const { x, y } = nameAt(one, size, frame.width, isPlan.value); return { id: one.id, seen: true, x: x + size.width / 2, y: y + size.height }; });
        const shown = new Map(withoutCovering(wanted, sizeOf, frame, [], 40, { free: NOBODY, last: lastPlaces }).map((one) => [one.id, one]));
        for (const [id, plate] of plates) {
            const at = shown.get(id);
            plate.style.visibility = at ? 'visible' : 'hidden';
            if (at) plate.style.transform = `translate(${at.x}px, ${at.y}px)`;
        }
    },
    tools(spots) {
        for (const [key, sign] of signs) put(sign, spots.problems.find((one) => keyOf(one) === key), { up: 14 });
        put(bar.value, spots.held || props.look !== 'arrange' ? null : spots.chosen, { up: 62, down: 52 });
        if (isHeld !== spots.held) { isHeld = spots.held; emit('held', isHeld); }
    },
};

const told = {
    onChange: (layout, problems, step) => { wrong.value = problems; emit('change', layout, problems, step); },
    onProblems: (list) => { wrong.value = list; emit('problems', list); },
    /** What the key takes away is asked about like what the button does. */
    onRemove: () => emit('remove'),
    onPick: (taken) => { chosen.value = taken; emit('pick', taken); },
    onSpots: (spots) => { if (spots.problems.some((one) => !signs.has(keyOf(one)))) nextTick(() => lay.tools(spots)); lay.tools(spots); },
};

function begins(layout, snap) {
    if (isPlan.value) {
        return import('../../../office/flat.js').then(({ arrangeFlat }) => {
            if (isGone) return;
            plan = arrangeFlat(over.value, {
                layout, floor: props.floor, snap, still: () => !motionAllowed(), whoSits: (piece) => props.seats.filter(({ seat }) => seat?.startsWith(`${piece}:`)).map(({ key }) => key),
                onDraw: (what) => { drawn.value = what; }, onPlace: (floor) => emit('place', { building: false, floor }), onRooms: lay.rooms, ...told,
            });
            ({ tools } = plan);
            drawsAgain();
            looks(props.look);
            opened();
        });
    }

    return onceItIsSeen().then(() => import('../../../office/engine.js')).then(({ openOffice }) => {
        if (isGone) return;
        picture = openOffice(canvas.value, {
            light: ui.resolvedTheme, motion: motionAllowed() ? 'full' : 'still', quality: 'auto', start: props.floor ? { floor: props.floor } : {},
            sign: { name: inLocale(props.office, 'name', locale.value) ?? '', font: getComputedStyle(root.value).fontFamily },
            onPlace: (place) => emit('place', place), onSpots: ({ rooms }) => lay.rooms(rooms), onReady: opened, onTrouble: (what) => { if (what !== 'back') emit('trouble', what); },
        });
        picture.setLayout(layout);
        picture.setFigures(asSitting(props.seats));
        tools = picture.arrange({ layout, snap, ...told });
        looks(props.look);
    });
}
function opened() {
    if (isGone || isReady.value) return;
    isReady.value = true;
    wrong.value = tools.problems();
    emit('problems', wrong.value);
    emit('ready', tools);
}
/** The plan is as large as its box lets it be: when that changes, what is laid over it goes along. */
function drawsAgain() {
    sizes = new ResizeObserver(() => plan?.draw());
    sizes.observe(over.value);
}
function looks(how) {
    tools?.look(how !== 'arrange');
    picture?.setLight(how === 'day' ? 'light' : how === 'evening' ? 'dark' : ui.resolvedTheme);
    if (picture && how === 'outside') picture.view.goTo({ building: true });
    else if (picture && props.floor) picture.view.goTo({ floor: props.floor });
}
const begin = () => begins(props.layout, props.snap).catch(() => { if (!isGone) emit('trouble', 'no_graphics'); });

onMounted(begin);
onBeforeUnmount(() => { isGone = true; sizes?.disconnect(); plan?.close(); picture?.close(); });
watch(() => props.look, looks);
watch(() => ui.resolvedTheme, () => looks(props.look));
watch(() => props.snap, (yes) => tools?.snap(yes));
watch([() => props.names, locale], () => nextTick(() => plan?.draw()));

defineExpose({
    show(floor) { if (plan) plan.show(floor); else picture?.view.goTo({ floor }); },
    nearer: (steps) => picture?.view.zoomBy(steps),
    whole: () => picture?.view.home(),
    turnBy: (degrees) => picture?.view.turnBy(degrees),
});

const rooms = computed(() => (drawn.value && isPlan.value ? drawn.value.floor.rooms.map(({ id }) => id) : isPlan.value ? [] : [...props.names.keys()].filter((id) => !props.layout.floors.some((floor) => floor.id === id))));
</script>

<template>
  <div ref="root" class="stage" :class="{ 'stage--plan': isPlan }" dir="ltr">
    <div ref="box" class="stage__box" :style="isPlan && drawn ? { '--wide': (drawn.floor.width + 1.4) / (drawn.floor.depth + 1.4) } : null">
      <template v-if="isPlan && drawn"><PlanDrawing :floor="drawn.floor" :seats="drawn.seats" /><PlanMarks :floor="drawn.floor" :sheets="drawn.sheets" :wrong="drawn.wrong" :grid="look === 'arrange'" /></template>
      <div v-if="first" class="stage__first" :style="{ '--wide': (first.floor.width + 1.4) / (first.floor.depth + 1.4) }"><PlanDrawing :floor="first.floor" :seats="first.seats" /></div>
      <div v-if="isPlan" ref="over" class="stage__hand" tabindex="0" role="application" :aria-label="word('plan')" aria-describedby="arrange-keys" />
      <canvas v-else ref="canvas" class="stage__hand" tabindex="0" role="application" :aria-label="word('model')" aria-describedby="arrange-keys" />
      <template v-if="look !== 'outside'"><span v-for="id in rooms" :key="id" :ref="keep(plates, id)" class="stage__name"><bdi>{{ names.get(id) }}</bdi></span></template>
      <span v-for="one in wrong" :key="keyOf(one)" :ref="keep(signs, keyOf(one))" class="stage__wrong" :title="saying(one)"><UiIcon name="alert" :size="16" /></span>
      <div v-show="canTurn" ref="bar" class="stage__bar">
        <IconAct name="turn" :label="word('turn')" shortcut="R" @click="tools?.turn()" /><IconAct name="duplicate" :label="word('copy')" shortcut="Ctrl D" @click="tools?.copy()" /><IconAct name="bin" danger :label="word('remove')" shortcut="Delete" @click="emit('remove')" />
      </div>
    </div>
    <p id="arrange-keys" class="sr-only">{{ word('keys') }}</p>
    <p v-if="!isReady" class="stage__wait" role="status">{{ word('wait') }}</p>
  </div>
</template>

<style scoped>
.stage { position: relative; overflow: hidden; display: grid; place-items: center; min-height: 0; border-radius: var(--corner-tile); background: var(--hq-paper); }
.stage--plan { padding-block: var(--space-8) var(--space-8); background: var(--hq-plan-sky); }
.stage__box { position: relative; width: 100%; height: 100%; }
.stage--plan .stage__box { width: min(100% - 32px, calc((var(--stage-height) - 128px) * var(--wide, 1.4))); height: auto; aspect-ratio: var(--wide, 1.4); }
.stage__first { position: absolute; inset: 0; margin: auto; width: min(100% - 32px, calc((var(--stage-height) - 128px) * var(--wide))); height: fit-content; aspect-ratio: var(--wide); opacity: 0.6; }
.stage__hand { position: absolute; inset: 0; width: 100%; height: 100%; touch-action: none; user-select: none; outline-offset: -3px; }
.stage__hand:focus-visible { outline: 3px solid var(--hq-chosen); border-radius: var(--corner-tile); }
.stage__name { position: absolute; top: 0; left: 0; visibility: hidden; max-width: 190px; padding: var(--space-1) var(--space-3); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; border-radius: var(--corner-pill); box-shadow: 0 5px 14px -3px rgb(6 30 40 / 0.34); background: var(--hq-plate); color: var(--hq-ink); font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); pointer-events: none; }
.stage__wrong { position: absolute; top: 0; left: 0; visibility: hidden; display: grid; place-items: center; width: 26px; height: 26px; border: 2px solid var(--surface); border-radius: var(--corner-pill); background: var(--danger-fill); color: var(--text-on-brand); pointer-events: none; }
.stage__bar { position: absolute; top: 0; left: 0; visibility: hidden; display: flex; gap: var(--space-1); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--surface); box-shadow: 0 8px 22px -6px rgb(6 30 40 / 0.5); }
.stage__wait { position: absolute; inset-block-end: 70px; margin: 0; padding: var(--space-2) var(--space-4); border-radius: var(--corner-pill); background: var(--hq-card); color: var(--hq-muted); font-size: var(--type-1); }
/* In a small window a name goes on in a second line. */
@media (max-width: 999px) {
    .stage--plan { padding-block: var(--space-5); }
    .stage--plan .stage__box { width: calc(100% - var(--space-5)); }
    .stage__name { max-width: 116px; padding: var(--space-1) var(--space-2); line-height: var(--leading-head); text-align: center; white-space: normal; border-radius: var(--corner-small); }
}
</style>
