<script setup>
/*
 * The map: every center and every page this reader may open, one press away, and a search over all of them and over the
 * records behind them. The places stand in one column and the pages of the chosen one beside it; in a small window beneath it.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import SearchBox from '../SearchBox.vue';
import UiIcon from '../UiIcon.vue';
import UiModal from '../UiModal.vue';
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
      <div class="map__all">
        <template v-for="one in areas" :key="one.key">
          <button type="button" class="map__area" :class="{ 'map__area--on': one.key === chosen }" :aria-expanded="one.key === chosen" @click="chosen = one.key">
            <UiIcon :name="one.icon" :size="18" /><span>{{ one.name }}</span>
          </button>
          <div v-if="one.key === chosen" class="map__pages" :class="{ 'map__pages--one': parts.length === 1 }">
            <section v-for="part in parts" :key="part.key" class="map__part">
              <h3 v-if="part.name && parts.length > 1" class="map__name">{{ part.name }}</h3>
              <router-link
                v-for="page in part.pages" :key="page.to" :to="page.to" class="map__page" :class="{ 'map__page--now': page.current }"
                :aria-current="page.current ? 'page' : undefined" @click="$emit('close')"
              >{{ page.label }}<span v-if="page.rests" class="map__rests">{{ t('legal.atRest.off') }}</span></router-link>
            </section>
          </div>
        </template>
      </div>
    </div>
  </UiModal>
</template>

<style scoped>
.map { display: grid; gap: var(--space-5); }
.map__all { display: grid; gap: var(--space-1); }
.map__area {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    min-height: 48px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-2);
    line-height: var(--leading-head);
    text-align: start;
    cursor: pointer;
}
.map__area:hover { color: var(--text); }
.map__area--on, .map__area--on:hover { background: var(--bone); color: var(--on-bone); }
.map__pages { columns: 2 220px; column-gap: var(--space-6); padding: var(--space-3) var(--space-4) var(--space-4); }
.map__part { break-inside: avoid; margin-block-end: var(--space-5); }
.map__name { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.map__page {
    display: flex;
    align-items: center;
    min-height: 44px;
    color: var(--text);
    font-size: var(--type-2);
    line-height: var(--leading-head);
    text-decoration: none;
    break-inside: avoid;
}
.map__page:hover { text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 5px; }
.map__page--now { font-weight: 500; }
.map__page--now::after { content: ''; width: 7px; height: 7px; margin-inline-start: var(--space-2); border-radius: var(--corner-pill); background: var(--bone); }
.map__rests { margin-inline-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.map__pages--one { columns: 3 160px; }
.map__pages--one .map__part { break-inside: auto; margin: 0; }
@media (min-width: 760px) {
    .map__all { grid-template-columns: 264px minmax(0, 1fr); align-content: start; column-gap: var(--space-6); min-height: 520px; }
    .map__area { grid-column: 1; }
    .map__pages { grid-column: 2; grid-row: 1 / span 40; padding: var(--space-1) 0 0; }
    .map__page { min-height: 40px; }
}
</style>
