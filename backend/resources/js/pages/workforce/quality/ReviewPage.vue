<script setup>
/*
 * One review: the result as it speaks for itself, and gripping into it the verdict, to be given or given, so that what is read and
 * what is said of it are in one window. What a verdict needs stands with the result until it is given: its checks and what is not known.
 * Afterwards, or where none is needed any more, the checks are the first of what is told of the review, unless what is not known fills
 * that side already: then they stay with the result. The parts of the result follow, one at a time.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ChecksPart from '../../../components/workforce/quality/ChecksPart.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultOpens from '../../../components/workforce/work/ResultOpens.vue';
import ResultRest from '../../../components/workforce/work/ResultRest.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import ReviewSaid from '../../../components/workforce/shared/ReviewSaid.vue';
import Tile from '../../../components/layout/Tile.vue';
import TwoResults from '../../../components/workforce/quality/TwoResults.vue';
import Untold from '../../../components/ui/Untold.vue';
import VerdictPart from '../../../components/workforce/quality/VerdictPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { drawnOf, figuresOf, linesOf, untoldIn } from '../../../lib/workforce/resultSays.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWhatWasRead } from '../../../composables/useWhatWasRead.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.review.${key}`, values);
const id = String(useRoute().params.review);
const api = useWorkforceApi();
const asked = useWorkforceResource((ask) => ask(`/quality/reviews/${id}`));
const review = computed(() => asked.data.value?.data ?? null);
const may = (act) => review.value.may.includes(act);

/** The result under review in the shape its own page reads. */
const result = computed(() => ({ ...review.value.result.content, who: review.value.made_by, at: review.value.result.made_at }));
const figures = computed(() => figuresOf(result.value));
const leading = computed(() => figures.value.known[0] ?? null);
/** A result of words alone, with no figure and no drawing, leaves room for the names of its checks. */
const isPlain = computed(() => leading.value === null && drawnOf(result.value, leading.value) === null);
const untold = computed(() => untoldIn(result.value, figures.value.unknown, locale.value, t('workforce.work.result.asOf')));
const isAwaited = computed(() => review.value.state.code === 'waiting');
/** A reason or two stand beside the result, and up to six while a verdict is awaited and the checks make the result tall; more of them take the width under it, in columns. */
const isLongUntold = computed(() => untold.value.length > (isAwaited.value && !isPlain.value ? 6 : 2));
const isUntoldBeside = computed(() => untold.value.length > 0 && !isLongUntold.value);
const isCheckedThere = computed(() => isAwaited.value || untold.value.length === 2);

const dialog = useDialog(() => asked.load());
const read = useWhatWasRead(() => review.value?.lock_version, () => asked.load());
const setAside = () => dialog.ask(read.asked({
    title: word('asideTitle'), about: review.value.order.title ?? word('noTitle'), body: word('asideBody'), action: word('asideAct'), said: word('asideDone'),
    fields: [
        { key: 'checks', type: 'several', label: word('asideWhich'), options: review.value.checks.filter(({ key }) => review.value.may_be_set_aside.includes(key)).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })), required: true },
        { key: 'why', type: 'long', label: word('asideWhy'), hint: word('asideHint'), required: true },
    ],
    held: { checks: review.value.may_be_set_aside },
    send: (body) => read.send((seen) => api.post(`/quality/reviews/${id}/set-aside`, { ...body, seen })),
}));
</script>

<template>
  <WorkforcePage :title="review?.order.title ?? t('workforce.quality.pages.review')" :subtitle="review ? saidIn(review.kind, locale) : null">
    <RecordState :resource="asked" :title="word('notThere')" :body="word('notThereBody')">
      <div v-if="review" class="parts">
        <Gripping form="step" stacked :beside-first="Boolean(review.verdict)" :rows="[224, 200]" :class="{ given: review.verdict, roomy: !isUntoldBeside }">
          <template #lead="{ grips }">
            <Tile rank="lead" :wide="12" :title="isolateFigures(word('result', { n: formatNumber(review.result.number, { locale }) }))" :grips="grips">
              <ResultOpens :result="result" :leading="leading" :lines="linesOf(result, figures.known)" :drawn="drawnOf(result, leading)" />
              <ChecksPart v-if="isCheckedThere" :review="review" :named="isPlain" @set-aside="setAside" />
            </Tile>
          </template>
          <template #beside="{ grips }"><VerdictPart :review="review" :grips="grips" @given="asked.load()" /></template>
          <Tile v-if="isUntoldBeside" class="untold-beside" :title="t('workforce.work.result.unknown')"><Untold :groups="untold" /></Tile>
          <Tile :title="word('about')">
            <!-- Once nothing waits its checks are part of how it came about, where there is room for them. -->
            <ChecksPart v-if="!isCheckedThere" :review="review" @set-aside="setAside" />
            <ReviewSaid rest :review="review" :class="{ after: !isCheckedThere }" />
            <FoldedPart v-if="review.before.length > 0" :label="isolateFigures(tn('workforce.quality.review.before', review.before.length))"><ReviewList :reviews="review.before" /></FoldedPart>
          </Tile>
        </Gripping>
        <WorkforceRegion v-if="review.kind.code === 'third_look'" :title="t('workforce.quality.two.title')" :subtitle="t('workforce.quality.two.how')"><TwoResults :review="review" /></WorkforceRegion>
        <Tile v-if="isLongUntold" class="untold-wide" :title="t('workforce.work.result.unknown')"><Untold :groups="untold" /></Tile>
        <ResultRest :result="result" :figures="figures.known" :leading="leading" />
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.parts > * { grid-column: auto; }
.after { margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.untold-wide :deep(.untold) { grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); }
.untold-beside :deep(.untold) { grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); }
/* A verdict that was given is as high as what it says, and what is told of the review takes the rest. */
.parts > .is-gripping { grid-template-rows: auto 1fr; }
/* What is said of a result is written beside it, in as much room as the result leaves. */
.parts > .roomy.is-gripping :deep(textarea) { min-block-size: 208px; }
</style>
