<script setup>
/* The versions of a paper, none of them changed after it was written: folded, for the one in view is named where the paper stands. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import { isolateFigures } from '../../figureText.js';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { labelOf, REVIEW_TONES } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ paper: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.versions.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const rows = computed(() => props.paper.versions.map((one) => ({
    key: one.version, name: word('one', { n: number(one.version) }), state: labelOf(one.review, locale.value), tone: REVIEW_TONES[one.review?.value],
    to: one.version === props.paper.shown.version ? null : `/strategy/papers/${props.paper.id}?version=${one.version}`,
    about: [word(one.by ? 'by' : 'on', { name: one.by ? asWritten(one.by) : null, when: formatDateTime(one.written_on, locale.value) }), one.version === props.paper.shown.version ? word('shown') : null],
})));
const says = computed(() => word('one', { n: number(props.paper.version) }));
</script>

<template>
  <FoldedPart :label="word('title')" :says="isolateFigures(says)"><p class="note">{{ word('note') }}</p><RowList :rows="rows" /></FoldedPart>
</template>

<style scoped>
.note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
