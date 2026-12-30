<script setup>
/*
 * Where a paper stands and what comes next: which version, who answers for it and until when it holds. One that waits is answered on the page of
 * its opportunity, a draft is gone on with here; an approved one is in order and asks for nothing.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, nameOf, written } from '../../../lib/strategy/chances.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    paper: { type: Object, required: true },
    isNewest: { type: Boolean, default: true },
    /** This reader may write a new version of it now. */
    mayWrite: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['write', 'newest']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const shown = computed(() => props.paper.shown);
const review = computed(() => shown.value.review ?? (props.isNewest ? props.paper.review : null));
const opens = useOpenable();
const answers = computed(() => props.isNewest && review.value?.value === 'waiting' && auth.can('strategy.approve') && props.paper.opportunity !== null && opens(`/strategy/pipeline/${props.paper.opportunity.id}`));
const look = computed(() => (answers.value || props.mayWrite ? onSignal(true) : review.value?.value === 'approved' && props.isNewest ? { hue: 'teal' } : onSignal(false)));
const facts = computed(() => [
    { key: 'until', label: word('until'), value: shown.value.content.until ? formatDate(shown.value.content.until, locale.value) : null, sentence: true },
    { key: 'responsible', label: word('responsible'), value: written(nameOf(shown.value.people, Number(shown.value.content.responsible_id))), sentence: true },
    { key: 'version', label: word('versions.one', { n: formatNumber(shown.value.version ?? props.paper.version, { locale: locale.value }) }), value: shown.value.written_on ? formatDateTime(shown.value.written_on, locale.value) : null, sentence: true },
]);
</script>

<template>
  <Tile v-bind="look" class="stands" :title="review ? labelOf(review, locale) : word('versions.title')" :wide="12" :grips="grips">
    <p v-if="answers" class="stands__says">{{ word('answerSays') }}</p>
    <p v-else-if="!isNewest" class="stands__says">{{ isolateFigures(word('older', { n: shown.version })) }}</p>
    <p v-if="paper.out_of_date" role="status">{{ sentenceOf(paper.out_of_date, locale) }}</p>
    <FactList class="stands__facts" :facts="facts" />
    <p class="stands__act">
      <UiButton v-if="!isNewest" @click="emit('newest')">{{ word('toNewest') }}</UiButton>
      <UiButton v-else-if="answers" variant="primary" :to="`/strategy/pipeline/${paper.opportunity.id}`">{{ word('toAnswer') }}</UiButton>
      <UiButton v-else-if="mayWrite" variant="primary" @click="emit('write')">{{ word('write') }}</UiButton>
    </p>
  </Tile>
</template>

<style scoped>
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stands .stands__says { margin-block-end: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.stands .stands__act { display: flex; margin-block-start: var(--space-5); }
.stands .stands__facts { margin-block-start: auto; padding-block-start: var(--space-4); }
.stands .stands__act:not(:has(*)) { display: none; }
</style>
