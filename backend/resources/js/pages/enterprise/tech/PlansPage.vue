<script setup>
/*
 * What each project is measured against. How far is each of them of what was agreed, and which of them has nothing to be measured by? Every
 * project is a lane on one scale of a hundred, and those without a plan are named under them, each a press from its first one. Beside it on lime
 * stands the plan that waits for a second person. Under it every plan as it was written, by whom and why.
 */
import { computed, ref } from 'vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HowFar from '../../../components/enterprise/tech/HowFar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WithoutPlan from '../../../components/enterprise/tech/WithoutPlan.vue';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { onSignal } from '../../../lib/signal.js';
import { shownBy, useTechnologyWords } from '../../../lib/enterprise/technology.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { word, say, day, entity, named, ofProjects, toneOf, signed } = useTechnologyWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/project-plans'));
const all = computed(() => ofProjects(answer.data.value?.data, answer.data.value?.meta?.projects));
const meta = computed(() => answer.data.value?.meta ?? {});
const mayPropose = computed(() => Boolean(meta.value.may_propose && meta.value.projects?.length));
const standing = ({ state }) => (['proposed', 'holds'].includes(state.value) ? state.value : 'over');
const pageOf = (one) => ({ path: `/enterprise/technology/plans/${one.id}`, query: entity.value });

const holds = computed(() => all.value.filter((one) => standing(one) === 'holds'));
const asked = computed(() => all.value.filter((one) => standing(one) === 'proposed'));
const isPlannedIn = (plans) => (id) => plans.some(({ project }) => project.id === id);
const isTold = ({ progress }) => isAvailable(progress) || isRange(progress);
/** The plans that hold, those first of which something is told, then those that wait for a project which has none yet. */
const lanes = computed(() => [...holds.value.filter(isTold), ...holds.value.filter((one) => !isTold(one)), ...asked.value.filter(({ project }) => !isPlannedIn(holds.value)(project.id))].map((one) => ({
    key: one.id, name: one.project.name ?? one.name, plan: one.name, to: pageOf(one), progress: one.progress, waits: standing(one) === 'proposed' ? say(one.state.title) : null,
})));
/** Nothing is said of how far these are. */
const without = computed(() => named(meta.value.projects).filter(({ value }) => !isPlannedIn([...holds.value, ...asked.value])(value)));

const way = useApprovalsWay();

/* Every plan as it was written. */
const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: t(`enterprise.supply.lenses.${key}`), held: null })));
const shown = computed(() => all.value.filter((one) => on.value === 'all' || standing(one) === on.value));
const usual = computed(() => theUsual(shown.value.map(({ state }) => state.value)));
const notes = computed(() => {
    const found = shown.value.find(({ state }) => state.value === usual.value);

    return [found ? t('enterprise.ground.usualRow', { label: word('state'), value: say(found.state.title) }) : null];
});
/** What is told of one, on one line: what follows its project goes on in its sentence. */
const onLine = ([first, ...rest]) => inOneLine([first, ...rest.map((part) => (first ? amidLine(part) : part))], locale.value);
const lines = computed(() => shown.value.map((one) => ({
    key: one.id, one, name: one.name, to: pageOf(one), quote: one.why, state: one.state.value === usual.value ? null : say(one.state.title), tone: toneOf(one),
    about: [
        onLine([one.project.name, one.version > 1 ? word('version', { n: one.version }) : null, one.since ? word('sinceDay', { day: day(one.since) }) : null, one.until ? word('untilDay', { day: day(one.until) }) : null]),
        signed(one),
    ],
})));

const dialog = useDialog(answer.load);
/** It opens with the project it was pressed at. */
const write = (project = null) => dialog.ask({
    title: word('writeTitle'), action: word('propose'), body: word('writeMeans'), said: word('asked'), held: project ? { project: project.value } : {},
    fields: [
        { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true }, { key: 'name', label: word('planName'), required: true },
        { key: 'items', type: 'rows', label: word('items'), add: word('addItem'), required: true, wide: true, of: [
            { key: 'code', type: 'code', label: word('code'), hint: word('codeHint'), required: true }, { key: 'title', label: word('item'), required: true, wide: true }, { key: 'needs', type: 'choice', label: word('needs'), options: named(meta.value.needs), required: true },
            { key: 'weight', type: 'number', label: word('weight'), hint: word('weightHint') }, { key: 'shown_by', type: 'words', label: word('shownBy'), hint: word('shownHint') },
        ] },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
    ],
    // What names no kind goes as it was typed, and the server says of which item it is.
    send: (typed) => api.post('/project-plans', { ...typed, items: typed.items.map((one) => ({ ...one, shown_by: (one.shown_by ?? []).map((shown) => shownBy(shown) ?? shown) })) }),
});
</script>

<template>
  <EnterprisePage :title="word('pages.plans')" :purpose="word('plansSubtitle')">
    <template v-if="mayPropose && all.length > 0" #actions><UiButton @click="write()">{{ word('write') }}</UiButton></template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[340]" @retry="again" /></template>
      <NothingYet v-if="all.length === 0" :text="word('none')" :means="word('noneMeans')"><UiButton v-if="mayPropose" variant="primary" @click="write()">{{ word('write') }}</UiButton></NothingYet>
      <template v-else>
        <Gripping v-if="lanes.length + without.length > 0" form="step" stacked :wide="asked.length + without.length > 0 ? 8 : 12" :rows="[230, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('howFar')" :wide="12" :grips="grips">
              <HowFar v-if="lanes.length > 0" :projects="lanes" /><p v-else class="none">{{ word('noneInForce') }}</p>
            </Tile>
          </template>
          <template v-if="asked.length + without.length > 0" #beside="{ grips }">
            <Tile v-if="asked.length > 0" v-bind="onSignal(way !== null)" class="wants" :title="say(asked[0].state.title)" :wide="12" :grips="grips">
              <p class="wants__name"><OpenableLink :to="pageOf(asked[0])"><bdi>{{ asked[0].name }}</bdi></OpenableLink></p>
              <p class="wants__why" dir="auto">{{ asked[0].why }}</p>
              <p>{{ signed(asked[0]) }}</p>
              <div class="acts"><ApprovalsLink act /><UiButton v-if="asked.length > 1" variant="ghost" @click="on = 'proposed'">{{ word('andMore', { n: formatNumber(asked.length - 1, { locale }) }) }}</UiButton></div>
            </Tile>
            <WithoutPlan v-else :projects="without" :may-propose="mayPropose" :grips="grips" @write="write" />
          </template>
          <template v-if="asked.length > 0 && without.length > 0" #default><WithoutPlan :projects="without" :may-propose="mayPropose" @write="write" /></template>
        </Gripping>

        <Register class="under" opening="line" :label="word('asWritten')" :noun="word('asWritten')" :held="shown.length" :notes="notes" :lenses="lenses" :on="on" @lens="on = $event">
          <StateBlock v-if="lines.length === 0" state="empty" depth="line" :body="word('noPlanHere')" :retryable="false" />
          <RowList v-else :rows="lines" />
        </Register>
      </template>
      <p class="under"><OpenableLink :to="{ path: '/enterprise/technology', query: { view: 'technology.work', ...entity } }">{{ word('openWork') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.wants p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.wants .wants__name { margin-block: var(--space-3) var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.wants .wants__why { margin-block: var(--space-4) var(--space-2); font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.none { margin: var(--space-4) 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.under { margin-block-start: var(--space-5); }
</style>
