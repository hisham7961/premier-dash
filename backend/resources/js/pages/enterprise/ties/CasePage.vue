<script setup>
/*
 * One case: its two sides on one scale with the difference leading and what rests on it at its foot, what can be done about it beside them, and under that what was kept back,
 * what is tied to it and what it could be. What happened to it is folded.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CaseDecision from '../../../components/enterprise/ties/CaseDecision.vue';
import CaseGap from '../../../components/enterprise/ties/CaseGap.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KeptBack from '../../../components/enterprise/ties/KeptBack.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import TieList from '../../../components/enterprise/ties/TieList.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { amidLine, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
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
const follow = () => dialog.ask({ title: t('enterprise.assure.followDo'), about: title.value, action: t('enterprise.assure.followDo'), body: t('enterprise.assure.followSays'), fields: [], send: async () => {
    const answer = await api.post('/leaks/follow', { kind: 'case', id: one.value.id, area: 'treasury' });
    router.push(`/enterprise/excellence/improvements/${answer.data.id}?entity=${scope.value.id}`);

    return answer;
} });
const told = computed(() => (one.value ? inOneLine([say(one.value.kind.title), amidLine(say(one.value.state.title))], locale.value) : null));
/** The first tie that is only asked is answered beside the two sides; the others stand in the list. */
const asked = computed(() => (one.value.closes === null || one.value.request ? null : one.value.ties.find((tie) => tie.state.key === 'proposed' && tie.amount !== undefined && !tie.from.hidden && !tie.to.hidden) ?? null));
const standing = computed(() => one.value.ties.filter((tie) => tie !== asked.value));
/** What it could be besides the record that is asked already. */
const choices = computed(() => one.value.choices.filter((choice) => ![asked.value?.from, asked.value?.to].some((side) => side?.key === choice.key && side.origin === choice.origin)));
const hasChoices = computed(() => choices.value.length > 0 && may.value);
/** Nothing is asked of a case that is closed: the one or two records that closed it have their room under what closed it. */
const isClosed = computed(() => one.value.closes === null && one.value.side !== null && !hasChoices.value && [1, 2].includes(standing.value.length) && !one.value.more_ties);
const may = computed(() => one.value.may.decide && one.value.request === null);
const title = computed(() => (one.value === null ? null : one.value.about.key ? `${say(one.value.about.kind.title)} ${one.value.about.name}` : tn('enterprise.ties.ofADay', one.value.about.number, { day: formatDate(one.value.about.day, locale.value) })));
</script>

<template>
  <EnterprisePage :title="title ?? t('enterprise.ties.pages.case')" :subtitle="told">
    <ResourceState :resource="answer" :rows="8" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[320]" @retry="again" /></template>
      <Gripping form="step" :stacked="isClosed" :wide="8" :rows="[260, 72]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('difference')" :wide="12" :grips="grips"><CaseGap :one="one" :untied="one.side !== null && one.ties.length === 0" /></Tile></template>
        <template #beside="{ grips }">
          <CaseDecision :one="one" :asked="asked" :may="may" :may-follow="mayFollow" :grips="grips" @accept="accept(one)" @follow="follow" @confirm="confirm" @undo="undo" @approve="approve" @refuse="refuse" />
        </template>
        <Tile v-if="isClosed" :title="word('tiedTo')" :wide="12">
          <TieList class="tied" :ties="standing" :about="one.side" :may-decide="may" @confirm="confirm" @undo="undo" />
        </Tile>
      </Gripping>
      <TileGrid class="under">
        <Tile v-if="one.way.length > 0" :title="word('wayTitle')" :wide="12"><KeptBack :gross="one.gross" :way="one.way" :expected="one.expected" /></Tile>
        <Tile v-if="one.side && standing.length > 0 && !isClosed" :title="word('tiedTo')" :wide="hasChoices ? 7 : 12">
          <TieList class="tied" :class="{ 'tied--wide': !hasChoices }" :ties="standing" :about="one.side" :may-decide="may" @confirm="confirm" @undo="undo" />
          <p v-if="one.more_ties" class="quiet">{{ word('moreTies') }}</p>
        </Tile>
        <Tile v-if="hasChoices" :title="word('couldBe')" :wide="standing.length > 0 ? 5 : 12">
          <p class="quiet">{{ word('couldBeNote') }}</p>
          <ul class="choices"><li v-for="choice in choices" :key="choice.key"><SideLine :side="choice" /><UiButton size="sm" variant="secondary" :aria-label="calledBy(word('tie.act'), choice.name)" @click="tie(one.side, choice)">{{ word('tie.act') }}</UiButton></li></ul>
        </Tile>
      </TileGrid>
      <FoldedPart class="under" :label="word('stepsTitle')" :says="isolateFigures(tn('enterprise.ties.stepsOf', one.steps.length, { day: formatDate(one.steps[0]?.at, locale) }))">
        <ol class="steps">
          <li v-for="step in one.steps" :key="step.id">
            <div><strong>{{ say(step.what.title) }}</strong><span v-if="step.reason">{{ say(step.reason.title) }}</span></div>
            <p><time :datetime="step.at">{{ formatDateTime(step.at, locale) }}</time><span v-if="step.by">{{ word('by', { name: step.by }) }}</span></p>
            <p v-if="step.why" class="steps__why"><span><bdi><q>{{ step.why }}</q></bdi></span></p>
            <p v-if="step.expected || step.observed" class="steps__sums"><span v-if="step.expected">{{ word('expected') }} <ViewFigure :metric="step.expected" /></span><span v-if="step.observed">{{ word('observed') }} <ViewFigure :metric="step.observed" /></span></p>
          </li>
        </ol>
      </FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.under { margin-block-start: var(--space-2); }
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.tied { margin-block-start: var(--space-3); }
.tied--wide :deep(.ties) { grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); }
.choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-4) var(--space-7); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.choices li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.choices li > :first-child { inline-size: 100%; }
.steps { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.steps li { padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--line); overflow-wrap: anywhere; }
.steps li:first-child { border-color: var(--teal-hue); }
.steps div, .steps p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; color: var(--text-2); }
.steps strong { color: var(--text); font-weight: var(--weight-name); }
.steps .steps__why { color: var(--text); }
</style>
