<script setup>
/* A card of the page of the office: what it is about, the way back from it, and its content. Escape leads back as well. */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** It was opened by somebody, takes the focus and can be closed again. */
    closes: { type: Boolean, default: false },
});
const emit = defineEmits(['close']);
const { t } = useI18n();
const heading = ref(null);
const card = ref(null);
/** Where whoever opened it was: they are given back to it. The page itself is nowhere: the row went with its list. */
const cameFrom = props.closes && document.activeElement !== document.body ? document.activeElement : null;

onMounted(() => { if (props.closes) nextTick(() => heading.value?.focus?.({ preventScroll: true })); });
onBeforeUnmount(() => {
    if (!card.value?.contains?.(document.activeElement)) return;
    const { parentElement: side } = card.value;
    // Where the list one came from stood in this very place, it is there again with other rows: its heading is as near as one gets.
    nextTick(() => (cameFrom?.isConnected ? cameFrom : [...side?.querySelectorAll?.('h2') ?? []].at(-1))?.focus?.({ preventScroll: true }));
});
</script>

<template>
  <section ref="card" class="card" :class="{ 'card--closes': closes }" :aria-label="title" @keydown.esc="(event) => { if (closes) { event.stopPropagation(); emit('close'); } }">
    <header class="card__head">
      <h2 ref="heading" tabindex="-1"><bdi>{{ title }}</bdi></h2>
      <slot name="beside" />
      <button v-if="closes" type="button" class="card__close" :aria-label="t('workforce.office.close')" :title="t('workforce.office.close')" @click="emit('close')"><UiIcon name="close" :size="18" /></button>
    </header>
    <div class="card__body"><slot /></div>
  </section>
</template>

<style scoped>
.card { display: flex; flex-direction: column; min-width: 0; min-height: 0; color: var(--hq-ink); background: var(--hq-card); border: 1px solid var(--hq-line); border-radius: var(--corner-inner); }
.card__head { display: flex; align-items: center; gap: var(--space-2); min-height: 48px; padding: var(--space-2) var(--space-4) var(--space-1); }
.card__head h2 { flex: 1; min-width: 0; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; overflow-wrap: anywhere; }
.card__head h2:focus { outline: none; }
.card__close { display: grid; place-items: center; flex: none; width: 40px; height: 40px; margin-inline-end: calc(-1 * var(--space-3)); color: var(--hq-muted); background: none; border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.card__close:hover { color: var(--hq-ink); background: var(--hq-tint); }
.card__close:focus-visible { outline: 2px solid var(--hq-teal-ink); outline-offset: -2px; }
.card__body { min-height: 0; padding: var(--space-1) var(--space-4) var(--space-4); overflow-y: auto; }
/* On a phone what was chosen comes up from below, over the picture and not after it. */
@media (max-width: 899px) {
    .card--closes { position: fixed; inset-inline: 0; inset-block-end: 0; z-index: 44; max-height: 56dvh; padding-block-end: env(safe-area-inset-bottom); border-end-start-radius: 0; border-end-end-radius: 0; box-shadow: var(--e3); }
}
</style>
