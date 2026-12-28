<script setup>
/*
 * One review, in the order it is read in: which work and why it is looked at, the result itself, its checks, and
 * then the verdict, given or to be given. Whoever may not give it reads why.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CheckRows from '../../../components/workforce/shared/CheckRows.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GiveReview from '../../../components/workforce/quality/GiveReview.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultInWhole from '../../../components/workforce/quality/ResultInWhole.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import ReviewSaid from '../../../components/workforce/shared/ReviewSaid.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import TwoResults from '../../../components/workforce/quality/TwoResults.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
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
const waits = computed(() => review.value?.state.code === 'waiting');
const whyNot = computed(() => review.value.why_not.map((one) => ({ text: one.en, text_ar: one.ar })));
const aside = computed(() => review.value.set_aside?.checks.map(({ key }) => key) ?? []);

const dialog = useDialog(() => asked.load());
const read = useWhatWasRead(() => review.value?.lock_version, () => asked.load());
const setAside = () => dialog.ask(read.asked({
    title: word('asideTitle'), body: word('asideBody'), action: word('asideAct'), said: word('asideDone'),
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
        <WorkforceRegion v-if="!waits" :title="word('verdict')" framed><ReviewSaid class="within" :review="review" /></WorkforceRegion>

        <section class="about" :aria-label="word('about')">
          <div><span class="about__label">{{ word('madeBy') }}</span><WhoLine :who="review.made_by" :size="32" /></div>
          <div v-if="waits"><span class="about__label">{{ word('waitsFor') }}</span><WhoLine :who="review.reviewer" :size="32" /></div>
          <div v-if="waits"><span class="about__label">{{ word('askedFor') }}</span><p>{{ saidIn(review.why, locale) }}. {{ word('lookedAtBy', { level: saidIn(review.level, locale) }) }}</p></div>
          <div class="about__ways"><OpenableLink :to="review.order.to">{{ word('toWork') }}</OpenableLink><OpenableLink :to="review.result.to">{{ word('toResult') }}</OpenableLink></div>
        </section>

        <WorkforceRegion v-if="review.kind.code === 'third_look'" :title="t('workforce.quality.two.title')" :subtitle="t('workforce.quality.two.how')"><TwoResults :review="review" /></WorkforceRegion>

        <div class="read">
          <WorkforceRegion :title="isolateFigures(word('result', { n: formatNumber(review.result.number, { locale }) }))">
            <template #actions><SinceWhen class="when" :on="review.result.made_at" /></template>
            <ResultInWhole :result="review.result.content" />
          </WorkforceRegion>
          <WorkforceRegion :title="t('workforce.quality.checks.title')" framed>
            <div class="within"><CheckRows :checks="review.checks" :aside="aside" /><UiButton v-if="may('set_aside')" class="aside" size="sm" @click="setAside">{{ word('asideAct') }}</UiButton></div>
          </WorkforceRegion>
        </div>

        <WorkforceRegion v-if="waits" :title="t('workforce.quality.give.title')" :subtitle="may('give') ? t('workforce.quality.give.how') : null" framed>
          <GiveReview v-if="may('give')" class="within give" :review="review" @given="asked.load()" @changed="asked.load()" />
          <SaidLines v-else class="within" :title="word('notYours')" :said="whyNot" />
        </WorkforceRegion>

        <FoldedPart v-if="review.before.length > 0" :label="isolateFigures(tn('workforce.quality.review.before', review.before.length))"><ReviewList :reviews="review.before" /></FoldedPart>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.about { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-3) var(--space-6); }
.about > div { display: grid; gap: var(--space-1); min-width: 0; }
.about p { margin: 0; max-width: 30rem; font-size: var(--type-1); line-height: var(--leading-body); }
.about__label { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.about .about__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.about__ways a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.read { display: grid; grid-template-columns: minmax(0, 5fr) minmax(18rem, 3fr); align-items: start; gap: var(--space-5); }
.within { padding: var(--space-4); }
.when { font-size: var(--type-1); color: var(--text-muted); }
.aside { margin-block-start: var(--space-3); }
.give { max-width: 52rem; }
@media (max-width: 1080px) { .read { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .within { padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); } }
</style>
