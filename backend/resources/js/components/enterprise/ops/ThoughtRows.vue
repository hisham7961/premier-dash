<script setup>
/* What somebody thinks is behind something. It is a thought until it was tried, and what speaks against it stands beside what speaks for it. */
import EvidenceSides from './EvidenceSides.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { calledBy } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ thoughts: { type: Array, required: true }, may: { type: Boolean, default: false } });
defineEmits(['evidence', 'tested', 'drop']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ops.${key}`, values);
const day = (at) => formatDate(at, locale.value);
const TONES = { held_up: 'positive', refuted: 'danger', dropped: 'neutral', open: 'warning' };

const SIDES = ['for', 'against'];
const asRow = (one) => ({
    key: one.id, one, name: one.thought, state: word(`thoughts.${one.state}`), tone: TONES[one.state],
    about: [
        word('think.triedBy', { test: one.test }),
        one.result && word('tested.told', { result: one.result, day: day(one.tested_on), name: one.decided_by ?? word('somebody') }),
        word('proposedBy', { by: one.said_by ?? word('somebody'), day: day(one.said_at) }),
    ],
    sides: one.evidence.length === 0 ? [] : SIDES.map((side) => ({ side, said: one.evidence.filter((its) => its.side === side).map(({ said, by, at }) => word(`evidence.told.${side}`, { said, name: by ?? word('somebody'), day: day(at) })) })),
});
/** The act and the thought it is for. */
const called = (act, row) => calledBy(word(`${act}.act`), `${word(`${act}.act`)}: ${row.name}`);
const open = computed(() => props.thoughts.filter(({ state }) => state === 'open').map(asRow));
const over = computed(() => props.thoughts.filter(({ state }) => state !== 'open').map(asRow));
</script>

<template>
  <RowList v-if="open.length > 0" bare :rows="open">
    <template #within="{ row }"><EvidenceSides :sides="row.sides" /></template>
    <template v-if="may" #acts="{ row }">
      <UiButton size="sm" variant="secondary" :aria-label="called('tested', row)" @click="$emit('tested', row.one)">{{ word('tested.act') }}</UiButton>
      <UiButton size="sm" variant="secondary" :aria-label="called('evidence', row)" @click="$emit('evidence', row.one)">{{ word('evidence.act') }}</UiButton>
      <UiButton size="sm" variant="ghost" :aria-label="called('drop', row)" @click="$emit('drop', row.one)">{{ word('drop.act') }}</UiButton>
    </template>
  </RowList>
  <FoldedPart v-if="over.length > 0" :label="tn('enterprise.ops.think.earlier', over.length)"><RowList bare :rows="over"><template #within="{ row }"><EvidenceSides :sides="row.sides" /></template></RowList></FoldedPart>
</template>
