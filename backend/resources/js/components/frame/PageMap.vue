<script setup>
/*
 * The map: every center and every page this reader may open, one press away, and a search over all of them and over the
 * records behind them. The field stands over everything and is the first thing the
 * keyboard has; each center is a block of its own colour with its light in it, and the pages of the chosen one stand beside them on a
 * black piece, in a small window under all of them, so that every center is in sight first at any width. Where more pages lie below
 * the edge a sign at the foot says so and leads there. Once something is typed the centers give way to what was found.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import CenterLight from './CenterLight.vue';
import SearchBox from '../SearchBox.vue';
import UiIcon from '../UiIcon.vue';
import UiModal from '../UiModal.vue';
import { centerOfMenu, hueOnTheMap } from '../../lib/centerOf.js';
import { glide } from '../../lib/motion.js';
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

const { t, tn } = useI18n();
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
/** Whether the last page of the chosen center lies below the edge, of the piece or of the window it scrolls in. */
const pagesBox = ref(null);
const end = ref(null);
const hasMore = ref(false);
let seen = null;
watch(end, (mark) => {
    seen?.disconnect();
    if (!mark || typeof IntersectionObserver === 'undefined') { hasMore.value = false; return; }
    seen = new IntersectionObserver(([{ isIntersecting }]) => { hasMore.value = !isIntersecting; });
    seen.observe(mark);
}, { flush: 'post' });
watch(chosen, () => { if (pagesBox.value) pagesBox.value.scrollTop = 0; });
onBeforeUnmount(() => seen?.disconnect());
function goOn() {
    const own = pagesBox.value, box = own.scrollHeight > own.clientHeight + 1 ? own : own.closest('.panel');
    box?.scrollBy({ top: box.clientHeight * 0.7, behavior: glide() });
}
watch(() => route.path, () => { if (props.open) emit('close'); });
</script>

<template>
  <UiModal lightly :open="open" :title="t('nav.map')" size="lg" @close="$emit('close')">
    <div class="map">
      <SearchBox v-if="!auth.isFromOutside" ref="finder" inline class="map__find" name="map-search" :placeholder="t('nav.mapFind')" :pages="everywhere" />
      <div class="map__all" :style="{ '--rows': Math.ceil(areas.length / 2) }">
        <template v-for="(one, at) in areas" :key="one.key">
          <button type="button" class="map__area block" :class="[`block--${hueOnTheMap(one.key)}`, { 'map__area--on': one.key === chosen, 'map__area--last': at === areas.length - 1 && at % 2 === 0 }]" :style="{ '--i': at }" :aria-expanded="one.key === chosen" aria-controls="map-pages" @click="chosen = one.key">
            <CenterLight :center="centerOfMenu(one.key)" class="map__light" />
            <UiIcon :name="one.icon" :size="20" /><span class="map__called">{{ one.name }}</span>
            <!-- How much waits in it, where anything does: in a small window the rail that says so is not there. -->
            <span v-if="one.waiting > 0" class="map__waits">{{ tn('nav.waiting', one.waiting) }}</span>
          </button>
        </template>
          <div v-if="area" id="map-pages" ref="pagesBox" class="map__pages ink" :class="{ 'map__pages--one': parts.length === 1 }">
            <p class="map__head" aria-hidden="true">{{ area.name }}</p>
            <CenterLight :key="area.key" :center="centerOfMenu(area.key)" class="map__glow" />
            <div class="map__parts">
              <section v-for="part in parts" :key="part.key" class="map__part">
                <h3 v-if="part.name && parts.length > 1" class="map__name">{{ part.name }}</h3>
                <router-link
                  v-for="page in part.pages" :key="page.to" :to="page.to" class="map__page" :class="{ 'map__page--now': page.current }"
                  :aria-current="page.current ? 'page' : undefined" @click="$emit('close')"
                >{{ page.label }}<span v-if="page.rests" class="map__rests">{{ t('legal.atRest.off') }}</span></router-link>
              </section>
            </div>
            <span ref="end" class="map__end" aria-hidden="true" />
            <button v-if="hasMore" type="button" class="map__more" tabindex="-1" aria-hidden="true" @click="goOn"><span>{{ t('nav.mapMore') }}</span><UiIcon name="down" :size="16" /></button>
          </div>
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
.map__all { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--frame-gap); }
.map__area { position: relative; isolation: isolate; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: space-between; gap: var(--space-3); min-block-size: 104px; padding: var(--space-4); overflow: clip; border: 0; border-radius: var(--corner-inner); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; cursor: pointer; animation: mark-appear var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 28ms); transition: scale var(--time-quick) var(--spring), opacity var(--time-quick) var(--spring); }
.map__area:not(.map__area--on) { box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--text) 14%, transparent); }
.map__area:hover { scale: 1.02; }
.map__area:active { scale: 0.98; }
.map__area:focus-visible { outline: 3px solid var(--signal-ink); outline-offset: 2px; }
.map__called { grid-row: 2; grid-column: 1 / -1; }
.map__waits { grid-row: 1; grid-column: 2; align-self: start; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-head); }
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
/* The foot of the pages while more of them lie below. */
.map__end { display: block; block-size: 1px; }
.map__more { position: sticky; inset-block-end: 0; z-index: 1; display: flex; align-items: center; justify-content: center; gap: var(--space-2); inline-size: calc(100% + 2 * var(--space-5)); min-block-size: 56px; margin: 0 calc(-1 * var(--space-5)) calc(-1 * var(--space-5)); border: 0; background: linear-gradient(transparent, var(--tile-b) 55%); color: var(--text); font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); cursor: pointer; }
.map__page:hover { background: var(--up); }
.map__page--now, .map__page--now:hover { background: var(--signal); color: var(--on-signal); font-weight: var(--weight-name); }
.map__rests { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.map__pages--one .map__parts { columns: 3 170px; }
.map__pages--one .map__part { break-inside: auto; margin: 0; }
/* In a small window every center is in sight before any page is: its mark and its name in one low block. */
@media (max-width: 899px) {
    .map { gap: var(--space-3); }
    .map__find :deep(.search__field) { min-block-size: 56px; font-size: var(--type-2); padding-inline: var(--space-7) var(--space-3); }
    .map__find :deep(.search__mark) { inset-block-start: 28px; inset-inline-start: var(--space-4); inline-size: 20px; block-size: 20px; }
    .map__area { min-block-size: 62px; padding: var(--space-2) var(--space-3); font-size: var(--type-1); }
    .map__area--last { grid-column: 1 / -1; }
}
@media (min-width: 640px) and (max-width: 899px) {
    .map__all { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .map__area { min-block-size: 76px; font-size: var(--type-2); }
    .map__area--last { grid-column: auto; }
}
@media (min-width: 900px) {
    /* As high as the window leaves it, so that no center is cut at its edge. A long name takes the lines it needs from the rows beside it; the pages scroll in theirs. */
    .map__all { grid-template-columns: 176px 176px minmax(0, 1fr); grid-template-rows: repeat(var(--rows), minmax(min-content, 1fr)); block-size: clamp(380px, calc(92dvh - 196px), 660px); }
    .map__area { min-block-size: 0; padding: var(--space-3) var(--space-4); }
    .map__pages { grid-column: 3; grid-row: 1 / span var(--rows); min-block-size: 0; overflow-y: auto; contain: size; }
    /* One that is left over takes its row to itself. */
    .map__area--last { grid-column: 1 / 3; }
    .map__page { min-block-size: 40px; }
    .map__more { inset-block-end: calc(-1 * var(--space-5)); }
}
@media (max-width: 899px), (max-height: 820px) {
    .map__area { grid-template-columns: auto minmax(0, 1fr); align-content: center; align-items: center; gap: 0 var(--space-2); }
    .map__area > :deep(svg:not(.map__light)) { grid-row: 1 / span 2; }
    .map__called { grid-row: 1; grid-column: 2; }
    .map__waits { grid-row: 2; justify-self: start; padding: 0; background: none; color: inherit; }
}
/* In a low window the mark stands beside the name, and the name is whole. What waits stands under it. */
@media (min-width: 900px) and (max-height: 820px) {
    .map__all { block-size: clamp(360px, calc(92dvh - 176px), 660px); }
    .map__area { padding-block: var(--space-1); font-size: var(--type-1); }
}
</style>
