<script setup>
/*
 * One project of the Chief of Staff. What leads is what it has come to: its result where there is one, else the plan with who has each part and what waits
 * for what, else what was asked. Beside it stands where it is and what its reader may do; then what is missing or what happened last, the terms,
 * and what is kept of it.
 *
 * How far a part is, is told by its piece of work alone. The page asks again only while the project is under way.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CostOf from '../../../components/workforce/shared/CostOf.vue';
import EventLine from '../../../components/workforce/shared/EventLine.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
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
import ResultOpens from '../../../components/workforce/work/ResultOpens.vue';
import ResultRow from '../../../components/workforce/work/ResultRow.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import Tile from '../../../components/layout/Tile.vue';
import VersionsPart from '../../../components/workforce/plan/VersionsPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import Untold from '../../../components/ui/Untold.vue';
import { drawnOf, figuresOf, linesOf, untoldIn, wantsAWord } from '../../../lib/workforce/resultSays.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { isUnderWay } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useProjectActs } from '../../../composables/useProjectActs.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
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
/** A plan without a part has nothing to draw: why it cannot begin stands under where the project stands. */
const isDrawn = computed(() => (project.value.proposed?.steps.length ?? 0) > 0);
const hasSteps = computed(() => project.value.proposed !== null && (project.value.proposed.steps.length > 0 || project.value.proposed.problems.length > 0));
/** What the result says first, and what stands behind it: the notices, what is not known, what was taken as given and where it is from. */
const opens = computed(() => {
    if (!result.value) return null;
    const { known } = figuresOf(result.value);
    const leading = known[0] ?? null;

    return { result: result.value, leading, lines: linesOf(result.value, known), drawn: drawnOf(result.value, leading) };
});
/** The other figures of the answer keep their lines there: on the piece that leads stands the first alone. */
const behind = computed(() => {
    const { leading, lines } = opens.value;

    return { ...result.value, unknown: [], findings: result.value.findings.filter((one) => !wantsAWord(one)), answer: linesOf(result.value, leading ? [leading] : []).filter((line, at, all) => !lines.includes(line) && all.findIndex(({ text }) => text === line.text) === at) };
});
/** Which of what it has come to stands on the piece that leads. */
const leadsBy = computed(() => (opens.value ? 'result' : project.value.plan ? 'plan' : isDrawn.value ? 'proposed' : 'about'));
/** How much stands behind the result, in one line. */
/** What is urgent, where two answers differ and what is not known with its reason are told before anything is opened. */
const urgent = computed(() => ({ answer: [], advice: [], words: null, findings: result.value.findings.filter(wantsAWord) }));
const untold = computed(() => untoldIn(result.value, figuresOf(result.value).unknown, locale.value, t('workforce.work.result.asOf')));
const behindSays = computed(() => inOneLine([
    ...(behind.value.findings.length > 0 ? [tn('workforce.chief.project.notices', behind.value.findings.length)] : []), tn('workforce.chief.project.sources', result.value.sources.length),
], locale.value));
const LEDS = { order: 'led_order', approval: 'led_approval' };
</script>

<template>
  <WorkforcePage :title="project?.title ?? t('workforce.chief.pages.project')">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <div class="project">
        <PlanPart v-if="leadsBy === 'proposed'" :plan="project.proposed" :title="project.state === 'proposed' ? word('first') : null" :may="mayChange" :busy="acts.busy.value" @settle="acts.settle">
          <template #says="{ grips }"><ProjectStands :project="project" :acts="acts" :grips="grips" /></template>
        </PlanPart>
        <Gripping v-else form="step" stacked :beside-first="leadsBy === 'plan'">
          <template #lead="{ grips }">
            <Tile v-if="leadsBy === 'result'" rank="lead" :title="word('result')" :grips="grips">
              <ResultOpens v-bind="opens" />
              <p class="project__told"><StateMark of="result" :state="result.state" :why="result.why" /> <span v-if="result.is_of_a_former_aim">{{ t('workforce.work.result.former') }}</span> <OpenableLink class="project__way" :to="project.result.to">{{ word('openResult') }}</OpenableLink></p>
            </Tile>
            <Tile v-else-if="leadsBy === 'plan'" rank="lead" :title="word('graph')" :grips="grips"><PlanSteps :plan="project.plan" :result="project.result?.to ?? null" /></Tile>
            <Tile v-else rank="lead" :title="word('about')" :grips="grips"><ProjectAbout :project="project" leads /></Tile>
          </template>
          <template #beside="{ grips }">
            <ProjectStands :project="project" :acts="acts" :grips="grips">
              <QuestionPart v-if="project.proposed?.question" :question="project.proposed.question" :may="mayChange" :send="acts.answer" @done="record.load()" />
            </ProjectStands>
          </template>
          <WorkforceRegion v-if="project.trail.length > 0" :title="word('trail')"><EventLine :events="project.trail" :most="leadsBy === 'about' ? 3 : 4" /></WorkforceRegion>
        </Gripping>
        <p v-if="project.result?.is_closed_to_you" class="project__note">{{ word('closed') }}</p>
        <WorkforceRegion v-else-if="project.result && !opens" :title="word('result')"><LineRows><ResultRow :result="project.result" own /></LineRows></WorkforceRegion>
        <ResultAnswer v-if="opens && urgent.findings.length > 0" :result="urgent" :level="2" />
        <Tile v-if="opens && untold.length > 0" :title="t('workforce.work.result.unknown')"><Untold :groups="untold" /></Tile>
        <FoldedPart v-if="opens" :label="word('behind')" :says="behindSays"><div class="project__behind"><ResultAnswer bare :result="behind" /><ResultBasis :result="behind" /></div></FoldedPart>
        <PlanPart v-if="leadsBy === 'about' && hasSteps" :plan="project.proposed" />
        <FoldedPart v-if="hasSteps && project.plan" :label="word('another')" :says="word('anotherSays', { n: project.plan.number })">
          <PlanPart :plan="project.proposed" :may="mayChange" :busy="acts.busy.value" @settle="acts.settle" />
        </FoldedPart>
        <WorkforceRegion v-if="project.plan && leadsBy === 'result'" :title="word('graph')"><PlanSteps :plan="project.plan" /></WorkforceRegion>
        <div class="project__kept">
          <WorkforceRegion v-if="leadsBy !== 'about'" class="project__about" :title="word('about')"><ProjectAbout :project="project" /></WorkforceRegion>
          <WorkforceRegion v-if="project.led_to.length > 0" :title="word('led')">
            <ul><li v-for="one in project.led_to" :key="`${one.kind}-${one.id}`"><OpenableLink class="project__way" :to="one.to">{{ isolateFigures(word(LEDS[one.kind] ?? 'led_board', { n: one.id })) }}</OpenableLink></li></ul>
          </WorkforceRegion>
          <WorkforceRegion v-if="leadsBy === 'proposed' && project.trail.length > 0" :title="word('trail')"><EventLine :events="project.trail" :most="4" /></WorkforceRegion>
          <WorkforceRegion :title="word('versions')"><VersionsPart :project="project" /></WorkforceRegion>
          <CostOf what="project" :id="project.id" />
          <MessagesAbout :about="{ kind: 'project', id: project.id, name: project.title }" />
        </div>
      </div>
    </RecordState>
    <LegalDialog :dialog="acts.dialog" />
  </WorkforcePage>
</template>

<style scoped>
.project { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-content: start; }
.project ul { margin: 0; padding: 0; list-style: none; }
.project__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.project__told { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin: var(--space-4) 0 0; font-size: var(--type-1); }
.project__way { display: inline-flex; align-items: center; justify-self: start; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.project__behind { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-5) var(--space-6); }
.project__kept { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* What was asked is the longest of them: the short ones stand beside it, two over two. */
@media (min-width: 1100px) { .project__kept { grid-template-columns: repeat(3, minmax(0, 1fr)); } .project__kept:not(:has(> :nth-child(3))) { grid-template-columns: repeat(2, minmax(0, 1fr)); } .project__about { grid-row: span 2; } .project__about ~ :nth-child(4):last-child { grid-column: span 2; } }
</style>
