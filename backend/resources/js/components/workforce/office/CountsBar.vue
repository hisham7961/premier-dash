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
          <MarkSign :sign="one.sign" :size="16" /><span>{{ word(`standings.${one.key}`) }}</span><strong class="num">{{ one.count }}</strong>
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
.counts { display: flex; align-items: stretch; gap: var(--space-1); padding: var(--space-2); color: var(--hq-ink); background: var(--hq-glass); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); backdrop-filter: blur(14px) saturate(1.25); }
.counts__all { display: grid; grid-auto-flow: column; grid-auto-columns: auto; flex: 1; justify-content: space-between; min-width: 0; margin: 0; padding: 0; list-style: none; }
.counts__one { display: grid; grid-template-columns: auto auto; align-content: center; justify-content: center; align-items: center; gap: 0 var(--space-2); width: 100%; height: 100%; min-height: 60px; padding: var(--space-1) var(--space-2); font: inherit; color: var(--hq-ink); background: none; border: 0; border-radius: var(--corner-inner); cursor: pointer; transition: background-color var(--time-quick, var(--time-quick)); }
.counts__one > span { grid-row: 2; font-size: var(--type-0); line-height: var(--leading-body); font-weight: 500; text-align: start; }
.counts__one > .sign { grid-row: 2; }
.counts__one > strong { grid-area: 1 / 1 / 2 / 3; justify-self: start; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.counts__one:hover:not(:disabled) { background: var(--hq-tint); }
.counts__one:disabled { cursor: default; }
.counts__one:disabled, .counts__one:disabled strong { color: var(--hq-muted); font-weight: 500; }
.counts__one--open, .counts__one--open:hover:not(:disabled) { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.counts__one:focus-visible, .counts__why:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 1px; }
.counts__why { flex: none; max-width: 74px; min-height: 44px; padding: var(--space-1) var(--space-3); font: inherit; font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--hq-ink); background: var(--hq-tint); border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.counts__why:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.legend { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.legend li { display: flex; align-items: flex-start; gap: var(--space-2); }
.legend li > :first-child:not(:last-child) { margin-block-start: var(--space-1); }
.legend strong { font-weight: var(--weight-figure); }
.legend--plain { gap: var(--space-2); color: var(--text-muted); }
.legend__more { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-figure); }
@media (min-width: 1000px) and (max-width: 1339px) {
    .counts__all { grid-auto-columns: minmax(0, 1fr); }
    .counts__one { grid-template-columns: auto minmax(0, 1fr); align-content: start; justify-content: start; padding-inline: var(--space-2); }
    .counts__one > strong { grid-area: 1 / 1; }
    .counts__one > .sign { grid-area: 1 / 2; justify-self: start; }
    .counts__one > span { grid-column: 1 / 3; line-height: var(--leading-body); }
}
@media (max-width: 999px) {
    .counts { flex-direction: column; background: var(--hq-card); box-shadow: none; backdrop-filter: none; }
    .counts__all { grid-auto-flow: row; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-1); }
    .counts__why { max-width: none; }
}
@media (max-width: 599px) {
    .counts__one { grid-template-columns: auto minmax(0, 1fr); align-content: start; justify-content: start; gap: 0 var(--space-1); }
    .counts__one > strong { grid-area: 1 / 1; }
    .counts__one > .sign { grid-area: 1 / 2; justify-self: start; }
    .counts__one > span { grid-column: 1 / 3; line-height: var(--leading-head); }
}
</style>
