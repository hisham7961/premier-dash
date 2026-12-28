<script setup>
/*
 * What can be put into the office: furniture by kind, and whole rooms, those of the product and those this office kept.
 * A tile is carried into the picture, or pressed and finds its place by itself; so does a key.
 */
import { computed, ref } from 'vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import { CATALOGUE } from '../../../office/arrange/catalogue.js';
import { FURNITURE } from '../../../office/plan.js';
import { ROOM_SETS, asRoomSet } from '../../../office/roomsets.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { pictureOf } from '../../../office/arrange/pictures.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `Arranging`, or null while the picture is not there yet. */
    tools: { type: Object, default: null },
    /** `GET layout/choices`. */
    choices: { type: Object, required: true },
    /** `GET room-sets`. */
    sets: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.catalogue.${key}`, values);
const group = ref('work');
const groups = computed(() => [...Object.keys(CATALOGUE), 'rooms'].map((value) => ({ value, label: word(`groups.${value}`) })));
const called = computed(() => new Map(props.choices.furniture.map((one) => [one.key, inLocale(one, 'label', locale.value)])));
const kinds = computed(() => CATALOGUE[group.value] ?? []);

const metres = (n) => formatNumber(n, { decimals: 1 });
const size = (w, d) => isolateFigures(word('size', { w: metres(w), d: metres(d) }));
/** The rooms of the product as they are furnished for nobody in particular. */
const rooms = ROOM_SETS.map((name) => ({ id: name, name, room: asRoomSet(name) }));
const own = computed(() => props.sets.map((one) => ({ id: `s${one.id}`, says: inLocale(one, 'name', locale.value), desks: one.desks, room: one.room })));
const desksIn = (room) => room.pieces.reduce((all, { kind }) => all + FURNITURE[kind].seats.filter((seat) => seat.kind === 'work').length, 0);
const told = ({ room }) => [size(room.w, room.d), desksIn(room) > 0 && isolateFigures(tn('workforce.arrange.desks', desksIn(room), { n: formatNumber(desksIn(room)) }))].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/** A pointer carries it; a press without a pointer is a key, and it finds its place. */
const hold = (what, event) => { if (event.button === 0 || event.button === undefined) props.tools?.hold(what, event); };
const place = (event, what) => { if (event.detail) return; if (typeof what === 'string') props.tools?.add(what); else props.tools?.addRoom(what); };
</script>

<template>
  <div class="cat">
    <SegmentedTabs v-model="group" class="cat__groups" :options="groups" :aria-label="word('title')" />
    <p class="cat__how">{{ word('how') }}</p>
    <ul v-if="group !== 'rooms'" class="cat__tiles">
      <li v-for="kind in kinds" :key="kind">
        <button type="button" class="tile" :disabled="tools === null" @pointerdown="hold(kind, $event)" @click="place($event, kind)">
          <img v-if="pictureOf(kind)" :src="pictureOf(kind)" alt="" width="96" height="72" draggable="false" /><span>{{ called.get(kind) ?? kind }}</span>
        </button>
      </li>
    </ul>
    <template v-else>
      <h3 v-if="own.length > 0">{{ word('own') }}</h3>
      <ul v-if="own.length > 0" class="cat__rooms">
        <li v-for="one in own" :key="one.id"><button type="button" class="room" :disabled="tools === null" @pointerdown="hold(one.room, $event)" @click="place($event, one.room)"><bdi>{{ one.says }}</bdi><small>{{ told(one) }}</small></button></li>
      </ul>
      <h3>{{ word('ready') }}</h3>
      <ul class="cat__rooms">
        <li v-for="one in rooms" :key="one.id"><button type="button" class="room" :disabled="tools === null" @pointerdown="hold(one.room, $event)" @click="place($event, one.room)"><bdi>{{ word(`sets.${one.name}`) }}</bdi><small>{{ told(one) }}</small></button></li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.cat { display: grid; gap: var(--space-3); }
.cat__groups { flex-wrap: wrap; border-radius: var(--corner-tile); }
.cat__how { margin: 0; padding-inline: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
h3 { margin: var(--space-1) var(--space-1) 0; font-size: var(--type-2); font-weight: var(--weight-lead); color: var(--text); }
ul { margin: 0; padding: 0; list-style: none; }
.cat__tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2); }
/* A thing on its shelf, with the light on it. It comes towards the hand. */
.tile { display: grid; justify-items: center; align-content: end; gap: var(--space-2); width: 100%; height: 100%; padding: var(--space-3) var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: radial-gradient(90% 70% at 50% 38%, var(--hq-plan-ground-lit), var(--hq-plan-ground)); color: var(--hq-ink); font: inherit; font-size: var(--type-0); line-height: var(--leading-head); font-weight: var(--weight-name); cursor: grab; touch-action: none; user-select: none; transition: scale var(--time-quick) var(--spring); }
.tile img { width: 100%; max-width: 124px; height: auto; pointer-events: none; filter: drop-shadow(0 8px 7px rgb(20 30 36 / 0.26)); transition: transform var(--time-base) var(--spring); }
.tile:hover:not(:disabled) img { transform: translateY(-4px) scale(1.05); }
.tile:active:not(:disabled) { cursor: grabbing; scale: 0.97; }
.tile:focus-visible, .room:focus-visible { outline: 3px solid var(--hq-chosen); outline-offset: 2px; }
.tile:disabled, .room:disabled { cursor: default; }
.tile:disabled img { opacity: 0.55; }
.cat__rooms { display: grid; gap: var(--space-2); }
.room { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: var(--space-1) var(--space-2); width: 100%; min-height: 44px; padding: var(--space-3) var(--space-4); border: 0; border-radius: var(--corner-inner); background: var(--up); color: var(--text); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); text-align: start; cursor: grab; touch-action: none; user-select: none; }
.room:hover:not(:disabled) { color: var(--on-bone); background: var(--bone); }
.room small { font-size: var(--type-0); font-weight: 500; color: inherit; opacity: 0.8; }
@media (prefers-reduced-motion: reduce) { .tile, .tile img { transition: none; } }
</style>
