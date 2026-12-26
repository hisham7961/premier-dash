<script setup>
/*
 * One view: what it is asked, how far its answer can be believed, and its parts in the order the server gives them.
 *
 * Every state is told apart: being read, nothing there, nothing that fits what is chosen, never connected, partly
 * there, old, closed to this reader, off, and failed. A figure that is missing is never a nought.
 */
import { computed } from 'vue';
import CoverageLine from './CoverageLine.vue';
import ResourceState from '../ResourceState.vue';
import StateBlock from '../StateBlock.vue';
import UiButton from '../UiButton.vue';
import ViewBlock from './ViewBlock.vue';
import ViewFile from './ViewFile.vue';
import ViewFilters from './ViewFilters.vue';
import { isolateFigures } from '../figureText.js';
import { sentenceOf, sentencesOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useViewQuestion } from '../../composables/useViewQuestion.js';

const props = defineProps({
    /** The key of the view, `commerce.orders`. */
    view: { type: String, required: true },
    /** Whose it is, as the server takes it: `3`, `3,5` or `all`. */
    companies: { type: String, default: null },
});
const { t, locale } = useI18n();
const question = useViewQuestion(() => props.view, () => props.companies);
const { resource } = question;
const told = computed(() => resource.data.value?.data ?? null);
const said = (one) => isolateFigures(sentenceOf(one, locale.value));

/** Why nothing can be said, in the words of the sources that are missing. */
const missing = computed(() => sentencesOf((told.value?.coverage ?? []).map(({ why }) => why), locale.value));

/** What the address asks for and this view does not have is taken out of it, once the server said so. */
const isRefused = computed(() => resource.error.value?.status === 422);
</script>

<template>
  <div class="view">
    <ViewFilters v-if="told" :question="question" :view="told.view" :choices="told.choices" />
    <ResourceState v-if="!isRefused" :resource="resource" :rows="6">
      <div v-if="told" class="view__answer">
        <div class="view__about">
          <p>{{ said(told.view.about) }}</p>
          <ViewFile v-if="told.view.is_exported && !['empty', 'unavailable'].includes(told.state)" :told="told" :asked="question.asked.value" />
        </div>
        <CoverageLine :told="told" />
        <StateBlock v-if="told.state === 'empty'" state="empty" :title="t(question.isNarrowed.value ? 'enterprise.ground.nothingFits' : 'enterprise.ground.nothingThere')" :body="t(question.isNarrowed.value ? 'enterprise.ground.nothingFitsBody' : 'enterprise.ground.nothingThereBody')" :retryable="false">
          <UiButton v-if="question.isNarrowed.value" size="sm" @click="question.widen()">{{ t('enterprise.ground.widen') }}</UiButton>
        </StateBlock>
        <StateBlock v-else-if="told.state === 'unavailable'" state="unknown" :title="t('enterprise.ground.notConnected')" :body="isolateFigures(missing.join(' ')) || t('enterprise.ground.notConnectedBody')" :retryable="false" />
        <ViewBlock v-for="block in told.blocks" :key="block.key" :block="block" :companies="told.asked.companies" />
        <p v-if="told.withheld.length > 0" class="view__withheld">{{ t('enterprise.ground.withheld') }} <span v-for="one in told.withheld" :key="one.text">{{ said(one) }}</span></p>
      </div>
    </ResourceState>
    <StateBlock v-else state="error" :title="t('enterprise.ground.refused')" :body="t('enterprise.ground.refusedBody')" :retryable="false">
      <UiButton size="sm" @click="question.beginAgain()">{{ t('enterprise.ground.beginAgain') }}</UiButton>
    </StateBlock>
  </div>
</template>

<style scoped>
.view { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; }
.view__answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: 24px; }
.view__about { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; margin-block-end: -12px; }
.view__about p { flex: 1 1 18rem; max-width: 68ch; margin: 0; font-size: 0.875rem; line-height: 1.7; color: var(--text-muted); }
.view__withheld { margin: 0; font-size: 0.8125rem; line-height: 1.7; color: var(--text-muted); }
.view__withheld span + span::before { content: ', '; }
:dir(rtl) .view__withheld span + span::before { content: '، '; }
</style>
