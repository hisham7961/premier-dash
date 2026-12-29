<script setup>
/*
 * One text that no longer says what it said. The two texts lead as one paper, what went out struck and what came in marked;
 * beside them stands how the change is read and what this reader may decide; under them what should follow, whom it
 * concerns and the work about it.
 *
 * Nothing here moves a rule by itself. The page ends with a draft at most.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ChangeReading from '../../components/legal/source/ChangeReading.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ReadWords from '../../components/legal/source/ReadWords.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import TextComparison from '../../components/legal/source/TextComparison.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import WhatToDo from '../../components/legal/source/WhatToDo.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import WhomItConcerns from '../../components/legal/source/WhomItConcerns.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalChanges as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { howItDiffers, placeName } from '../../lib/legalSources.js';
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
      <template #coming="{ state, told }"><PageComing :state="state" :told="told" @retry="record.load()" /></template>
      <AlertBanner v-if="change.source.review_state?.code === 'observed'" class="observed" tone="info" :title="t('legal.lawSearch.found.states.observed')">
        <p>{{ t('legal.lawSearch.found.changeWaits') }} <OpenableLink :to="{ name: 'legal.source', params: { source: change.source.id } }">{{ t('legal.lawSearch.found.openSource') }}</OpenableLink></p>
      </AlertBanner>

      <Gripping form="step" :wide="7">
        <template #lead="{ grips }">
          <Tile rank="lead" class="paper" :title="t('legal.change.compare')" :wide="12" :grips="grips">
            <template v-if="texts.length > 0" #acts>
              <UiButton v-for="[words, copy] in texts" :key="copy.id" size="sm" variant="ghost" @click="open(words, copy)">{{ t(`legal.change.${words}`) }}</UiButton>
            </template>
            <p class="paper__what">{{ isolateFigures(howItDiffers(change.size, { t, tn, locale })) }}</p>
            <TextComparison v-if="compared" :comparison="compared" />
            <p v-else class="paper__none">{{ t('legal.change.noPlaces') }}</p>
            <aside v-if="change.suggestion" class="guess">
              <h3>{{ t('legal.change.suggestion') }}</h3>
              <p dir="auto">{{ said(change.suggestion, locale) }}</p>
              <p class="guess__by">{{ isolateFigures(t('legal.change.suggestionBy', { model: asWritten(change.suggestion.model), date: day(change.suggestion.written_at) })) }}</p>
            </aside>
          </Tile>
        </template>
        <template #beside="{ grips }"><ChangeReading :change="change" :kinds="meta.kinds" :grips="grips" @changed="record.load()" /></template>
        <Tile hue="sky" :title="t('legal.change.what')">
          <dl class="about">
            <div v-for="fact in about.filter(({ value }) => value)" :key="fact.key">
              <dt>{{ fact.label }}</dt>
              <dd><template v-if="fact.sentence">{{ isolateFigures(fact.value) }}</template><bdi v-else>{{ isolateFigures(fact.value) }}</bdi><div v-if="fact.note" class="about__note">{{ fact.note }}</div></dd>
            </div>
          </dl>
        </Tile>
      </Gripping>

      <Sheet>
        <WhatToDo :change="change" :meta="meta" @changed="record.load()" />
        <WhomItConcerns v-if="!isFromOutside" :change="change" />
        <SheetPart v-if="change.work.length > 0" :title="t('legal.workOn.title')" beside>
          <WorkOn :work="change.work" @changed="record.load()" />
        </SheetPart>
        <SheetPart v-if="change.looked_at_again.length > 0" :title="t('legal.change.again')" beside>
          <ul class="again">
            <li v-for="run in change.looked_at_again" :key="run.id">
              <span class="again__who"><bdi>{{ inLocale(run.entity, 'name', locale) }}</bdi></span>
              <span>{{ run.why ? said(run.why, locale) : run.touched.length === 0 ? t('legal.change.nothingMoved') : isolateFigures(tn('legal.change.moved', run.touched.length)) }}</span>
              <span v-if="run.finished_at" class="again__when"><bdi>{{ day(run.finished_at) }}</bdi></span>
            </li>
          </ul>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <ReadWords :text="reading" @close="reading = null" />
  </LegalPage>
</template>

<style scoped>
.observed { margin-block-end: var(--space-4); }
.observed p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.observed a { font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
.paper__what { max-width: 28ch; margin: 0 0 var(--space-5); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.paper :deep(.passage__words) { font-size: var(--type-3); }
.paper__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* What a model made of it: set apart by a hatched edge, because nobody has answered for it. */
.guess { margin-block-start: var(--space-5); padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); border-inline-start: 2px dashed var(--text-3); }
.guess h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.guess p { margin: 0; max-width: 46rem; }
.guess .guess__by { margin-block-start: var(--space-2); color: var(--text-2); }
.about { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.about div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-3); }
.about dd { display: grid; margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.about__note { font-weight: var(--weight-text); }
.again { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.again li { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.again__who { flex: 1 1 14rem; font-weight: var(--weight-name); color: var(--text); }
.again__when { color: var(--text-2); }
</style>
