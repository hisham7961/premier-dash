<script setup>
/*
 * What our stores counted against what the books hold, for each article where the two are not the same: face to face on one scale, what the
 * lesser one lacks hatched. Whoever may writes down what it was; the count and the books stay as they are.
 */
import { computed } from 'vue';
import Facing from '../../marks/Facing.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asSaid } from '../../../lib/enterprise/supplyRules.js';
import { calledBy } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true }, may: { type: Boolean, required: true } });
defineEmits(['look']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.supply.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const count = (value) => asSaid(value, locale.value);
const lines = computed(() => props.rows.map((one) => ({
    key: one.article, one, name: one.name, state: word(one.look ? 'looked' : 'nobodyLooked'), tone: one.look ? 'neutral' : 'warning', quote: one.look?.note,
    about: [one.look ? word('lookedBy', { what: sentenceOf(one.look.found.title, locale.value), name: one.look.by, day: day(one.look.at) }) : null],
})));
</script>

<template>
  <RowList :rows="lines">
    <template #aside="{ row }">
      <div class="apart">
        <Facing :one="row.one.counted" :other="row.one.in_books" hue="amber" :gap="row.one.look ? 'teal' : 'coral'" />
        <p><span>{{ word('counted', { n: count(row.one.counted), day: day(row.one.counted_on) }) }}</span><b>{{ word('apart', { n: count(row.one.more) }) }}</b><span>{{ word('booked', { n: count(row.one.in_books) }) }}</span></p>
      </div>
    </template>
    <template v-if="may" #acts="{ row }"><UiButton v-if="!row.one.look" size="sm" variant="secondary" :aria-label="calledBy(word('look.act'), `${word('look.act')}: ${row.name}`)" @click="$emit('look', row.one)">{{ word('look.act') }}</UiButton></template>
  </RowList>
</template>

<style scoped>
.apart { --facing: 14px; flex: 1 1 22rem; max-inline-size: 34rem; min-inline-size: 0; }
.apart p { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3); margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-2); }
.apart b { font-weight: var(--weight-name); color: var(--text); }
</style>
