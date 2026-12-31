<script setup>
/*
 * The feasibility papers on an opportunity. The newest leads with the money it needs at once and whether what was asked of it is met; the others
 * are a list under it. A first one begins with what it is about and one way to do it: everything else it lacks is named in it.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../CenterRegion.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PaperList from './PaperList.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, REVIEW_TONES, sumOf, VERDICT_TONES } from '../../../lib/strategy/chances.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { usePaperForms } from '../../../composables/usePaperForms.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const router = useRouter();
const word = (key, values) => t(`strategy.chances.papers.${key}`, values);
const dialog = useDialog((answer) => router.push(`/strategy/papers/${answer.data.id}`));
const { first } = usePaperForms();
const newest = computed(() => [...props.one.papers].sort((one, other) => (other.written_on ?? '').localeCompare(one.written_on ?? ''))[0] ?? null);
const others = computed(() => props.one.papers.filter((paper) => paper !== newest.value));
const about = computed(() => [
    newest.value.written_on ? word('writtenAs', { n: formatNumber(newest.value.version, { locale: locale.value }), when: formatDateTime(newest.value.written_on, locale.value) }) : null,
    newest.value.round > 1 ? word('round', { n: formatNumber(newest.value.round, { locale: locale.value }) }) : null, sentenceOf(newest.value.out_of_date, locale.value),
].filter(Boolean));
const mayWrite = computed(() => props.one.may.prepare && props.one.may.see_money && !props.one.is_settled && !props.one.waits_for && props.one.joined_to === null);
const begin = () => dialog.ask(() => first(props.one, inLocale(props.one, 'title', locale.value)));
</script>

<template>
  <Tile v-if="newest" rank="lead" :title="word('columns.needed')" :wide="12" :to="`/strategy/papers/${newest.id}`">
    <div class="paper">
      <p class="paper__sum">{{ isolateFigures(sumOf(newest.needed, locale) ?? word('notWorkedOut')) }}</p>
      <div class="paper__says">
        <p class="paper__name"><bdi>{{ newest.name }}</bdi></p>
        <!-- Whether it was approved says who has the next step, so it stands beside what came of it. -->
        <div v-if="newest.review || newest.verdict" class="paper__states"><StatusChip v-if="newest.review" :tone="REVIEW_TONES[newest.review.value]" :label="labelOf(newest.review, locale)" /><StatusChip v-if="newest.verdict" :tone="VERDICT_TONES[newest.verdict.value]" :label="labelOf(newest.verdict, locale)" /></div>
        <p v-for="line in sentencesOf(newest.verdict?.because ?? [], locale)" :key="line">{{ isolateFigures(line) }}</p>
        <p v-if="newest.gaps?.rows.length > 0">{{ isolateFigures(tn('strategy.chances.papers.lacks', newest.gaps.rows.length)) }}</p>
      </div>
    </div>
    <template #foot><p class="paper__about"><span v-for="line in about" :key="line">{{ isolateFigures(line) }}</span></p><UiButton v-if="mayWrite" size="sm" @click="begin">{{ word('begin') }}</UiButton></template>
  </Tile>
  <NothingYet v-else :text="word('noneOfThis')"><UiButton v-if="mayWrite" variant="primary" size="sm" @click="begin">{{ word('begin') }}</UiButton></NothingYet>
  <CenterRegion v-if="others.length > 0" :title="word('ofThis')" :subtitle="word('ofThisNote')"><PaperList :papers="others" of-one /></CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.paper { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4) var(--space-7); }
.paper p, .paper__about { margin: 0; line-height: var(--leading-body); }
.paper .paper__sum { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.paper__says { display: grid; justify-items: start; align-content: start; gap: var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.paper .paper__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.paper__states { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.paper__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin-block-end: var(--space-3); font-size: var(--type-1); color: var(--text-3); }
@media (min-width: 900px) { .paper { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; } }
@media (max-width: 640px) { .paper .paper__sum { font-size: var(--type-6); } }
</style>
