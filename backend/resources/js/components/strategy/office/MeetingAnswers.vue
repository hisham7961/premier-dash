<script setup>
/* The six questions of the meeting, each answered out of the brief under the name of whoever looks after it. No model is needed for them. */
import { computed } from 'vue';
import BriefPoints from './BriefPoints.vue';
import CenterRegion from '../CenterRegion.vue';
import NotKnown from './NotKnown.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WaitingList from './WaitingList.vue';
import { briefAt } from '../../../lib/strategy/office.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    work: { type: Object, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key) => t(`strategy.office.office.${key}`);
const answers = computed(() => props.meeting.answers.map((one) => ({
    ...one,
    waits: one.key === 'today' && (one.waiting_count > 0 || one.parts_that_could_not_say > 0) ? { first: one.waiting, count: one.waiting_count, has_more: one.waiting_has_more, parts_that_could_not_say: one.parts_that_could_not_say } : null,
})));
</script>

<template>
  <CenterRegion :title="word('answers')">
    <template #actions><OpenableLink class="way" :to="briefAt(meeting.brief_id)">{{ word('inBrief') }}</OpenableLink></template>
    <div class="answers">
      <article v-for="one in answers" :key="one.key" class="answer">
        <header><h3>{{ sentenceOf(one.question, locale) }}</h3><p>{{ sentenceOf(one.voice_name, locale) }}</p></header>
        <p class="answer__said">{{ isolateFigures(sentenceOf(one.said, locale)) }}</p>
        <BriefPoints v-if="one.facts.length > 0" :facts="one.facts" :evidence="meeting.brief.evidence" :work="work" :most="3" />
        <NotKnown v-if="one.not_known" :not-known="one.not_known" />
        <p v-if="one.more > 0" class="answer__more">{{ isolateFigures(tn('strategy.office.office.more', one.more)) }}</p>
        <WaitingList v-if="one.waits" :waiting="one.waits" />
      </article>
    </div>
  </CenterRegion>
</template>

<style scoped>
.answers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.answer + .answer { padding-block-start: var(--space-5); border-block-start: 1px solid var(--border); }
.answer header { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.answer h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.answer header p, .answer__more { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer__said { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
