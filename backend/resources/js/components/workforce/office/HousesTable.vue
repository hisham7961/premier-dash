<script setup>
/*
 * The houses of all offices the reader may open, as models on a table, lit floor by floor by how many work
 * there now. Without graphics their fronts are drawn. A house is opened by pressing it, its plate or its card.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import HouseFront from '../../office/HouseFront.vue';
import RoomPlate from './RoomPlate.vue';
import { asHouse } from '../../../lib/workforce/office.js';
import { inLocale } from '../../../lib/bilingual.js';
import { motionAllowed } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { withoutCovering } from '../../../lib/workforce/plates.js';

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

const keep = (id) => (plate) => { if (plate) plates.set(id, plate.$el); else plates.delete(id); };
const told = (house) => ({ at_work: house.at_work, of: house.of });
const rim = (side) => props.rims[side] ?? 0;
const within = computed(() => ({ height: `calc(100% - ${rim('top') + rim('bottom')}px)`, margin: `${rim('top')}px ${rim('right')}px ${rim('bottom')}px ${rim('left')}px` }));
const drawn = computed(() => props.houses.slice(0, 12));

function lay() {
    if (!root.value) return;
    const box = { width: root.value.clientWidth - rim('left') - rim('right'), height: root.value.clientHeight - rim('top') - rim('bottom') };
    const shown = new Map(withoutCovering(spots.map((one) => ({ ...one, x: one.x - rim('left'), y: one.y - rim('top') + 34 })), (id) => ({ width: plates.get(id)?.offsetWidth ?? 0, height: plates.get(id)?.offsetHeight ?? 0 }), box, [], 60).map((one) => [one.id, one]));
    for (const [id, plate] of plates) {
        const at = shown.get(id);
        plate.style.visibility = at ? 'visible' : 'hidden';
        if (at) plate.style.transform = `translate(${at.x + rim('left')}px, ${at.y + rim('top')}px)`;
    }
}

onMounted(async () => {
    if (!props.model) return;
    try {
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
      <RoomPlate v-for="house in drawn" :key="house.id" :ref="keep(house.id)" class="houses__plate" :name="inLocale(house, 'name', locale)" :count="told(house)" @click="emit('open', house)" />
    </div>
  </div>
  <ul v-else class="fronts" :style="within">
    <li v-for="house in houses" :key="house.id">
      <button type="button" class="fronts__one" :class="{ 'fronts__one--here': house.id === here }" :aria-current="house.id === here ? 'true' : undefined" @click="emit('open', house)">
        <HouseFront :lit="asHouse(house).lit" :height="170" />
        <bdi class="fronts__name">{{ inLocale(house, 'name', locale) }}</bdi>
        <span class="fronts__told">{{ house.of > 0 ? t('workforce.office.atWorkOf', { n: house.at_work, of: house.of }) : t('workforce.office.houses.empty') }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.houses { position: relative; height: 100%; overflow: hidden; background: var(--hq-paper); }
.houses__canvas { display: block; width: 100%; height: 100%; touch-action: none; }
.houses__canvas:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -3px; border-radius: var(--corner-inner); }
.houses__plates { position: absolute; inset: 0; pointer-events: none; direction: ltr; }
.houses__plate { position: absolute; inset: 0 auto auto 0; visibility: hidden; }
.fronts { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); align-content: safe center; gap: var(--space-4); height: 100%; margin: 0; padding: var(--space-4); overflow: auto; list-style: none; }
.fronts__one { display: grid; justify-items: center; align-content: end; gap: var(--space-1); width: 100%; height: 100%; padding: var(--space-4) var(--space-3); font: inherit; color: var(--hq-ink); background: var(--hq-card); border: 0; border-radius: var(--corner-tile); cursor: pointer; }
.fronts__one:hover { box-shadow: inset 0 0 0 2px var(--hq-edge); }
.fronts__one:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.fronts__one--here { box-shadow: inset 0 0 0 2px var(--hq-lead); }
.fronts__name { margin-block-start: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.fronts__told { font-size: var(--type-1); color: var(--hq-muted); }
@media (max-width: 899px) { .fronts { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2); padding: var(--space-4) var(--space-3) var(--space-8); } }
</style>
