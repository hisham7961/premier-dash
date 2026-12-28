<script setup>
/*
 * One paper: its words as employees are told them, whether a person has read and approved them, and for whom and how
 * long it is used. Before it binds, what was read out of the file stands here to be held against the paper.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { usePaperActs } from '../../../composables/usePaperActs.js';
import { useRouter } from 'vue-router';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.papers.${key}`, values);
const router = useRouter();
const id = Number(useRoute().params.material);
const read = useWorkforceResource((ask) => ask(`/academy/materials/${id}`));
const paper = computed(() => read.data.value?.data ?? null);
const { dialog, add, act, forWhom } = usePaperActs(({ data }) => (data.id === id ? read.load() : router.push(`/workforce/academy/materials/${data.id}`)));
useWhileUnderWay(() => ['being_read', 'awaits_a_scan'].includes(paper.value?.proposed?.state.key), () => read.again());

/** What moves it on stands first and alone in colour, what ends it last. */
const acts = computed(() => ['read', 'approve', 'end'].filter((one) => paper.value.may[one] && !(one === 'read' && paper.value.may.approve)));
const text = computed(() => paper.value.text ?? paper.value.proposed?.text ?? null);
const orders = computed(() => paper.value.attempts_to_give_orders || paper.value.proposed?.attempts_to_give_orders || 0);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const by = (who, at) => (who ? `${asWritten(who.name)}${at ? `${t('workforce.academy.list.sep')}${formatDateTime(at, locale.value)}` : ''}` : null);
const facts = computed(() => {
    const it = paper.value;

    return [
        { key: 'kind', label: t('workforce.academy.kind'), value: it.kind[locale.value], sentence: true },
        { key: 'version', label: t('workforce.academy.employee.version'), value: String(it.version) },
        { key: 'for', label: word('for'), value: forWhom(it), sentence: true },
        { key: 'language', label: word('language'), value: word(`languages.${it.language}`), sentence: true },
        { key: 'from', label: word('from'), value: day(it.effective_from), sentence: true },
        { key: 'until', label: word('until'), value: it.effective_from ? day(it.until) ?? word('noEnd') : null, sentence: true },
        { key: 'needs', label: word('needs'), value: formatList(it.needs_said.map(({ name }) => name[locale.value]), locale.value), sentence: true },
        { key: 'added', label: word('addedBy'), value: by(it.made_by, it.created_at), sentence: true },
        { key: 'read', label: word('readBy'), value: by(it.read_by, it.read_at), sentence: true },
        { key: 'approved', label: word('approvedBy'), value: by(it.approved_by, it.approved_at), sentence: true, note: it.by_one_person ? t('workforce.academy.onePerson') : null },
        { key: 'ended', label: word('ended'), value: day(it.ended_at), sentence: true, note: it.ended_why === 'replaced' ? t('workforce.academy.replaced') : it.ended_why },
    ].filter(({ value }) => value);
});
const ways = computed(() => [['memory', paper.value.knowledge_id, '/workforce/memory'], ['before', paper.value.replaces_id, '/workforce/academy/materials']].filter(([, id]) => id).map(([key, id, to]) => ({ key, to: `${to}/${id}` })));
</script>

<template>
  <WorkforcePage :title="paper?.title ?? t('workforce.academy.pages.material')">
    <template v-if="paper && (acts.length > 0 || paper.may.replace)" #actions>
      <UiButton v-for="one in acts" :key="one" :variant="one === 'end' ? 'danger-quiet' : 'primary'" @click="act(one, paper, { today: paper.today })">{{ word(`act.${one}`) }}</UiButton>
      <UiButton v-if="paper.may.replace" :loading="dialog.opening.value === 'add'" @click="add(paper)">{{ word('act.replace') }}</UiButton>
    </template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="paper" class="one">
        <div class="one__main">
          <div class="one__state"><StateMark :told="markOf('state', paper.standing)" /><p v-if="['draft', 'read'].includes(paper.state.key)">{{ word(`way.${paper.state.key}`) }}<template v-if="paper.waits_for_another">{{ ' ' }}{{ t('workforce.academy.anotherApproves') }}</template></p></div>
          <AlertBanner v-if="orders > 0" tone="warning" :body="isolateFigures(tn('workforce.academy.papers.orders', orders))" />
          <WorkforceRegion :title="word('words')" :subtitle="paper.state.key === 'draft' ? word('wordsNote') : word('wordsKept')">
            <template v-if="paper.may.read && paper.may.approve" #actions><UiButton size="sm" @click="act('read', paper)">{{ word('act.read') }}</UiButton></template>
            <div v-if="text" class="one__words" :dir="paper.language === 'ar' ? 'rtl' : 'ltr'" :lang="paper.language" tabindex="0" role="region" :aria-label="word('words')">{{ text }}</div>
            <p v-else>{{ paper.proposed?.state[locale] ?? word('emptyWords') }}</p>
            <p v-if="paper.proposed?.cut_off">{{ word('cut') }}</p>
          </WorkforceRegion>
          <p>{{ word('gave') }}</p>
        </div>
        <WorkforceRegion :title="word('about')"><FactList :facts="facts" /><p v-if="ways.length > 0" class="ways"><OpenableLink v-for="{ key, to } in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p></WorkforceRegion>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; }
.ways a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.one { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(280px, 1fr); gap: var(--space-5) var(--space-6); align-items: start; }
.one__main { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); min-width: 0; }
.one p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.one__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.one__words { max-height: 60vh; overflow-y: auto; padding: var(--space-4) var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; background: var(--surface); border-radius: var(--radius-lg); }
@media (max-width: 1000px) { .one { grid-template-columns: minmax(0, 1fr); } }
</style>
