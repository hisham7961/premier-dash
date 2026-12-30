<script setup>
/*
 * The paper that wants somebody now: the one that has waited longest for an answer, with what it needs and whether what was asked is met; where
 * none waits, the draft somebody could finish. Where every paper in view is approved it is not there, and the page says so.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { firstPaper, labelOf, sumOf } from '../../../lib/strategy/chances.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    papers: { type: Array, required: true },
    /** The one that comes after the first: said in a few words on a quiet piece under it. */
    next: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const opens = useOpenable();
const word = (key, values) => t(`strategy.chances.papers.${key}`, values);
const best = computed(() => firstPaper(props.papers));
const first = computed(() => (props.next && best.value ? firstPaper(props.papers.filter((one) => one !== best.value)) : best.value));
const waits = computed(() => first.value?.review.value === 'waiting');
const isYours = computed(() => auth.can(waits.value ? 'strategy.approve' : 'strategy.prepare'));
const others = computed(() => (waits.value ? props.papers.filter((one) => one.review?.value === 'waiting').length - 1 : 0));
const act = computed(() => word(!isYours.value ? 'read' : waits.value ? 'readAndAnswer' : 'finish'));
</script>

<template>
  <Tile v-if="first" v-bind="next ? {} : onSignal(isYours)" class="waits" :class="{ 'waits--next': next }" :title="labelOf(first.review, locale)" :period="first.written_on ? word('since', { day: formatDate(first.written_on, locale) }) : null" :wide="12" :grips="grips">
    <p class="waits__name"><bdi>{{ first.name }}</bdi></p>
    <p v-if="first.verdict" class="waits__verdict">{{ labelOf(first.verdict, locale) }}</p>
    <p v-if="first.gaps?.rows.length > 0">{{ isolateFigures(tn('strategy.chances.papers.lacks', first.gaps.rows.length)) }}</p>
    <p v-for="line in next ? [] : sentencesOf(first.verdict?.because ?? [], locale)" :key="line">{{ isolateFigures(line) }}</p>
    <p class="waits__sum"><small>{{ word('columns.needed') }}</small>{{ isolateFigures(sumOf(first.needed, locale) ?? word('notWorkedOut')) }}</p>
    <p v-if="others > 0 && !next">{{ isolateFigures(tn('strategy.chances.papers.alsoWait', others, { n: formatNumber(others, { locale }) })) }}</p>
    <p v-if="opens(`/strategy/papers/${first.id}`)" class="waits__act"><UiButton :variant="next ? 'secondary' : 'primary'" :to="`/strategy/papers/${first.id}`" :aria-label="`${act}: ${first.name}`">{{ act }}</UiButton></p>
  </Tile>
</template>

<style scoped>
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.waits .waits__name { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.waits .waits__verdict { margin-block-start: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.waits .waits__sum { margin-block-start: auto; padding-block-start: var(--space-5); font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.waits__sum small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
.waits--next .waits__name { font-size: var(--type-4); }
.waits--next .waits__sum { margin-block-start: 0; padding-block-start: var(--space-2); font-size: var(--type-4); }
.waits .waits__act { display: flex; margin-block-start: var(--space-5); }
.waits--next .waits__act { margin-block-start: var(--space-3); }
</style>
