<script setup>
/* What a process should come to: each target with what it was before, who answers for it, and the days it is not asked. */
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ targets: { type: Array, required: true }, may: { type: Boolean, default: false } });
defineEmits(['stop', 'except', 'resume']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ops.${key}`, values);
const day = (at) => formatDate(at, locale.value);
const TONES = { approved: 'positive', proposed: 'warning', refused: 'danger', ended: 'neutral' };
const days = (one) => (one.until_day ? word('fromTo', { from: day(one.from_day), to: day(one.until_day) }) : word('fromOn', { from: day(one.from_day) }));

const asRow = (one) => ({
    key: one.id, one, name: one.says, state: word(`states.${one.state}`), tone: TONES[one.state],
    about: [
        inOneLine([days(one), one.owner && word('aim.answers', { name: one.owner })], locale.value),
        one.was ? word('aim.was', { was: one.was, from: day(one.was_from), to: day(one.was_to) }) : word('aim.wasUnknown'),
        one.state === 'proposed' && word('waitsFor'),
        ...one.exceptions.filter(({ is_over: over }) => !over).map((its) => word('aim.excepted', { days: days(its), why: its.why })),
    ],
    quote: one.why,
    excepted: one.exceptions.find(({ is_over: over }) => !over),
});
/** The act and the target it is for. */
const called = (act, row) => calledBy(word(`${act}.act`), `${word(`${act}.act`)}: ${row.name}`);
const isNow = ({ state }) => ['approved', 'proposed'].includes(state);
const now = computed(() => props.targets.filter(isNow).map(asRow));
const over = computed(() => props.targets.filter((one) => !isNow(one)).map(asRow));
</script>

<template>
  <RowList v-if="now.length > 0" bare :rows="now">
    <template v-if="may" #acts="{ row }">
      <template v-if="row.one.state === 'approved'">
        <UiButton v-if="row.excepted" size="sm" variant="secondary" :aria-label="called('exceptNoMore', row)" @click="$emit('resume', row.excepted, row.one)">{{ word('exceptNoMore.act') }}</UiButton>
        <UiButton v-else size="sm" variant="secondary" :aria-label="called('except', row)" @click="$emit('except', row.one)">{{ word('except.act') }}</UiButton>
        <UiButton size="sm" variant="ghost" :aria-label="called('stopAim', row)" @click="$emit('stop', row.one)">{{ word('stopAim.act') }}</UiButton>
      </template>
    </template>
  </RowList>
  <FoldedPart v-if="over.length > 0" :label="tn('enterprise.ops.aim.earlier', over.length)"><RowList bare :rows="over" /></FoldedPart>
</template>
