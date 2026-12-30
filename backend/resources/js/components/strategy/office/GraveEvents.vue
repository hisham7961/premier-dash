<script setup>
/*
 * What was critical in the last two days, as one block of its matter: those nobody has taken on by name, the first of them open with the
 * act, what all of them share said once; those somebody took on under them, with who it was. Taken on, nobody else is asked. How the
 * last look ended stands at its foot: that nothing is listed says something only beside that.
 */
import { computed, ref, useId } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, directionOf } from '../../../lib/bilingual.js';
import { briefAt } from '../../../lib/strategy/office.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    events: { type: Array, required: true },
    /** `{ state, at, said }` */
    looked: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const id = useId();
const word = (key, values) => t(`strategy.office.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);

/** The gravest first, and among those as grave as each other in the order they came. */
const GRAVE = ['critical', 'high'];
const placeOf = ({ severity }) => { const at = GRAVE.indexOf(severity?.value ?? severity); return at < 0 ? GRAVE.length : at; };
const rows = computed(() => [...props.events].sort((one, other) => placeOf(one) - placeOf(other)).map((one) => {
    const { acknowledged_at: at, acknowledged_by: by, is_mine: isMine } = one.marks;

    return {
        key: one.id, one, name: sentenceOf(one.said, locale.value) ?? sentenceOf(one.title, locale.value), to: briefAt(one.id), isTaken: Boolean(at),
        grave: one.severity ? t(`strategy.parts.severity.${one.severity}`) : null, written: word('brief.written', { at: when(one.made_at) }),
        taken: at ? word(isMine ? 'acts.takenByYou' : 'acts.takenBy', { name: asWritten(by ?? ''), at: when(at) }) : null,
    };
}));
const free = computed(() => rows.value.filter(({ isTaken }) => !isTaken));
const taken = computed(() => rows.value.filter(({ isTaken }) => isTaken));
/** So many stand in the first window; the others open under them. */
const FIRST = 6;
const parts = computed(() => [{ key: 'first', rows: free.value.slice(0, FIRST) }, { key: 'rest', rows: free.value.slice(FIRST) }].filter((part) => part.rows.length > 0));
/** The gravity all of them share is said once, over them. */
const usual = computed(() => { const all = new Set(free.value.map(({ grave }) => grave)); return free.value.length > 1 && all.size === 1 ? [...all][0] : null; });

/** Which of them is open: the first, until another is pressed. */
const pressed = ref(undefined);
const open = computed(() => (pressed.value === undefined ? free.value[0]?.key : pressed.value));
const taking = ref(null);
async function take({ id: event }) {
    taking.value = event;
    if (!await run(() => center.post(`/office/briefs/${event}/acknowledge`, {}))) return;
    pressed.value = undefined;
    useUiStore().toast(word('acts.acknowledged'), 'success');
    emit('done');
}
</script>

<template>
  <Tile :title="word('briefing.grave')" :hue="free.length > 0 ? 'coral' : null" :wide="5" :grips="grips">
    <template v-if="free.length > 0" #acts><strong class="grave__many num">{{ formatNumber(free.length, { locale }) }}</strong></template>
    <div class="grave">
      <p v-if="free.length > 0" class="grave__shared">{{ [usual, word('acts.notTaken')].filter(Boolean).join('. ') }}</p>
      <RefusalNote :reasons="refusals" />
      <component :is="part.key === 'rest' ? FoldedPart : 'div'" v-for="part in parts" :key="part.key" v-bind="part.key === 'rest' ? { label: `${word('briefing.moreGrave')} (${formatNumber(part.rows.length, { locale })})` } : {}">
        <ul class="grave__rows">
          <li v-for="row in part.rows" :key="row.key">
            <button type="button" :aria-expanded="open === row.key" :aria-controls="`${id}-${row.key}`" @click="pressed = open === row.key ? null : row.key"><bdi :dir="directionOf(row.name, locale)">{{ isolateFigures(row.name) }}</bdi><UiIcon name="chevron" :size="15" /></button>
            <OpensUnder :id="`${id}-${row.key}`" :open="open === row.key">
              <div class="grave__open">
                <p>{{ isolateFigures([usual ? null : row.grave, row.written].filter(Boolean).join('. ')) }}</p>
                <UiButton size="sm" variant="primary" :loading="busy && taking === row.key" :disabled="busy" :aria-label="`${word('acts.acknowledge')}: ${row.name}`" @click="take(row.one)">{{ word('acts.acknowledge') }}</UiButton>
                <OpenableName class="grave__way" :to="row.to">{{ word('briefing.openEvent') }}</OpenableName>
              </div>
            </OpensUnder>
          </li>
        </ul>
      </component>
      <ul v-if="taken.length > 0" class="grave__taken">
        <li v-for="row in taken" :key="row.key"><OpenableName :to="row.to"><bdi :dir="directionOf(row.name, locale)">{{ isolateFigures(row.name) }}</bdi></OpenableName><small>{{ isolateFigures([row.grave, row.taken].filter(Boolean).join('. ')) }}</small></li>
      </ul>
      <div class="grave__looked">
        <p v-if="free.length > 0">{{ word('briefing.graveNote') }}</p>
        <SaidLines :said="looked.said" />
        <p v-if="looked.at">{{ word('briefing.lookedAt', { at: when(looked.at) }) }}</p>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.grave { flex: 1 1 auto; display: flex; flex-direction: column; gap: var(--space-2); }
.grave p { margin: 0; }
.grave__many { font-size: var(--type-4); font-weight: var(--weight-figure); }
.grave__shared, .grave__looked, .grave__open, .grave__taken { font-size: var(--type-1); line-height: var(--leading-body); }
.grave__rows, .grave__taken { display: grid; margin: 0; padding: 0; list-style: none; }
.grave__rows li { border-block-start: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.grave__rows li > button { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); inline-size: 100%; min-block-size: 40px; padding: var(--space-1) 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); text-align: start; cursor: pointer; }
.grave__rows li > button > :last-child { flex: none; rotate: 90deg; }
.grave__rows li > button[aria-expanded='true'] > :last-child { rotate: -90deg; }
.grave__open { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); padding-block-end: var(--space-3); }
.grave__open p { flex-basis: 100%; }
.grave__way { font-weight: var(--weight-word); color: inherit; }
.grave__taken { gap: var(--space-2); }
.grave__taken small { display: block; font-size: var(--type-0); }
.grave__looked { margin-block-start: auto; font-size: var(--type-0); }
.grave__looked :deep(.said) { font-size: inherit; color: inherit; }
</style>
