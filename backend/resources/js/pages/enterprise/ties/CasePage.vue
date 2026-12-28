<script setup>
/* One case: both sides, what accounts for the difference, what would close it, what rests on it, and every step of it. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import RequestCard from '../../../components/enterprise/ties/RequestCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TieList from '../../../components/enterprise/ties/TieList.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { CASE_TONES } from '../../../lib/enterprise/money.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const id = useRoute().params.case;
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/cases/${id}`));
const one = computed(() => answer.data.value?.data ?? null);
const { dialog, accept, confirm, undo, tie, approve, refuse } = useMoneyActs(answer.load);
/** One improvement follows a difference until the money is back. Asked twice, it is the same one. */
const opens = useOpenable();
const mayFollow = computed(() => opens(`/enterprise/excellence/improvements/1?entity=${scope.value.id}`, 'improve') !== null);
const router = useRouter();
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const follow = () => dialog.ask({ title: t('enterprise.assure.followDo'), action: t('enterprise.assure.followDo'), body: t('enterprise.assure.followSays'), fields: [], send: async () => {
    const answer = await api.post('/leaks/follow', { kind: 'case', id: one.value.id, area: 'treasury' });
    router.push(`/enterprise/excellence/improvements/${answer.data.id}?entity=${scope.value.id}`);

    return answer;
} });
const isOpen = computed(() => one.value.closes !== null);
const may = computed(() => one.value.may.decide && one.value.request === null);
const title = computed(() => (one.value === null ? null : one.value.about.key ? `${say(one.value.about.kind.title)} ${one.value.about.name}` : tn('enterprise.ties.ofADay', one.value.about.number, { day: formatDate(one.value.about.day, locale.value) })));
</script>

<template>
  <EnterprisePage :title="title ?? t('enterprise.ties.pages.case')" :subtitle="one ? say(one.kind.title) : null">
    <ResourceState :resource="answer" :rows="8" page>
      <div class="stands">
        <StatusChip :label="say(one.state.title)" :tone="CASE_TONES[one.state.key]" /><span>{{ say(one.reason.title) }}</span>
        <UiButton v-if="isOpen && may" variant="secondary" @click="accept(one)">{{ word('accept.act') }}</UiButton>
        <UiButton v-if="isOpen && mayFollow" variant="ghost" @click="follow">{{ t('enterprise.assure.followDo') }}</UiButton>
      </div>
      <RequestCard v-if="one.request" :request="one.request" @approve="approve" @refuse="refuse" />
      <dl class="amounts">
        <div><dt>{{ word('expected') }}</dt><dd><ViewFigure v-if="one.expected" :metric="one.expected" /><template v-else>{{ word('none') }}</template></dd></div>
        <div><dt>{{ word('observed') }}</dt><dd><ViewFigure v-if="one.observed" :metric="one.observed" /><template v-else>{{ word('none') }}</template></dd></div>
        <div><dt>{{ word('difference') }}</dt><dd><ViewFigure :metric="one.difference" signed /></dd></div>
        <div v-for="part in one.parts" :key="part.key"><dt>{{ say(part.title) }}</dt><dd><ViewFigure :metric="part.amount" signed /></dd></div>
      </dl>
      <p class="quiet">
        {{ tn('enterprise.ties.openSince', one.days) }}
        <template v-if="one.due_on">{{ word('dueOn', { day: formatDate(one.due_on, locale) }) }}</template>
        {{ word(one.tolerance_version ? 'toleratedBy' : 'tolerated', { version: one.tolerance_version }) }} <ViewFigure :metric="one.tolerance" />
      </p>
      <PageSection v-if="isOpen" :title="word('wouldClose')"><p class="says">{{ say(one.closes) }}</p><ul v-if="one.notes.length > 0" class="notes"><li v-for="note in one.notes" :key="note.key">{{ say(note) }}</li></ul></PageSection>
      <PageSection v-if="one.accepted" :title="word('acceptedTitle')"><p class="says">{{ word('saidBy', { name: one.accepted.by ?? word('somebody') }) }} <bdi>{{ one.accepted.why }}</bdi></p></PageSection>
      <PageSection v-if="one.side" :title="word('itself')"><SideLine :side="one.side" /></PageSection>
      <PageSection v-if="one.way.length > 0" :title="word('wayTitle')">
        <dl class="lines">
          <div v-if="one.gross"><dt>{{ word('gross') }}</dt><dd><ViewFigure :metric="one.gross" /></dd></div>
          <div v-for="part in one.way" :key="part.key"><dt>{{ say(part.title) }}</dt><dd><ViewFigure :metric="part.amount" signed /></dd></div>
        </dl>
        <p class="quiet">{{ word('lessOf') }}</p>
      </PageSection>
      <PageSection v-if="one.side" :title="word('tiedTo')">
        <NothingYet v-if="one.ties.length === 0" :text="word('nothingTied')" />
        <TieList v-else :ties="one.ties" :about="one.side" :may-decide="may" @confirm="confirm" @undo="undo" />
        <p v-if="one.more_ties" class="quiet">{{ word('moreTies') }}</p>
      </PageSection>
      <PageSection v-if="one.choices.length > 0 && may" :title="word('couldBe')" :subtitle="word('couldBeNote')">
        <ul class="choices"><li v-for="choice in one.choices" :key="choice.key"><SideLine :side="choice" /><UiButton size="sm" variant="secondary" @click="tie(one.side, choice)">{{ word('tie.act') }}</UiButton></li></ul>
      </PageSection>
      <PageSection v-if="one.rests.length > 0" :title="word('rests')"><ul class="notes"><li v-for="rest in one.rests" :key="rest.key">{{ say(rest) }}</li></ul></PageSection>
      <PageSection :title="word('stepsTitle')">
        <ol class="steps">
          <li v-for="step in one.steps" :key="step.id">
            <time :datetime="step.at">{{ formatDateTime(step.at, locale) }}</time>
            <span><strong>{{ say(step.what.title) }}</strong><template v-if="step.reason">{{ ' ' }}{{ say(step.reason.title) }}</template><template v-if="step.by">{{ ' ' }}{{ word('by', { name: step.by }) }}</template> <bdi v-if="step.why">{{ step.why }}</bdi></span>
            <span class="steps__sums"><ViewFigure v-if="step.expected" :metric="step.expected" /><template v-if="step.expected && step.observed"> / </template><ViewFigure v-if="step.observed" :metric="step.observed" /></span>
          </li>
        </ol>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-4); }
.stands button { margin-inline-start: auto; }
.amounts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0 0 var(--space-3); }
.amounts dt, .lines dt { font-size: var(--type-1); color: var(--text-muted); }
.amounts dd { margin: 0; font-size: var(--type-4); font-weight: 500; }
.lines { max-width: 420px; margin: 0; }
.lines div { display: flex; justify-content: space-between; gap: var(--space-4); padding: var(--space-2) 0; border-top: 1px solid var(--border); }
.lines div:first-child { border-top: 0; }
.lines dd { margin: 0; }
.quiet { margin: var(--space-2) 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.says { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.notes { margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); color: var(--text-muted); }
.choices, .steps { list-style: none; margin: 0; padding: 0; }
.choices li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: center; padding: var(--space-3) 0; border-top: 1px solid var(--border); }
.steps li { display: grid; grid-template-columns: 170px minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); padding: var(--space-2) 0; border-top: 1px solid var(--border); line-height: var(--leading-body); overflow-wrap: anywhere; }
.choices li:first-child, .steps li:first-child { border-top: 0; }
.steps time, .steps__sums { font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 640px) { .steps li, .choices li { grid-template-columns: minmax(0, 1fr); } }
</style>
