<script setup>
/*
 * Choose how somebody looks in the office: a face, and the colours they wear there. The faces and the colours are
 * those of `resources/office/cast.json`, which the server and the engine of the picture read as well.
 */
import { computed, useId } from 'vue';
import cast from '../../../../office/cast.json' with { type: 'json' };
import WhoFace from './WhoFace.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    legend: { type: String, required: true },
    /** `ai`, or `human` for a colleague who chooses for themselves. */
    being: { type: String, default: 'ai' },
});
/** `{ cast, cloth, accent }`, or null where nobody has chosen. */
const look = defineModel({ type: Object, default: null });

const { t } = useI18n();
const word = (key, values) => t(`workforce.parts.look.${key}`, values);
const id = useId();
const faces = Object.entries(cast.cast).map(([key, { usual, dress, shape }], at) => ({ key, usual, n: String(at + 1), says: word('face', { n: at + 1, shape: word(`shapes.${shape}`), dress: word(`dress.${dress}`) }) }));
const colours = (list) => list.map((value) => ({ value, label: word(`colours.${value}`) }));
const [cloths, accents] = [colours(cast.cloths), colours(cast.accents)];
const chosen = computed(() => look.value?.cast ?? null);

/** Each as it is worn: `office/cast/dress.js` dyes with the same. */
const SWATCHES = {
    cloth: { navy: 'var(--hq-cloth-navy)', charcoal: 'var(--hq-cloth-charcoal)', sand: 'var(--hq-cloth-sand)', slate: 'var(--hq-cloth-slate)', olive: 'var(--hq-cloth-olive)', burgundy: 'var(--hq-cloth-burgundy)', ivory: 'var(--hq-cloth-ivory)', black: 'var(--hq-cloth-black)' },
    accent: { teal: 'var(--hq-accent-teal)', white: 'var(--hq-accent-white)', sky: 'var(--hq-accent-sky)', sand: 'var(--hq-accent-sand)', rose: 'var(--hq-accent-rose)', silver: 'var(--hq-accent-silver)' },
};
/** Somebody else begins in what suits them. */
const choose = ({ key, usual: [cloth, accent] }) => { look.value = { cast: key, cloth, accent }; };
</script>

<template>
  <fieldset class="look">
    <legend>{{ legend }}</legend>
    <div class="look__faces">
      <label v-for="one in faces" :key="one.key" class="look__one">
        <input type="radio" class="sr-only" :name="id" :value="one.key" :checked="one.key === chosen" @change="choose(one)" />
        <WhoFace :who="{ being, look: { cast: one.key }, name: one.n }" :size="72" pictured />
        <span class="sr-only">{{ one.says }}</span>
      </label>
    </div>
    <template v-if="chosen">
      <fieldset v-for="[part, list] in [['cloth', cloths], ['accent', accents]]" :key="part" class="look__wear">
        <legend>{{ word(part) }}</legend>
        <div class="look__colours">
          <label v-for="one in list" :key="one.value" class="look__colour">
            <input type="radio" class="sr-only" :name="`${id}-${part}`" :value="one.value" :checked="look[part] === one.value" @change="look = { ...look, [part]: one.value }" />
            <span class="look__swatch" :style="{ background: SWATCHES[part][one.value] }" aria-hidden="true" /><span>{{ one.label }}</span>
          </label>
        </div>
      </fieldset>
    </template>
  </fieldset>
</template>

<style scoped>
.look, .look__wear { margin: 0; padding: 0; border: 0; min-width: 0; }
legend { padding: 0; margin-block-end: var(--space-2); font-weight: var(--weight-name); }
.look__faces { display: grid; grid-template-columns: repeat(auto-fill, minmax(82px, 1fr)); gap: var(--space-2); }
.look__one { display: grid; place-items: center; padding: var(--space-2); border-radius: var(--corner-inner); cursor: pointer; }
.look__one:hover { background: var(--control); }
.look__one:has(input:checked) { background: var(--bone); }
.look__one:has(input:focus-visible), .look__colour:has(input:focus-visible) { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
/* What the figure is chosen for is said by the page, and not at each of them. */
.look__one :deep(.face__mark) { display: none; }
.look__wear { margin-block-start: var(--space-5); }
/* Every colour with its word; the chosen one is black, or white in the dark. */
.look__colours { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.look__colour { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 44px; padding-block: var(--space-1); padding-inline: var(--space-2) var(--space-4); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); background: var(--control); border-radius: var(--corner-pill); cursor: pointer; }
.look__colour:hover { background: var(--control-lit); }
.look__colour:has(input:checked) { color: var(--on-bone); background: var(--bone); }
.look__swatch { flex: none; width: 28px; height: 28px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px rgb(128 128 128 / 0.5); }
</style>
