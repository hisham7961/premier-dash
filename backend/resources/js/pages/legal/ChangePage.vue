<script setup>
/*
 * One text that no longer says what it said: what differs, what that means, whom it concerns and
 * what should follow.
 *
 * Nothing here moves a rule by itself. The page ends with a draft at most.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ChangeReading from '../../components/legal/source/ChangeReading.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import ReadWords from '../../components/legal/source/ReadWords.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TextComparison from '../../components/legal/source/TextComparison.vue';
import UiButton from '../../components/UiButton.vue';
import WhatToDo from '../../components/legal/source/WhatToDo.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import WhomItConcerns from '../../components/legal/source/WhomItConcerns.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalChanges as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { CHANGE_TONES, howItDiffers, placeName } from '../../lib/legalSources.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = useRecordId('change');
/** Which entities it concerns, and what it would cost them, is worked out for people who work here. */
const isFromOutside = useAuthStore().isFromOutside;

const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const change = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? {});

const day = (value) => formatDate(value, locale.value);
const title = computed(() => (change.value ? inLocale(change.value.source, 'name', locale.value) : t('legal.change.change')));

const about = computed(() => {
    const { before_version: before, source, detected_at: at, found_by: by, task } = change.value;

    return [
        { key: 'place', label: t('legal.source.place'), value: placeName(source, locale.value) },
        { key: 'found', label: t('legal.change.foundLabel'), value: day(at), note: said(by, locale.value) },
        { key: 'before', label: t('legal.change.comparedWith'), sentence: true, value: before && (before.effective_from ? t('legal.change.versionFrom', { name: asWritten(before.version_label), date: day(before.effective_from) }) : asWritten(before.version_label)) },
        { key: 'with', label: t('legal.change.with'), sentence: true, value: task?.assignee && (task.target_on ? t('legal.change.byDay', { name: asWritten(task.assignee.name), date: day(task.target_on) }) : asWritten(task.assignee.name)) },
    ];
});

const compared = computed(() => (change.value.comparison?.passages?.length > 0 ? change.value.comparison : null));

/* ── Reading both texts ────────────────────────────────────────────────────────────────── */

const reading = ref(null);
const texts = computed(() => [['readBefore', change.value.before], ['readAfter', change.value.after]].filter(([, copy]) => copy?.state.code === 'read'));
const open = (words, copy) => { reading.value = { title: inOneLine([title.value, day(copy.obtained_at)], locale.value), source: change.value.source.id, copy: copy.id }; };
</script>

<template>
  <LegalPage :title="title">
    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.change.notHere')" :body="t('legal.change.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <AlertBanner v-if="change.source.review_state?.code === 'observed'" class="observed" tone="info" :title="t('legal.lawSearch.found.states.observed')">
        <p>{{ t('legal.lawSearch.found.changeWaits') }} <OpenableLink :to="{ name: 'legal.source', params: { source: change.source.id } }">{{ t('legal.lawSearch.found.openSource') }}</OpenableLink></p>
      </AlertBanner>
      <LeadFigure :label="t('legal.change.what')" :statement="isolateFigures(howItDiffers(change.size, { t, tn, locale }))">
        <FactList :facts="about" />
        <template #answer>
          <p class="stands"><StatusChip :tone="CHANGE_TONES[change.state.code]" :label="said(change.state, locale)" /></p>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.change.compare')" :subtitle="compared ? null : t('legal.change.noPlaces')">
        <template v-if="texts.length > 0" #actions>
          <div class="texts">
            <UiButton v-for="[words, copy] in texts" :key="copy.id" size="sm" variant="ghost" @click="open(words, copy)">{{ t(`legal.change.${words}`) }}</UiButton>
          </div>
        </template>
        <TextComparison v-if="compared" :comparison="compared" />
        <aside v-if="change.suggestion" class="guess">
          <h3>{{ t('legal.change.suggestion') }}</h3>
          <p dir="auto">{{ said(change.suggestion, locale) }}</p>
          <p class="guess__by">{{ isolateFigures(t('legal.change.suggestionBy', { model: asWritten(change.suggestion.model), date: day(change.suggestion.written_at) })) }}</p>
        </aside>
      </PageSection>

      <PageSection v-if="change.work.length > 0" :title="t('legal.workOn.title')">
        <WorkOn :work="change.work" @changed="record.load()" />
      </PageSection>

      <ChangeReading :change="change" :kinds="meta.kinds" @changed="record.load()" />
      <WhomItConcerns v-if="!isFromOutside" :change="change" />
      <WhatToDo :change="change" :meta="meta" @changed="record.load()" />

      <PageSection v-if="change.looked_at_again.length > 0" :title="t('legal.change.again')">
        <ul class="again">
          <li v-for="run in change.looked_at_again" :key="run.id">
            <span class="again__who"><bdi>{{ inLocale(run.entity, 'name', locale) }}</bdi></span>
            <span>{{ run.why ? said(run.why, locale) : run.touched.length === 0 ? t('legal.change.nothingMoved') : isolateFigures(tn('legal.change.moved', run.touched.length)) }}</span>
            <span v-if="run.finished_at" class="again__when"><bdi>{{ day(run.finished_at) }}</bdi></span>
          </li>
        </ul>
      </PageSection>
    </ResourceState>
    <ReadWords :text="reading" @close="reading = null" />
  </LegalPage>
</template>

<style scoped>
.observed { margin-block-end: var(--space-4); }
.observed p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.observed a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.stands { margin: var(--space-2) 0 0; }
.texts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.guess { margin-block-start: var(--space-3); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); }
.guess h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.guess p { margin: 0; max-width: 46rem; }
.guess .guess__by { margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.again { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.again li { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); padding: var(--space-3) var(--space-4); }
.again li + li { border-block-start: 1px solid var(--border); }
.again__who { flex: 1 1 14rem; font-weight: 500; color: var(--text); }
.again__when { color: var(--text-muted); }
</style>
