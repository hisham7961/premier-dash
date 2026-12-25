<script setup>
/*
 * How everybody in view stands, by the signs of the picture: each count opens the list of who it is. Beneath
 * it is the legend: a word stands beside every sign, and the page says what else is seen and out of what.
 */
import { computed, ref } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { STANDINGS, standingsOf } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    figures: { type: Array, required: true },
    /** The key of the count whose list is open. */
    open: { type: String, default: null },
    /** The model is shown and not the plan, which draws neither folders nor lamps one could ask about. */
    model: { type: Boolean, default: false },
});
defineEmits(['open']);

const { t } = useI18n();
const word = (key, values) => t(`workforce.office.${key}`, values);
const counts = computed(() => standingsOf(props.figures));
const explains = ref(false);
const seen = computed(() => (props.model ? ['lamp', 'folders', 'cards', 'carries', 'lantern', 'breath'] : ['lamp', 'lantern']));
</script>

<template>
  <section class="counts" :aria-label="word('counts.label')">
    <ul class="counts__all">
      <li v-for="one in counts" :key="one.key">
        <button type="button" class="counts__one" :class="{ 'counts__one--open': open === one.key }" :aria-expanded="open === one.key" :disabled="one.count === 0" @click="$emit('open', open === one.key ? null : one.key)">
          <MarkSign :sign="one.sign" :size="20" /><span>{{ word(`standings.${one.key}`) }}</span><strong class="num">{{ one.count }}</strong>
        </button>
      </li>
    </ul>
    <button type="button" class="counts__why" @click="explains = true">{{ word('legend.open') }}</button>

    <UiModal v-if="explains" open lightly :title="word('legend.title')" @close="explains = false">
      <ul class="legend">
        <li v-for="one in STANDINGS" :key="one.key"><MarkSign :sign="one.sign" :size="20" /><span><strong>{{ word(`standings.${one.key}`) }}</strong> {{ word(`legend.${one.key}`) }}</span></li>
      </ul>
      <h3 class="legend__more">{{ word('legend.more') }}</h3>
      <ul class="legend legend--plain"><li v-for="one in seen" :key="one">{{ word(`legend.seen.${one}`) }}</li></ul>
      <template #footer="{ goAway }"><UiButton @click="goAway">{{ word('legend.close') }}</UiButton></template>
    </UiModal>
  </section>
</template>

<style scoped>
.counts { display: flex; align-items: center; gap: 8px; padding: 6px 8px; background: var(--hq-card); border: 1px solid var(--hq-line); border-radius: 14px; }
.counts__all { display: flex; flex: 1; flex-wrap: wrap; gap: 2px 4px; min-width: 0; margin: 0; padding: 0; list-style: none; }
.counts__one { display: inline-flex; align-items: center; gap: 7px; min-height: 44px; padding: 4px 9px; font: inherit; font-size: 13.5px; color: var(--hq-ink); background: none; border: 0; border-radius: 10px; cursor: pointer; }
.counts__one strong { font-size: 18px; line-height: 1; font-weight: 650; }
.counts__one:hover:not(:disabled) { background: var(--hq-tint); }
.counts__one:disabled { color: var(--hq-muted); cursor: default; }
.counts__one--open, .counts__one--open:hover { background: var(--hq-tint); box-shadow: inset 0 0 0 1.5px var(--hq-teal-ink); }
.counts__one:focus-visible, .counts__why:focus-visible { outline: 2px solid var(--hq-teal-ink); outline-offset: 1px; }
.counts__why { flex: none; min-height: 40px; padding: 4px 12px; font: inherit; font-size: 13px; font-weight: 600; color: var(--hq-teal-ink); background: none; border: 0; border-radius: 10px; cursor: pointer; }
.counts__why:hover { background: var(--hq-tint); }
.legend { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; font-size: 14px; line-height: 1.6; }
.legend li { display: flex; align-items: flex-start; gap: 10px; }
.legend li > :first-child:not(:last-child) { margin-block-start: 1px; }
.legend strong { font-weight: 650; }
.legend--plain { gap: 6px; color: var(--text-muted); }
.legend__more { margin: 18px 0 8px; font-size: 14px; font-weight: 650; }
@media (max-width: 899px) {
    .counts { flex-direction: column; align-items: stretch; padding: 6px; }
    .counts__all { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .counts__one { width: 100%; padding-inline: 8px; font-size: 13.5px; text-align: start; }
    .counts__one strong { margin-inline-start: auto; font-size: 18px; }
}
</style>
