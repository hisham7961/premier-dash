<script setup>
/*
 * A form, and beside it what it does: the total that follows the lines, the paper that is being written, who will be asked.
 *
 *     <FormAndEffect :label="…" :effect-label="…" @send="save">
 *         <SheetPart beside :title="…"><UiField …>…</UiField></SheetPart>       the parts of the form
 *         <template #summary>…</template>       the effect in one line, for a phone
 *         <template #effect>…</template>
 *         <template #acts><UiButton type="submit">{{ t('app.save') }}</UiButton></template>
 *     </FormAndEffect>
 *
 * The effect stays in sight while the form is filled in, and the acts stand under it, since it is what they are about. On a
 * phone it is a bar at the bottom with its line and the act; the line opens the rest over the form.
 */
import { ref, useId } from 'vue';
import UiIcon from '../UiIcon.vue';

defineProps({
    label: { type: String, required: true },
    effectLabel: { type: String, required: true },
});
const emit = defineEmits(['send']);

const isOpen = ref(false);
const effect = useId();
</script>

<template>
  <form class="work" :aria-label="label" @submit.prevent="emit('send')" @keydown.esc="isOpen = false">
    <div class="work__form"><slot /></div>
    <aside class="work__effect ink" :class="{ 'work__effect--open': isOpen }" :aria-label="effectLabel">
      <button type="button" class="work__line" :aria-expanded="isOpen" :aria-controls="effect" @click="isOpen = !isOpen">
        <span class="work__said"><span class="work__name">{{ effectLabel }}</span><span class="work__summary"><slot name="summary" /></span></span>
        <UiIcon name="up" :size="18" />
      </button>
      <h2 class="work__title">{{ effectLabel }}</h2>
      <div :id="effect" class="work__what"><slot name="effect" /></div>
      <div class="work__acts"><slot name="acts" /></div>
    </aside>
    <p class="sr-only" role="status"><slot name="summary" /></p>
  </form>
</template>

<style scoped>
.work { --control-ground: var(--up); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.work__form { --table-inset: var(--space-5); min-width: 0; overflow: clip; background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
.work__effect { min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); color: var(--text); }
.work__title { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.work__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
.work__line { display: none; }
@media (min-width: 900px) {
    .work { grid-template-columns: minmax(0, 1fr) minmax(300px, 380px); align-items: start; }
    .work__effect { position: sticky; inset-block-start: var(--space-3); max-block-size: calc(100dvh - var(--space-5)); overflow: auto; }
}
@media (max-width: 899px) {
    .work__effect { position: sticky; inset-block-end: var(--space-2); z-index: 5; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); padding: var(--space-3) var(--space-4); background: var(--up); box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a), var(--sheet-shade); }
    .work__title { display: none; }
    .work__line { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); min-height: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
    .work__said { display: grid; min-width: 0; }
    .work__name { color: var(--text-3); font-size: var(--type-0); }
    .work__what { display: none; grid-column: 1 / -1; grid-row: 1; max-block-size: 60dvh; overflow: auto; }
    .work__effect--open .work__what { display: block; }
    /* Opened, the effect says in full what its line says of it. */
    .work__effect--open .work__summary { display: none; }
    .work__effect--open .work__line :deep(.icon) { transform: scaleY(-1); }
    .work__acts { margin: 0; }
}
@media (max-width: 640px) { .work__form { --table-inset: var(--space-4); } }
</style>
