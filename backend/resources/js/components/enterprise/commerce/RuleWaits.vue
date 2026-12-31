<script setup>
/*
 * Beside what holds, what is asked of somebody: the rule that waits longest for a second person as its sentence, with the way to where it is
 * answered. Where none waits, the rule that ends next, because after that day the audit asks about the price again.
 */
import { computed } from 'vue';
import ApprovalsLink from '../ApprovalsLink.vue';
import Tile from '../../layout/Tile.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { onSignal } from '../../../lib/signal.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ waiting: { type: Array, required: true }, /** The rule in force that ends first. */ ending: { type: Object, default: null }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.commerce.${key}`, values);
const way = useApprovalsWay();
const first = computed(() => props.waiting.at(-1) ?? null);
const one = computed(() => first.value ?? props.ending);
const look = computed(() => (first.value ? onSignal(way.value !== null) : { hue: 'graphite' }));
const where = computed(() => one.value && inOneLine([one.value.article?.name ?? word('everyArticle'), one.value.store?.name ?? word('everyStore')], locale.value));
</script>

<template>
  <Tile v-bind="look" class="waits" :title="word(first ? 'waiting' : one ? 'endsNext' : 'waiting')" :wide="12" :grips="grips">
    <template v-if="one">
      <p v-if="!first" class="waits__day">{{ formatDate(one.until, locale) }}</p>
      <p class="waits__rule"><template v-if="one.amount">{{ word('notBelow') }} <ViewFigure :metric="one.amount" /></template><template v-else>{{ word('upTo', { percent: one.percent }) }}</template></p>
      <p><bdi>{{ where }}</bdi></p>
      <p v-if="first"><bdi>{{ word('proposedBy', { name: asWritten(one.proposed_by), day: formatDate(one.proposed_at, locale) }) }}</bdi></p>
      <div v-if="first" class="waits__foot"><ApprovalsLink v-if="waiting.some((its) => its.approval_id)" act /><span v-if="waiting.length > 1">{{ tn('enterprise.commerce.moreWait', waiting.length - 1) }}</span></div>
    </template>
    <p v-else class="waits__rule">{{ word('noneWaits') }}</p>
  </Tile>
</template>

<style scoped>
.waits p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__rule { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.waits .waits__day { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.waits .waits__day + .waits__rule { margin-block-start: var(--space-2); font-size: var(--type-2); }
.waits__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: auto; padding-block-start: var(--space-4); font-size: var(--type-1); }
</style>
