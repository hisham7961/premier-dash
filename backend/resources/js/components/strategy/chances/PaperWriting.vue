<script setup>
/*
 * A new version while it is written: its parts, each a row that is pressed to be written, with keeping it under them. The outcome
 * beside it already shows what the server makes of it. Nothing of this is kept before somebody keeps it. The ways and what is
 * measured, each with acts of its own, stand in a piece under both (`part="rest"`).
 */
import { computed, useId } from 'vue';
import FactList from '../../legal/FactList.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { DO_NOTHING } from '../../../composables/usePaperForms.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, written } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ name, content, shown, changed }`. */
    draft: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
    /** Why the paper a new version is written of no longer holds, in the reader's language. */
    outOfDate: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
    /** `parts` beside the outcome, or the ways and the measures under it (`rest`). */
    part: { type: String, default: 'parts' },
});
const emit = defineEmits(['write', 'remove', 'keep', 'drop']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.write.${key}`, values);
const id = useId();
const count = (value) => formatNumber(value, { locale: locale.value });

const ways = computed(() => props.draft.content.alternatives.map((way) => ({
    key: `way-${way.key}`, way, name: way.title, state: way.is_chosen ? word('chosen') : null, tone: 'positive', about: [way.what, word(way.plan ? 'hasPlan' : 'noPlan')],
})));
const measures = computed(() => (props.draft.content.measures ?? []).map((measure) => ({ key: `measure-${measure.key}`, measure, name: measure.name, about: [word('days', { n: count(measure.checkpoints.length) })] })));
/** Who answers for the version that is written and until when it will hold: what was filled in under its first part. */
const facts = computed(() => [
    { key: 'responsible', label: t('strategy.chances.paper.responsible'), value: written(nameOf(props.draft.shown.people, Number(props.draft.shown.content.responsible_id))), sentence: true },
    { key: 'until', label: t('strategy.chances.paper.until'), value: props.draft.shown.content.until ? formatDate(props.draft.shown.content.until, locale.value) : null, sentence: true },
]);
const parts = computed(() => ['about', 'criteria', 'capacity', 'tax', 'roadmap', 'risks', 'stops'].map((key) => {
    const said = props.draft.content[key];

    const holds = key === 'about' ? props.draft.content.summary : key === 'tax' ? said?.text : said?.length > 0 ? word('entries', { n: count(said.length) }) : null;

    return { key, name: word(`parts.${key}`), says: holds ?? word('nothingYet'), isOpen: !holds, isLong: Boolean(holds) && ['about', 'tax'].includes(key) };
}));
</script>

<template>
  <Tile v-if="part === 'rest'" :title="word('ways')" :wide="12">
    <template #acts><UiButton size="sm" @click="emit('write', 'way')">{{ word('addWay') }}</UiButton></template>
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
  </Tile>
  <Tile v-else hue="graphite" :title="word('title')" :wide="12" :grips="grips">
    <div class="writing">
      <p class="writing__none">{{ word('note') }}</p>
      <p v-if="outOfDate" role="status">{{ outOfDate }}</p>
      <RefusalNote :reasons="refusals" />
      <ul class="parts">
        <li v-for="one in parts" :key="one.key">
          <button type="button" :class="{ 'is-open': one.isOpen, 'is-long': one.isLong }" :aria-label="word('changeOf', { what: one.name })" :aria-describedby="`${id}-${one.key}`" @click="emit('write', one.key)">
            <strong>{{ one.name }}</strong><small :id="`${id}-${one.key}`"><bdi>{{ isolateFigures(one.says) }}</bdi></small><UiIcon class="mirror" name="chevron" :size="16" />
          </button>
        </li>
      </ul>
      <FactList :facts="facts" />
      <div class="writing__ends">
        <UiButton variant="primary" :loading="busy" :disabled="!draft.changed" @click="emit('keep')">{{ word('keep') }}</UiButton>
        <UiButton variant="ghost" @click="emit('drop')">{{ word('drop') }}</UiButton>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.writing { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.writing__ends { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block: var(--space-3) 0; }
.writing__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-6); }
.writing__head h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.writing__none { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.writing > [role=status] { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.parts { margin: 0; padding: 0; list-style: none; }
.parts button { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; column-gap: var(--space-3); inline-size: 100%; min-block-size: 48px; padding: var(--space-2) 0; border: 0; background: none; font: inherit; text-align: start; color: var(--text); cursor: pointer; }
.parts strong { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.parts small { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.parts .is-long { grid-template-columns: minmax(0, 1fr) auto; }
.parts .is-long small { grid-area: 2 / 1 / 3 / 3; }
.parts .is-open small { color: var(--text); }
</style>
