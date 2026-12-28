<script setup>
/*
 * The map: every center and every page this reader may open, one press away, and a search over all of them and over the
 * records behind them. The field stands over everything and is the first thing the
 * keyboard has; each center is a block of its own colour with its light in it, and the pages of the chosen one stand beside them on a
 * black piece, in a small window under it. Once something is typed the centers give way to what was found.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import CenterLight from './CenterLight.vue';
import SearchBox from '../SearchBox.vue';
import UiIcon from '../UiIcon.vue';
import UiModal from '../UiModal.vue';
import { centerOfMenu, hueOnTheMap } from '../../lib/centerOf.js';
import { useNamedPages } from '../../composables/useNamedPages.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, required: true },
    /** From `useAreas()`. */
    areas: { type: Array, required: true },
    /** Opened to look for something: the field has the keyboard. */
    looks: { type: Boolean, default: false },
});
const emit = defineEmits(['close']);

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const { everywhere } = useNamedPages();

const chosen = ref(null);
const finder = ref(null);
const area = computed(() => props.areas.find(({ key }) => key === chosen.value) ?? null);
const parts = computed(() => (area.value === null ? [] : area.value.groups.length > 0 ? area.value.groups : [{ key: area.value.key, name: null, pages: area.value.pages }]));

watch(() => props.open, async (open) => {
    if (!open) return;
    chosen.value = (props.areas.find(({ current }) => current) ?? props.areas[0])?.key ?? null;
    if (!props.looks) return;
    // The dialog takes the keyboard as it opens, and the field after it.
    await nextTick();
    await nextTick();
    finder.value?.focusField();
}, { immediate: true });
watch(() => route.path, () => { if (props.open) emit('close'); });
</script>

<template>
  <UiModal lightly :open="open" :title="t('nav.map')" size="lg" @close="$emit('close')">
    <div class="map">
      <SearchBox v-if="!auth.isFromOutside" ref="finder" inline class="map__find" name="map-search" :pages="everywhere" />
      <div class="map__all" :style="{ '--rows': Math.ceil(areas.length / 2) }">
        <template v-for="(one, at) in areas" :key="one.key">
          <button type="button" class="map__area block" :class="[`block--${hueOnTheMap(one.key)}`, { 'map__area--on': one.key === chosen, 'map__area--last': at === areas.length - 1 && at % 2 === 0 }]" :style="{ '--i': at }" :aria-expanded="one.key === chosen" @click="chosen = one.key">
            <CenterLight :center="centerOfMenu(one.key)" class="map__light" />
            <UiIcon :name="one.icon" :size="20" /><span class="map__called">{{ one.name }}</span>
          </button>
          <div v-if="one.key === chosen" class="map__pages ink" :class="{ 'map__pages--one': parts.length === 1 }">
            <p class="map__head" aria-hidden="true">{{ one.name }}</p>
            <CenterLight :key="one.key" :center="centerOfMenu(one.key)" class="map__glow" />
            <div class="map__parts">
              <section v-for="part in parts" :key="part.key" class="map__part">
                <h3 v-if="part.name && parts.length > 1" class="map__name">{{ part.name }}</h3>
                <router-link
                  v-for="page in part.pages" :key="page.to" :to="page.to" class="map__page" :class="{ 'map__page--now': page.current }"
                  :aria-current="page.current ? 'page' : undefined" @click="$emit('close')"
                >{{ page.label }}<span v-if="page.rests" class="map__rests">{{ t('legal.atRest.off') }}</span></router-link>
              </section>
            </div>
          </div>
        </template>
      </div>
    </div>
  </UiModal>
</template>

<style scoped>
:global(.panel:has(> * .map)), :global(.panel:has(> .map)) { inline-size: min(1240px, 100%); max-inline-size: none; }
.map { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.map__find :deep(.search__field) { min-block-size: 68px; padding-inline-start: var(--space-8); font-size: var(--type-4); font-weight: var(--weight-name); }
.map__find :deep(.search__mark) { inset-block-start: 34px; inset-inline-start: var(--space-5); inline-size: 24px; block-size: 24px; color: var(--text); }
/* What was found takes the place of the map. */
.map:has(.search__panel) .map__all { display: none; }
.map__all { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-flow: dense; gap: var(--frame-gap); }
.map__area { position: relative; isolation: isolate; display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-3); min-block-size: 104px; padding: var(--space-4); overflow: clip; border: 0; border-radius: var(--corner-inner); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; cursor: pointer; animation: mark-appear var(--time-slow) var(--spring) both; animation-delay: calc(var(--i) * 28ms); transition: scale var(--time-quick) var(--spring), opacity var(--time-quick) var(--spring); }
.map__area:not(.map__area--on) { box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--text) 14%, transparent); }
.map__area:hover { scale: 1.02; }
.map__area:active { scale: 0.98; }
.map__area:focus-visible { outline: 3px solid var(--signal-ink); outline-offset: 2px; }
.map__light { z-index: -1; opacity: 0.5; }
.map__glow { z-index: -1; inset-block-start: auto; block-size: 55%; opacity: 0.55; }
/* The chosen one says so by its ring and its weight, and the others do not lose their colour. */
.map__area--on { box-shadow: 0 0 0 3px var(--float), 0 0 0 6px var(--bone-of-map); font-weight: var(--weight-lead); }
.map__all { --bone-of-map: var(--bone); }
.map__pages { position: relative; isolation: isolate; overflow: clip; grid-column: 1 / -1; min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--tile-a), var(--tile-b)); color: var(--text); }
.map__head { margin: 0 0 var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.map__parts { columns: 2 200px; column-gap: var(--space-5); }
.map__part { break-inside: avoid; margin-block-end: var(--space-4); }
.map__name { margin: 0 0 var(--space-1); font-size: var(--type-0); font-weight: 400; color: var(--text-3); }
.map__page { display: flex; align-items: center; min-block-size: var(--frame-touch); margin-inline: calc(-1 * var(--space-3)); padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); color: var(--text); font-size: var(--type-1); line-height: var(--leading-head); text-decoration: none; break-inside: avoid; }
.map__page:hover { background: var(--up); }
.map__page--now, .map__page--now:hover { background: var(--signal); color: var(--on-signal); font-weight: var(--weight-name); }
.map__rests { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.map__pages--one .map__parts { columns: 3 170px; }
.map__pages--one .map__part { break-inside: auto; margin: 0; }
@media (min-width: 900px) {
    .map__all { grid-template-columns: 176px 176px minmax(0, 1fr); grid-template-rows: repeat(var(--rows), minmax(112px, auto)); }
    .map__pages { grid-column: 3; grid-row: 1 / span var(--rows); max-block-size: 680px; overflow-y: auto; }
    /* One that is left over takes its row to itself. */
    .map__area--last { grid-column: 1 / 3; }
    .map__page { min-block-size: 40px; }
}
</style>
