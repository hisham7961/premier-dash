<script setup>
/*
 * A new version while it is written: its parts, each with what stands in it and a button that opens it. The
 * outcome beside it already shows what the server makes of it. Nothing of this is kept before somebody keeps it.
 */
import { computed } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { DO_NOTHING } from '../../../composables/usePaperForms.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ name, content, shown, changed }`. */
    draft: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['write', 'remove', 'keep', 'drop']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.write.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const ways = computed(() => props.draft.content.alternatives.map((way) => ({
    key: `way-${way.key}`, way, name: way.title, state: way.is_chosen ? word('chosen') : null, tone: 'positive', about: [way.what, word(way.plan ? 'hasPlan' : 'noPlan')],
})));
const measures = computed(() => (props.draft.content.measures ?? []).map((measure) => ({ key: `measure-${measure.key}`, measure, name: measure.name, about: [word('days', { n: count(measure.checkpoints.length) })] })));
const parts = computed(() => ['about', 'criteria', 'capacity', 'tax', 'roadmap', 'risks', 'stops'].map((key) => {
    const said = props.draft.content[key];

    return { key, name: word(`parts.${key}`), about: [key === 'about' ? props.draft.content.summary : key === 'tax' ? said?.text ?? word('nothingYet') : said?.length > 0 ? word('entries', { n: count(said.length) }) : word('nothingYet')] };
}));
</script>

<template>
  <Tile hue="graphite" :title="word('title')" :wide="12" :grips="grips">
    <div class="writing">
      <p class="writing__none">{{ word('note') }}</p>
      <RefusalNote :reasons="refusals" />
      <RowList bare :rows="parts"><template #acts="{ row }"><UiButton size="sm" :aria-label="word('changeOf', { what: row.name })" @click="emit('write', row.key)">{{ word('change') }}</UiButton></template></RowList>
      <div class="writing__head"><h3>{{ word('ways') }}</h3><UiButton size="sm" @click="emit('write', 'way')">{{ word('addWay') }}</UiButton></div>
      <RowList bare :rows="ways">
        <template #acts="{ row }">
          <UiButton size="sm" :aria-label="word('changeOf', { what: row.name })" @click="emit('write', 'way', row.way)">{{ word('change') }}</UiButton>
          <UiButton size="sm" :aria-label="word('figuresOf', { what: row.name })" @click="emit('write', 'plan', row.way)">{{ word('figures') }}</UiButton>
          <UiButton v-if="row.way.key !== DO_NOTHING" size="sm" variant="ghost" :aria-label="word('leaveOutOf', { what: row.name })" @click="emit('remove', 'alternatives', row.way, row.name)">{{ word('leaveOut') }}</UiButton>
        </template>
      </RowList>
      <div class="writing__head"><h3>{{ word('measures') }}</h3><UiButton size="sm" @click="emit('write', 'measure')">{{ word('addMeasure') }}</UiButton></div>
      <RowList v-if="measures.length > 0" bare :rows="measures">
        <template #acts="{ row }">
          <UiButton size="sm" :aria-label="word('changeOf', { what: row.name })" @click="emit('write', 'measure', row.measure)">{{ word('change') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="word('leaveOutOf', { what: row.name })" @click="emit('remove', 'measures', row.measure, row.name)">{{ word('leaveOut') }}</UiButton>
        </template>
      </RowList>
      <p v-else class="writing__none">{{ word('noMeasures') }}</p>
      <div class="writing__ends">
        <UiButton variant="primary" :loading="busy" :disabled="!draft.changed" @click="emit('keep')">{{ word('keep') }}</UiButton>
        <UiButton variant="ghost" @click="emit('drop')">{{ word('drop') }}</UiButton>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.writing { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.writing__ends { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block: var(--space-3); }
.writing__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.writing h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.writing__none { margin: 0; font-size: var(--type-1); color: var(--text-3); }
</style>
