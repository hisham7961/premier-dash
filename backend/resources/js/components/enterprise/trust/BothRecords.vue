<script setup>
/*
 * Two records that contradict each other. The two amounts stand first and large over their two lengths from the middle outward, and under each
 * whoever told it and when; every other matter they differ in lies on a broken thread between them. What this reader may not see is named once.
 */
import { computed } from 'vue';
import Facing from '../../marks/Facing.vue';
import FigureText from '../../ui/FigureText.vue';
import Untold from '../../ui/Untold.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isMoneyOf, leadingAmount, placesOf } from '../../../lib/enterprise/trust.js';
import { saidIn } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ conflict: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.trust.${key}`);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = (field) => saidIn(field.title, locale.value) ?? say(field.title);
const SIDES = ['counts', 'other'];
const believed = computed(() => props.conflict.believed);
const heads = computed(() => {
    const { source, other_source: otherSource, seen_at: seen, other_seen_at: otherSeen, other_key: otherKey, key } = props.conflict;
    const isOne = otherSource === null || otherSource === source;

    return { isOne, counts: { name: isOne ? null : source, at: seen }, other: { name: isOne ? null : otherSource, at: otherSeen ?? null, key: otherKey && otherKey !== key ? otherKey : null } };
});
const lead = computed(() => leadingAmount(props.conflict));
const rows = computed(() => props.conflict.fields.filter((field) => field.is_shown && field !== lead.value));
const hidden = computed(() => props.conflict.fields.filter((field) => !field.is_shown).map(nameOf));
const places = (field) => placesOf(props.conflict.currency, field.counts, field.other);
</script>

<template>
  <div class="records" role="table" :aria-label="word('bothSay')">
    <p v-if="heads.isOne" class="records__one"><bdi>{{ conflict.source }}</bdi></p>
    <div role="row" class="records__row records__row--head">
      <span role="columnheader" class="records__mid"><span class="sr-only">{{ word('field') }}</span></span>
      <div v-for="side in SIDES" :key="side" role="columnheader" class="records__whose" :class="`is-${side}`">
        <strong><bdi>{{ heads[side].name ?? word(side) }}</bdi></strong>
        <span v-if="heads[side].name">{{ word(side) }}</span>
        <span v-if="heads[side].at"><bdi>{{ formatDateTime(heads[side].at, locale) }}</bdi></span>
        <bdi v-if="heads[side].key" class="records__key" dir="ltr">{{ heads[side].key }}</bdi>
      </div>
    </div>
    <template v-if="lead">
      <div role="row" class="records__row records__row--lead">
        <span role="rowheader" class="records__mid">{{ nameOf(lead) }}</span>
        <p v-for="side in SIDES" :key="side" role="cell" :class="[`is-${side}`, { 'is-back': believed === 'neither' || (believed && believed !== side) }]">
          <FigureText v-if="lead[side] !== null" :value="lead[side]" :currency="conflict.currency" :decimals="places(lead)" /><span v-else class="records__none">{{ word('nothing') }}</span>
        </p>
      </div>
      <Facing :one="lead.counts" :other="lead.other" />
    </template>
    <div v-for="field in rows" :key="field.field" role="row" class="records__row">
      <span role="rowheader" class="records__mid records__field"><span>{{ nameOf(field) }}</span><i aria-hidden="true" /></span>
      <p v-for="side in SIDES" :key="side" role="cell" :class="`is-${side}`">
        <span v-if="field[side] === null" class="records__none">{{ word('nothing') }}</span>
        <FigureText v-else-if="isMoneyOf(field)" :value="field[side]" :currency="conflict.currency" :decimals="places(field)" />
        <bdi v-else>{{ say(field[side]) ?? field[side] }}</bdi>
      </p>
    </div>
  </div>
  <Untold v-if="hidden.length > 0" class="hidden" :groups="[{ why: word('notShown'), names: hidden }]" />
</template>

<style scoped>
.records { display: grid; gap: var(--space-2); margin-block-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); }
.records p { margin: 0; overflow-wrap: anywhere; }
.records .records__one { font-size: var(--type-3); font-weight: var(--weight-name); }
.records__row { display: grid; grid-template-columns: minmax(0, 1fr) 148px minmax(0, 1fr); grid-template-areas: 'counts mid other'; align-items: center; gap: 0 var(--space-4); padding-block: var(--space-2); }
.records__row--head { align-items: start; padding-block-end: var(--space-4); }
.records__row--lead { align-items: end; }
.is-counts { grid-area: counts; text-align: end; }
.is-other { grid-area: other; }
.records__mid { grid-area: mid; text-align: center; font-size: var(--type-1); color: var(--text-2); }
.records__whose { display: grid; font-size: var(--type-1); color: var(--text-2); }
.records__whose strong { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.records__key { overflow-wrap: anywhere; }
.is-counts .records__key { justify-self: end; }
.is-other .records__key { justify-self: start; }
/* The two amounts are the answer: they stand first with what lies between them, and whose each is, with its hour and number, under its own. Heard, the two sources come before what they say. */
.records__row--lead { order: -2; padding-block: 0 var(--space-3); }
.records :deep(.facing) { order: -1; margin-block-end: var(--space-2); }
.records .records__one { order: -3; }
.records__row--lead p { white-space: nowrap; font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.records__row--lead .is-back { color: var(--text-3); }
.records__row--lead .records__none { font-size: var(--type-4); }
.records__field { display: grid; gap: var(--space-1); }
.records__field i { block-size: 4px; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--coral-hue) 38%, transparent 38% 62%, var(--coral-hue) 62%); }
.records__none { color: var(--text-2); }
.hidden { margin-block-start: var(--space-4); }
@media (max-width: 760px) {
    .records__row { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-areas: 'mid mid' 'counts other'; gap: var(--space-2) var(--space-4); }
    .records__row--head .records__mid { display: none; }
    .is-counts { text-align: start; }
    .is-counts .records__key { justify-self: start; }
    .is-other { text-align: end; }
    .is-other .records__key { justify-self: end; }
    .records { margin-block-start: 0; }
    .records__row--lead { grid-template-areas: 'counts other' 'mid mid'; gap: var(--space-1) var(--space-4); padding-block-end: 0; }
    .records__row--lead p { font-size: var(--type-4); }
    .records__row--lead .records__mid { text-align: start; }
    .records__field { grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-3); }
}
</style>
