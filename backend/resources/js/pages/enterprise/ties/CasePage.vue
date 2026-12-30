<script setup>
/*
 * One case: its two sides on one scale with the difference leading and what rests on it at its foot, what can be done about it beside them, and under that what was kept back,
 * what is tied to it and what it could be. What happened to it is folded.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CaseDecision from '../../../components/enterprise/ties/CaseDecision.vue';
import CaseGap from '../../../components/enterprise/ties/CaseGap.vue';
import CaseSteps from '../../../components/enterprise/ties/CaseSteps.vue';
import CouldBe from '../../../components/enterprise/ties/CouldBe.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KeptBack from '../../../components/enterprise/ties/KeptBack.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TieList from '../../../components/enterprise/ties/TieList.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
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
/**
 * A decision of a line or two leaves room under it for one short part of the case: the one or two records tied to it or that it could be,
 * what was kept back, or else what happened. Beside a question to answer or a request there is none.
 */
const near = computed(() => {
    const { request, side, more_ties: more, way, steps } = one.value;
    if (request || asked.value) return null;
    if (side !== null && [1, 2].includes(standing.value.length) && !more) return 'ties';
    if (hasChoices.value && choices.value.length < 3) return 'choices';
    if (way.length > 0) return 'way';

    return steps.length < 4 ? 'steps' : null;
});
/** What it could be stands in the row of its own where it is no short list. */
const isAChoice = computed(() => hasChoices.value && near.value !== 'choices');
const may = computed(() => one.value.may.decide && one.value.request === null);
const title = computed(() => (one.value === null ? null : one.value.about.key ? `${say(one.value.about.kind.title)} ${one.value.about.name}` : tn('enterprise.ties.ofADay', one.value.about.number, { day: formatDate(one.value.about.day, locale.value) })));
</script>

<template>
  <EnterprisePage :title="title ?? t('enterprise.ties.pages.case')" :subtitle="told">
    <ResourceState :resource="answer" :rows="8" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[320]" @retry="again" /></template>
      <Gripping form="step" :stacked="near !== null" :wide="8" :rows="near ? [176, 200] : [260, 72]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('difference')" :wide="12" :grips="grips"><CaseGap :one="one" :untied="one.side !== null && one.ties.length === 0" /></Tile></template>
        <template #beside="{ grips }">
          <CaseDecision :one="one" :asked="asked" :may="may" :may-follow="mayFollow" :grips="grips" @accept="accept(one)" @follow="follow" @confirm="confirm" @undo="undo" @approve="approve" @refuse="refuse" />
        </template>
        <Tile v-if="near" :title="word({ ties: 'tiedTo', choices: 'couldBe', way: 'wayTitle', steps: 'stepsTitle' }[near])" :wide="12">
          <TieList v-if="near === 'ties'" class="tied" :ties="standing" :about="one.side" :may-decide="may" @confirm="confirm" @undo="undo" />
          <CouldBe v-else-if="near === 'choices'" :choices="choices" @tie="tie(one.side, $event)" />
          <KeptBack v-else-if="near === 'way'" :gross="one.gross" :way="one.way" :expected="one.expected" />
          <CaseSteps v-else class="tied" :steps="one.steps" />
        </Tile>
      </Gripping>
      <TileGrid class="under">
        <Tile v-if="one.way.length > 0 && near !== 'way'" :title="word('wayTitle')" :wide="12"><KeptBack :gross="one.gross" :way="one.way" :expected="one.expected" /></Tile>
        <Tile v-if="one.side && standing.length > 0 && near !== 'ties'" :title="word('tiedTo')" :wide="isAChoice ? 7 : 12">
          <TieList class="tied" :class="{ 'tied--wide': !isAChoice }" :ties="standing" :about="one.side" :may-decide="may" @confirm="confirm" @undo="undo" />
          <p v-if="one.more_ties" class="quiet">{{ word('moreTies') }}</p>
        </Tile>
        <Tile v-if="isAChoice" :title="word('couldBe')" :wide="standing.length > 0 && near !== 'ties' ? 5 : 12"><CouldBe :choices="choices" @tie="tie(one.side, $event)" /></Tile>
      </TileGrid>
      <FoldedPart v-if="near !== 'steps'" class="under" :label="word('stepsTitle')" :says="isolateFigures(tn('enterprise.ties.stepsOf', one.steps.length, { day: formatDate(one.steps[0]?.at, locale) }))">
        <CaseSteps :steps="one.steps" />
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
</style>
