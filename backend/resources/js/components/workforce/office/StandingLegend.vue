<script setup>
/* The legend of the signs: every sign once with all it can mean, and what else is seen in the picture. */
import { computed, ref } from 'vue';
import MarkSign from '../../office/MarkSign.vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { STANDINGS } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The model is shown and not the plan, which draws neither folders nor lamps one could ask about. */
    model: { type: Boolean, default: false },
});
const { t } = useI18n();
const word = (key) => t(`workforce.office.${key}`);
const explains = ref(false);
/** Two standings can share a sign, over a head as well: it stands here once, before both words. */
const signs = [...Map.groupBy(STANDINGS, ({ sign }) => sign)].map(([sign, all]) => ({ sign, all }));
const seen = computed(() => (props.model ? ['lamp', 'folders', 'cards', 'carries', 'lantern', 'breath'] : ['lamp', 'lantern']));
</script>

<template>
  <div>
    <button type="button" class="ask-legend" @click="explains = true">{{ word('legend.open') }}</button>
    <UiModal v-if="explains" open lightly :title="word('legend.title')" @close="explains = false">
      <ul class="legend">
        <li v-for="{ sign, all } in signs" :key="sign"><MarkSign :sign="sign" :size="20" /><div><p v-for="one in all" :key="one.key"><strong>{{ word(`standings.${one.key}`) }}</strong> {{ word(`legend.${one.key}`) }}</p></div></li>
      </ul>
      <h3 class="legend__more">{{ word('legend.more') }}</h3>
      <ul class="legend legend--plain"><li v-for="one in seen" :key="one">{{ word(`legend.seen.${one}`) }}</li></ul>
      <template #footer="{ goAway }"><UiButton @click="goAway">{{ word('legend.close') }}</UiButton></template>
    </UiModal>
  </div>
</template>

<style scoped>
.ask-legend { width: 100%; height: 100%; min-height: 44px; padding: var(--space-1) var(--space-3); font: inherit; font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--hq-ink); background: var(--hq-tint); border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.ask-legend:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.ask-legend:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 1px; }
.legend { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.legend li { display: flex; align-items: flex-start; gap: var(--space-2); }
.legend li > :first-child:not(:last-child) { margin-block-start: var(--space-1); }
.legend p { margin: 0; }
.legend p + p { margin-block-start: var(--space-1); }
.legend strong { font-weight: var(--weight-figure); }
.legend--plain { color: var(--text-muted); }
.legend__more { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-figure); }
</style>
