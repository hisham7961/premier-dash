<script setup>
/* One improvement from what was seen to what was learned: where it stands, what it is worth, what it hangs on, and what this reader may do now. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import WorthTable from '../../../components/enterprise/assure/WorthTable.vue';
import { OUTCOME_TONES, nextOf } from '../../../lib/enterprise/improvements.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useImprovementActs } from '../../../components/enterprise/assure/useImprovementActs.js';
import { written } from '../../../lib/enterprise/figures.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const route = useRoute();
const { scope } = useEnterpriseView();
const page = (id) => `/enterprise/excellence/improvements/${id}?entity=${scope.value.id}`;
const read = useEnterpriseResource((ask) => ask(`/improvements/${route.params.improvement}`));
const one = computed(() => read.data.value?.data ?? null);
const { dialog, act } = useImprovementActs(one, () => read.load());

/** The one act that brings it on stands at the top. The others stand where what they change is. */
const next = computed(() => nextOf(one.value));
const isMay = (name) => one.value.may.includes(name) && name !== next.value;
const some = (...names) => names.filter(isMay);

const facts = computed(() => [
    ['stage', word('stage'), word(`stages.${one.value.stage}`)], ['outcome', word('outcome'), one.value.outcome ? word(`outcomes.${one.value.outcome}`) : null],
    ['leads', word('leads'), one.value.owner?.name ?? word('nobody')], ['does', word('does'), one.value.assignee?.name], ['kind', word('kind'), word(`kinds.${one.value.kind}`)], ['cause', word('cause'), word(`causes.${one.value.cause}`)], ['about', word('about'), one.value.about],
    ['areas', word('seenIn'), one.value.areas.map((area) => word(`areas.${area}`)).join(locale.value === 'ar' ? '، ' : ', ')], ['days', word('days'), word('span', { from: day(one.value.from_day), to: day(one.value.until_day) })],
    ['judged', word('judgedBy'), one.value.measure ? say(one.value.measure.name) : null], ['approved', word('approvedBy'), one.value.approved_by], ['done', word('doneOn'), day(one.value.done_on)], ['look', word('lookOn'), day(one.value.look_on)],
]);
const options = computed(() => (one.value.options ?? []).map((its, at) => ({ key: at, name: its.name, about: [its.says], state: at === one.value.recommended ? word('recommended') : null, tone: 'info' })));
const links = computed(() => one.value.links.map((its) => ({ key: its.id, name: its.name ? say(its.name) : word('hidden'), to: its.link, about: [word(`links.${its.kind}`)] })));
const overlaps = computed(() => one.value.overlaps.map((its) => ({
    key: its.with.id, name: say(its.with.title), to: page(its.with.id), state: word(`overlapStates.${its.state}`), tone: its.state === 'asked' ? 'warning' : 'neutral',
    about: [its.share ? word(its.is_later ? 'shareLater' : 'shareEarlier', { share: its.share }) : null, its.why ? word('whyLine', { text: its.why, name: its.by ?? word('somebody') }) : word(`seenBy.${its.seen_by}`)],
})));
const before = computed(() => one.value.before.map((its) => ({ key: its.id, name: say(its.title), to: page(its.id), quote: its.lesson, state: its.outcome ? word(`outcomes.${its.outcome}`) : null, tone: OUTCOME_TONES[its.outcome], about: [its.verified ? written(its.verified, { t, tn, locale: locale.value }) : null, day(its.ended_on)] })));
const steps = computed(() => one.value.steps.map((its, at) => ({ key: at, name: word(`steps.${its.what}`), quote: its.why, about: [word(its.by ? 'stepBy' : 'stepAlone', { name: its.by, when: formatDateTime(its.at, locale.value) })] })));
const lesson = computed(() => one.value.lesson);
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="say(one.title)" :whose="say(one.title)">
    <template v-if="next" #actions><UiButton variant="primary" @click="act(next)">{{ word(`acts.${next}`) }}</UiButton></template>
    <AlertBanner v-if="one.joined_to" tone="info">{{ word('joinedTo') }} <OpenableLink :to="page(one.joined_to.id)">{{ say(one.joined_to.title) }}</OpenableLink></AlertBanner>
    <AlertBanner v-else-if="one.ended_why && one.stage === 'dropped'" tone="info" :body="word('droppedWhy', { text: one.ended_why })" />
    <AlertBanner v-if="one.asked" tone="info">
      {{ word(one.asked.where === 'board' ? 'waitsBoard' : 'waitsApproval') }} <OpenableLink v-if="one.asked.link" :to="one.asked.link">{{ word('openRequest') }}</OpenableLink>
      <UiButton v-if="isMay('ask_no_more')" size="sm" variant="ghost" @click="act('ask_no_more')">{{ word('acts.ask_no_more') }}</UiButton>
    </AlertBanner>
    <FactsOf :facts="facts" />

    <PageSection :title="word('worth')" :subtitle="word('worthSays')">
      <template v-if="some('recommend', 'judge_by', 'measure', 'verify').length > 0" #actions><UiButton v-for="name in some('recommend', 'judge_by', 'measure', 'verify')" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
      <WorthTable :values="one.values" />
      <FoldedPart v-if="one.earlier.length > 0" :label="word('earlier')"><WorthTable :values="one.earlier" /></FoldedPart>
    </PageSection>

    <PageSection :title="word('found')">
      <template v-if="some('find', 'look_into').length > 0" #actions><UiButton v-for="name in some('find', 'look_into')" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
      <p v-if="one.found" class="says"><bdi>{{ one.found }}</bdi></p>
      <NothingYet v-else :text="word('notFound')" />
      <RowList v-if="options.length > 0" :rows="options" />
      <p v-if="one.done_note" class="says"><bdi>{{ one.done_note }}</bdi></p>
    </PageSection>

    <PageSection v-if="lesson || isMay('write_lesson')" :title="word('lesson')">
      <template v-if="some('write_lesson', 'read_lesson').length > 0" #actions><UiButton v-for="name in some('write_lesson', 'read_lesson')" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
      <template v-if="lesson">
        <p class="says"><bdi>{{ lesson.text }}</bdi></p>
        <p class="quiet">{{ [word(`lessonStates.${lesson.state}`), lesson.by ? word('lessonBy', { name: lesson.by }) : null, lesson.read_by ? word('lessonRead', { name: lesson.read_by }) : null].filter(Boolean).join(' · ') }}</p>
      </template>
    </PageSection>

    <PageSection v-if="overlaps.length > 0 || isMay('say_overlap')" :title="word('overlaps')" :subtitle="word('overlapsSay')">
      <template v-if="some('say_overlap', 'join').length > 0" #actions><UiButton v-for="name in some('say_overlap', 'join')" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
      <RowList v-if="overlaps.length > 0" :rows="overlaps" />
    </PageSection>

    <PageSection :title="word('hangsOn')">
      <template v-if="isMay('link')" #actions><UiButton size="sm" variant="secondary" @click="act('link')">{{ word('acts.link') }}</UiButton></template>
      <RowList v-if="links.length > 0" :rows="links" />
      <NothingYet v-else :text="word('hangsNothing')" />
    </PageSection>

    <PageSection v-if="before.length > 0" :title="word('before')" :subtitle="word('beforeSays')"><RowList :rows="before" /></PageSection>
    <FoldedPart :label="word('history')"><RowList :rows="steps" bare /></FoldedPart>
    <div v-if="some('to_board', 'assign', 'hand', 'drop').length > 0" class="acts">
      <UiButton v-for="name in some('to_board', 'assign', 'hand', 'drop')" :key="name" size="sm" :variant="name === 'drop' ? 'danger-quiet' : 'ghost'" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.says { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); white-space: pre-wrap; }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
