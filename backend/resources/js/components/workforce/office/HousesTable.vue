<script setup>
/*
 * The houses of all offices the reader may open, as models on a table, lit floor by floor by how many work
 * there now. Without graphics their fronts are drawn. A house is opened by pressing it, its plate or its card.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import HouseFront from '../../office/HouseFront.vue';
import { asHouse } from '../../../lib/workforce/office.js';
import { inLocale } from '../../../lib/bilingual.js';
import { motionAllowed } from '../../../lib/motion.js';
import { onceItIsSeen } from '../../../lib/firstPicture.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { onTheirBoards } from '../../../lib/workforce/plates.js';

const props = defineProps({
    houses: { type: Array, required: true },
    /** The house of the office in view. */
    here: { type: String, default: null },
    /** Models, and not their fronts. */
    model: { type: Boolean, default: true },
    /** So much of the picture lies under the panels of the page. */
    rims: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['open', 'trouble']);

const { t, locale } = useI18n();
const ui = useUiStore();
const [canvas, root] = [ref(null), ref(null)];
const isReady = ref(false);
const plates = new Map();
let [table, spots, isGone] = [null, [], false];

const keep = (id) => (plate) => { if (plate) plates.set(id, plate); else plates.delete(id); };
const rim = (side) => props.rims[side] ?? 0;
const within = computed(() => ({ paddingBlock: `${rim('top')}px ${rim('bottom')}px`, paddingInline: locale.value === 'ar' ? `${rim('right')}px ${rim('left')}px` : `${rim('left')}px ${rim('right')}px` }));
const tellOf = (house) => (house.of > 0 ? t('workforce.office.atWorkOf', { n: house.at_work, of: house.of }) : t('workforce.office.houses.empty'));
const drawn = computed(() => props.houses.slice(0, 12));

function lay() {
    if (!root.value) return;
    const box = { width: root.value.clientWidth - rim('left') - rim('right'), height: root.value.clientHeight - rim('top') - rim('bottom') };
    const shown = new Map(onTheirBoards(spots.map((one) => ({ ...one, x: one.x - rim('left'), y: one.y - rim('top') })), (id) => ({ width: plates.get(id)?.offsetWidth ?? 0, height: plates.get(id)?.offsetHeight ?? 0 }), box).map((one) => [one.id, one]));
    for (const [id, plate] of plates) {
        const at = shown.get(id);
        plate.style.visibility = at ? 'visible' : 'hidden';
        if (at) plate.style.transform = `translate(${at.x + rim('left')}px, ${at.y + rim('top')}px)`;
    }
}

onMounted(async () => {
    if (!props.model) return;
    try {
        await onceItIsSeen();
        const { openTable } = await import('../../../office/table.js');
        if (isGone) return;
        table = openTable(canvas.value, {
            offices: drawn.value.map(asHouse), light: ui.resolvedTheme, motion: motionAllowed() ? 'full' : 'still', quality: 'auto', rims: props.rims,
            onPick: (what) => { if (what) emit('open', props.houses.find(({ id }) => id === what.id)); },
            onHover: (what) => { canvas.value.style.cursor = what ? 'pointer' : ''; },
            onSpots: (all) => { spots = all; lay(); },
            onReady: () => { isReady.value = true; lay(); },
            onTrouble: (what) => { if (what !== 'back') emit('trouble', what); },
        });
        table.select(props.here);
    } catch {
        if (!isGone) emit('trouble', 'no_graphics');
    }
});
onBeforeUnmount(() => { isGone = true; table?.close(); });
watch(() => props.houses, () => table?.setOffices(drawn.value.map(asHouse)));
watch(() => props.rims, (rims) => table?.setRims(rims));
watch(() => ui.resolvedTheme, (light) => table?.setLight(light));
</script>

<template>
  <div v-if="model" ref="root" class="houses">
    <canvas ref="canvas" class="houses__canvas" tabindex="0" role="img" :aria-label="t('workforce.office.houses.label')" />
    <div class="houses__plates">
      <button v-for="(house, index) in drawn" :key="house.id" :ref="keep(house.id)" type="button" :dir="locale === 'ar' ? 'rtl' : 'ltr'" class="houses__plate" :class="{ 'houses__plate--here': house.id === here }" :aria-current="house.id === here ? 'true' : undefined" @click="emit('open', house)">
        <span class="houses__nr num" aria-hidden="true">{{ index + 1 }}</span><bdi>{{ inLocale(house, 'name', locale) }}</bdi><small>{{ tellOf(house) }}</small>
      </button>
    </div>
  </div>
  <ul v-else class="fronts" :style="within">
    <li v-for="house in houses" :key="house.id">
      <button type="button" class="fronts__one" :class="{ 'fronts__one--here': house.id === here }" :aria-current="house.id === here ? 'true' : undefined" @click="emit('open', house)">
        <HouseFront :lit="asHouse(house).lit" />
        <span class="fronts__plate"><bdi class="fronts__name">{{ inLocale(house, 'name', locale) }}</bdi><span class="fronts__told">{{ tellOf(house) }}</span></span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.houses { position: relative; height: 100%; overflow: hidden; background: var(--hq-paper); }
.houses__canvas { display: block; width: 100%; height: 100%; touch-action: none; }
.houses__canvas:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -3px; border-radius: var(--corner-inner); }
.houses__plates { position: absolute; inset: 0; pointer-events: none; direction: ltr; }
.houses__plate { position: absolute; inset: 0 auto auto 0; visibility: hidden; display: grid; justify-items: center; max-width: 212px; padding: var(--space-1) var(--space-3) var(--space-2); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-lead); text-align: center; color: var(--hq-ink); background: var(--hq-plate); border: 0; border-radius: var(--corner-small); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); cursor: pointer; pointer-events: auto; }
.houses__plate bdi { overflow-wrap: anywhere; text-wrap: balance; }
.houses__plate small { font-size: var(--type-0); font-weight: var(--weight-word); color: var(--hq-muted); }
.houses__plate:hover { background: var(--hq-tint); }
.houses__plate:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.houses__plate--here, .houses__plate--here:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.houses__plate--here small { color: inherit; }
.houses__nr { display: none; }
/* On a phone a number stands at each house, and the list beside it says whose it is. */
@media (max-width: 699px) {
    .houses__plate { min-width: 30px; min-height: 30px; padding: 0 var(--space-2); place-content: center; border-radius: var(--corner-pill); }
    .houses__plate bdi, .houses__plate small { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .houses__nr { display: block; }
}
/* The fronts of all houses in one street: one ground under all of them, and under it whose each is. */
.fronts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); align-content: safe center; height: 100%; margin: 0; overflow: hidden auto; isolation: isolate; background: var(--hq-plan-sky); list-style: none; }
.fronts > li { display: grid; grid-template-rows: subgrid; grid-row: span 2; row-gap: 0; min-width: 0; }
.fronts > li:last-child { z-index: -1; }
.fronts__one { display: grid; grid-template-rows: subgrid; grid-row: span 2; align-items: end; justify-items: center; width: 100%; padding: 0; font: inherit; color: var(--hq-ink); background: none; border: 0; cursor: pointer; }
.fronts__plate { display: grid; align-self: start; justify-items: center; max-width: calc(100% - var(--space-3)); margin-block: var(--space-2) var(--space-5); padding: var(--space-2) var(--space-4) var(--space-2); text-align: center; border-radius: var(--corner-inner); }
.fronts__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; text-wrap: balance; }
.fronts__told { font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
.fronts__one:hover .fronts__plate { background: var(--hq-glass); }
.fronts__one:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -2px; border-radius: var(--corner-inner); }
.fronts__one--here .fronts__plate, .fronts__one--here:hover .fronts__plate { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.fronts__one--here .fronts__told { color: inherit; }
@media (max-width: 899px) { .fronts { grid-template-columns: repeat(2, minmax(0, 1fr)); } .fronts__plate { padding-inline: var(--space-2); } .fronts__name { font-size: var(--type-1); } }
</style>
