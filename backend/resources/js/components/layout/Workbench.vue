<script setup>
/*
 * A place to build something: what it is made of at one side, the piece in the middle, and what is in hand at the other.
 *
 *     <Workbench :label="…" :tools-label="…" :hand-label="…" v-model:hand="isOpen">
 *         <template #bar> its name, undo, save </template>
 *         <template #tools> … </template>
 *         the piece itself
 *         <template #hand> the settings of the chosen part </template>
 *     </Workbench>
 *
 * It takes the height of the window, and each of the three scrolls by itself. In a small window the piece has all of it; the
 * two sides open over it from the bottom, one at a time, by the two buttons in the bar.
 */
import { computed, nextTick, ref, useSlots } from 'vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    toolsLabel: { type: String, required: true },
    handLabel: { type: String, required: true },
    /** Whether something is in hand: its side is there only then. */
    hand: { type: Boolean, default: false },
});
const emit = defineEmits(['update:hand']);

const { t } = useI18n();
const slots = useSlots();
const narrow = useNarrow();
const isChoosing = ref(false);
const root = ref(null);
const hasTools = computed(() => Boolean(slots.tools) && (!narrow.value || isChoosing.value));

async function openTools() {
    isChoosing.value = !isChoosing.value;
    if (isChoosing.value) emit('update:hand', false);
    await nextTick();
    root.value?.querySelector('.bench__tools')?.focus();
}

function letGo() {
    if (narrow.value && isChoosing.value) isChoosing.value = false;
    else if (props.hand) emit('update:hand', false);
    else return;
    root.value?.querySelector('.bench__piece')?.focus();
}
</script>

<template>
  <section ref="root" class="bench" :class="{ 'bench--tools': hasTools && !narrow, 'bench--hand': hand && !narrow }" :aria-label="label" @keydown.esc="letGo">
    <header v-if="$slots.bar || (narrow && $slots.tools)" class="bench__bar">
      <slot name="bar" />
      <UiButton v-if="narrow && $slots.tools" variant="secondary" :aria-expanded="isChoosing" @click="openTools">{{ toolsLabel }}</UiButton>
    </header>
    <aside v-if="hasTools" class="bench__side bench__tools" tabindex="-1" :aria-label="toolsLabel">
      <header v-if="narrow" class="bench__head"><h2>{{ toolsLabel }}</h2><button type="button" :aria-label="t('app.close')" @click="letGo"><UiIcon name="close" /></button></header>
      <slot name="tools" />
    </aside>
    <div class="bench__piece" tabindex="-1"><slot /></div>
    <aside v-if="hand && $slots.hand" class="bench__side bench__hand" :aria-label="handLabel">
      <header class="bench__head"><h2>{{ handLabel }}</h2><button type="button" :aria-label="t('app.close')" @click="letGo"><UiIcon name="close" /></button></header>
      <slot name="hand" />
    </aside>
  </section>
</template>

<style scoped>
.bench {
    --control-ground: var(--up);
    --table-inset: var(--space-4);
    position: relative;
    display: grid;
    grid-template: 'bar' auto 'piece' minmax(0, 1fr) / minmax(0, 1fr);
    block-size: calc(100dvh - 160px);
    min-block-size: 480px;
    overflow: hidden;
    background: linear-gradient(165deg, var(--fill-a), var(--fill-b));
    border-radius: var(--corner-tile);
    box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade);
}
.bench__bar { grid-area: bar; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); padding: var(--space-3) var(--space-4); border-block-end: 1px solid var(--line); }
.bench__piece { grid-area: piece; min-width: 0; overflow: auto; outline: 0; }
.bench__side { min-width: 0; padding: var(--space-4); overflow: auto; overscroll-behavior: contain; outline: 0; }
.bench__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin-block-end: var(--space-3); }
.bench__head h2 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.bench__head button { display: grid; flex: none; place-items: center; inline-size: 40px; block-size: 40px; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.bench__head button:hover { background: var(--control); color: var(--text); }
@media (min-width: 900px) {
    .bench__tools { grid-area: tools; border-inline-end: 1px solid var(--line); }
    .bench__hand { grid-area: hand; border-inline-start: 1px solid var(--line); }
    .bench--tools { grid-template: 'bar bar' auto 'tools piece' minmax(0, 1fr) / 256px minmax(0, 1fr); }
    .bench--hand { grid-template: 'bar bar' auto 'piece hand' minmax(0, 1fr) / minmax(0, 1fr) 320px; }
    .bench--tools.bench--hand { grid-template: 'bar bar bar' auto 'tools piece hand' minmax(0, 1fr) / 256px minmax(0, 1fr) 320px; }
}
@media (max-width: 899px) {
    .bench__side { position: absolute; inset-inline: var(--space-2); inset-block-end: var(--space-2); z-index: 5; max-block-size: 65%; background: var(--float); border-radius: var(--corner-tile); box-shadow: var(--e3); }
}
</style>
