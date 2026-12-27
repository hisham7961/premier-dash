<script setup>
/*
 * One project of the Chief of Staff: where it stands and what its reader may do, the parts with who has each and
 * what waits for what, the joined result, what was decided and what it led to, and how the plan came to be.
 *
 * How far a part is, is told by its piece of work alone. The page asks again only while the project is under way.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CostOf from '../../../components/workforce/shared/CostOf.vue';
import EventLine from '../../../components/workforce/shared/EventLine.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MessagesAbout from '../../../components/workforce/shared/MessagesAbout.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PlanPart from '../../../components/workforce/plan/PlanPart.vue';
import PlanSteps from '../../../components/workforce/plan/PlanSteps.vue';
import ProjectAbout from '../../../components/workforce/plan/ProjectAbout.vue';
import ProjectStands from '../../../components/workforce/plan/ProjectStands.vue';
import QuestionPart from '../../../components/workforce/plan/QuestionPart.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResultAnswer from '../../../components/workforce/work/ResultAnswer.vue';
import ResultBasis from '../../../components/workforce/work/ResultBasis.vue';
import ResultRow from '../../../components/workforce/work/ResultRow.vue';
import VersionsPart from '../../../components/workforce/plan/VersionsPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { isUnderWay } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useProjectActs } from '../../../composables/useProjectActs.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key, values) => t(`workforce.chief.project.${key}`, values);
const id = Number(useRoute().params.project);

const record = useWorkforceResource(async (ask) => {
    const { data } = await ask(`/projects/${id}`);
    const isOpen = data.result !== null && !data.result.is_closed_to_you;
    // The project is told also where its result cannot be read now; the line of the result leads to it.
    const result = isOpen ? await ask(`/results/${data.result.id}`).catch(() => null) : null;

    return { project: data, result: result?.data ?? null };
});
const project = computed(() => record.data.value?.project ?? null);
const result = computed(() => record.data.value?.result ?? null);
const acts = useProjectActs(project, () => record.load());
useWhileUnderWay(() => isUnderWay(project.value), () => record.again(), 10000);

const mayChange = computed(() => project.value.may.includes('change'));
/** A version that waits for a word and has something to read; one that still asks shows its question alone. */
const hasSteps = computed(() => project.value.proposed !== null && (project.value.proposed.steps.length > 0 || project.value.proposed.problems.length > 0));
const LEDS = { order: 'led_order', approval: 'led_approval' };
</script>

<template>
  <WorkforcePage :title="project?.title ?? t('workforce.chief.pages.project')">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <div class="project">
        <WorkforceRegion quiet :title="word('stands')"><ProjectStands :project="project" :acts="acts" /></WorkforceRegion>

        <WorkforceRegion v-if="project.proposed?.question" :title="t('workforce.chief.question.title')">
          <QuestionPart :question="project.proposed.question" :may="mayChange" :send="acts.answer" @done="record.load()" />
        </WorkforceRegion>

        <WorkforceRegion v-if="project.result" :title="word('result')">
          <p v-if="project.result.is_closed_to_you" class="project__note">{{ word('closed') }}</p>
          <div v-else class="project__result">
            <ul><ResultRow :result="project.result" own /></ul>
            <template v-if="result"><ResultAnswer :result="result" /><ResultBasis :result="result" /></template>
            <OpenableLink class="project__way" :to="project.result.to">{{ word('openResult') }}</OpenableLink>
          </div>
        </WorkforceRegion>

        <PlanPart v-if="hasSteps && !project.plan" :plan="project.proposed" :title="word('first')" :may="mayChange" :busy="acts.busy.value" @settle="acts.settle" />
        <WorkforceRegion v-if="project.plan" :title="word('graph')"><PlanSteps :plan="project.plan" :result="project.result?.to ?? null" /></WorkforceRegion>
        <FoldedPart v-if="hasSteps && project.plan" :label="word('another')" :says="word('anotherSays', { n: project.plan.number })">
          <PlanPart :plan="project.proposed" :may="mayChange" :busy="acts.busy.value" @settle="acts.settle" />
        </FoldedPart>

        <div class="project__beside">
          <div>
            <WorkforceRegion :title="word('about')"><ProjectAbout :project="project" /></WorkforceRegion>
            <WorkforceRegion v-if="project.led_to.length > 0" :title="word('led')">
              <ul class="project__led"><li v-for="one in project.led_to" :key="`${one.kind}-${one.id}`"><OpenableLink class="project__way" :to="one.to">{{ isolateFigures(word(LEDS[one.kind] ?? 'led_board', { n: one.id })) }}</OpenableLink></li></ul>
            </WorkforceRegion>
            <CostOf what="project" :id="project.id" />
          </div>
          <div>
            <WorkforceRegion v-if="project.trail.length > 0" :title="word('trail')"><EventLine :events="project.trail" :most="6" /></WorkforceRegion>
            <WorkforceRegion :title="word('versions')"><VersionsPart :project="project" /></WorkforceRegion>
            <MessagesAbout :about="{ kind: 'project', id: project.id, name: project.title }" />
          </div>
        </div>
      </div>
    </RecordState>
    <LegalDialog :dialog="acts.dialog" />
  </WorkforcePage>
</template>

<style scoped>
.project, .project__beside, .project__beside > div { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-content: start; }
.project ul { margin: 0; padding: 0; list-style: none; }
.project__note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.project__result { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-2) var(--space-4) var(--space-3); background: var(--surface); border-radius: var(--radius-lg); }
.project__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (min-width: 1000px) { .project__beside { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6); } }
</style>
