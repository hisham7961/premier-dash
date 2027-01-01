<script setup>
/*
 * One improvement. What is it worth to mend this, how far did it come, and what does it wait for now? Every word for its worth stands on one
 * scale over the road it goes, the step that brings it on beside it, and who has it in hand under that. Then what was learned, what was found
 * with the ways that were weighed, what each word rests on, and what it shares and hangs on. What happened to it is folded.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import FoundOut from '../../../components/enterprise/assure/FoundOut.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NextStep from '../../../components/enterprise/assure/NextStep.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Stations from '../../../components/marks/Stations.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WorthSaid from '../../../components/enterprise/assure/WorthSaid.vue';
import WorthTable from '../../../components/enterprise/assure/WorthTable.vue';
import { OUTCOME_TONES, awaits, besideNext, broughtBy, isOutcomeTold, nextOf, roadOf } from '../../../lib/enterprise/improvements.js';
import { amidLine, asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useImprovementActs } from '../../../components/enterprise/assure/useImprovementActs.js';
import { written } from '../../../lib/enterprise/figures.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const line = (parts) => inOneLine(parts.filter(Boolean), locale.value);
/** What it brings and why it is there. On a phone it stands under what it is worth, for a long name has pushed the figure down already. */
const isPhone = useNarrow('row');
const brought = computed(() => (one.value ? line(broughtBy(one.value, word)) : null));
const route = useRoute();
const { scope } = useEnterpriseView();
const page = (id) => `/enterprise/excellence/improvements/${id}?entity=${scope.value.id}`;
const read = useEnterpriseResource((ask) => ask(`/improvements/${route.params.improvement}`));
const one = computed(() => read.data.value?.data ?? null);
const { dialog, act } = useImprovementActs(one, () => read.load());

const title = computed(() => (one.value ? say(one.value.title) : word('pages.improvement')));
/** What brings it on stands on the signal. The others stand where what they change is, and what moves or ends the whole of it behind one word. */
const beside = computed(() => [nextOf(one.value), ...besideNext(one.value)]);
const some = (...names) => names.filter((name) => one.value.may.includes(name) && !beside.value.includes(name));
const isSaid = computed(() => one.value.values.some((its) => its.version));
const ofWorth = computed(() => some('recommend', 'judge_by', 'measure', 'verify'));
/** Before a word was said of its worth there is no table for them to stand at. */
const more = computed(() => [...(isSaid.value ? [] : ofWorth.value), ...some('hand', 'assign', 'to_board', 'join', 'drop')]);
const foundActs = computed(() => some('find', 'look_into'));
const lessonActs = computed(() => some('write_lesson', 'read_lesson'));

const stations = computed(() => roadOf(one.value).map((its) => ({ key: its.stage, name: word(`stages.${its.stage}`), when: day(its.day), state: its.state, note: its.by })));
const hands = computed(() => [
    { key: 'leads', label: word('leads'), value: one.value.owner?.name ?? word('nobody') }, { key: 'does', label: word('does'), value: one.value.assignee?.name },
    { key: 'look', label: word('lookOn'), value: day(one.value.look_on) }, { key: 'outcome', label: word('outcome'), value: one.value.outcome && !isOutcomeTold(one.value) ? word(`outcomes.${one.value.outcome}`) : null }, { key: 'judged', label: word('judgedBy'), value: one.value.measure && !isSaid.value ? say(one.value.measure.name) : null }, { key: 'areas', label: word('seenIn'), value: line(one.value.areas.map((area) => word(`areas.${area}`))), sentence: true }, { key: 'about', label: word('about'), value: one.value.about },
    { key: 'days', label: word('days'), value: isSaid.value ? null : span(one.value), sentence: true },
]);
const said = computed(() => one.value.values.filter((its) => its.version));
const span = (its) => word('span', { from: day(its.from_day), to: day(its.until_day) });
/** Said once over the table where every word counts for the same days. */
const isOneSpan = computed(() => new Set(said.value.map(span)).size === 1 && span(said.value[0]) === span(one.value));
const judged = computed(() => (one.value.measure ? word('judgedLine', { figure: say(one.value.measure.name) }) : null));

const links = computed(() => one.value.links.map((its) => ({ key: its.id, name: its.name ? say(its.name) : word('hidden'), to: its.link, about: [word(`links.${its.kind}`)] })));
const overlaps = computed(() => one.value.overlaps.map((its) => ({
    key: its.with.id, name: say(its.with.title), to: page(its.with.id), state: word(`overlapStates.${its.state}`), tone: its.state === 'asked' ? 'warning' : 'neutral',
    about: [its.share ? word(its.is_later ? 'shareLater' : 'shareEarlier', { share: its.share }) : null, its.why ? word('whyLine', { text: asWritten(its.why), name: asWritten(its.by ?? word('somebody')) }) : word(`seenBy.${its.seen_by}`)],
})));
const before = computed(() => one.value.before.map((its) => ({ key: its.id, name: say(its.title), to: page(its.id), quote: its.lesson, state: its.outcome ? word(`outcomes.${its.outcome}`) : null, tone: OUTCOME_TONES[its.outcome], about: [line([its.verified ? written(its.verified, { t, tn, locale: locale.value }) : null, day(its.ended_on)])] })));
const steps = computed(() => one.value.steps.map((its, at) => ({ key: at, name: word(`steps.${its.what}`), quote: its.why, about: [word(its.by ? 'stepBy' : 'stepAlone', { name: asWritten(its.by), when: formatDateTime(its.at, locale.value) })] })));
const lesson = computed(() => one.value.lesson);
const lessonSays = computed(() => line([word(`lessonStates.${lesson.value.state}`), lesson.value.by ? amidLine(word('lessonBy', { name: asWritten(lesson.value.by) })) : null, lesson.value.read_by ? amidLine(word('lessonRead', { name: asWritten(lesson.value.read_by) })) : null]));
const hasFound = computed(() => Boolean(one.value.found || one.value.done_note || one.value.options?.length) || foundActs.value.length > 0 || (nextOf(one.value) ?? awaits(one.value)) !== 'find');
</script>

<template>
  <EnterprisePage :title="title" :whose="one ? title : null" :subtitle="one && !isPhone ? brought : null">
    <template v-if="one && more.length > 0" #actions>
      <DropMenu :label="calledBy(word('moreActs'), title)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <button v-for="name in more" :key="name" type="button" @click="act(name)">{{ word(`acts.${name}`) }}</button>
      </DropMenu>
    </template>
    <ResourceState :resource="read" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[350]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="8" :rows="[190, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('worth')" :wide="12" :grips="grips">
            <WorthSaid :values="one.values" />
            <p v-if="isPhone" class="brought">{{ brought }}</p>
          </Tile>
        </template>
        <template #beside="{ grips }"><NextStep :one="one" :page="page" :grips="grips" @act="act" /></template>
        <Tile :title="word('hands')" :wide="12"><FactList class="hands" :facts="hands" /></Tile>
      </Gripping>
      <TileGrid class="under">
        <Tile :title="word('road')" :wide="12"><Stations class="road" :items="stations" :label="word('road')" /></Tile>
        <Tile v-if="lesson || lessonActs.length > 0" :title="word('lesson')" :wide="12">
          <template v-if="lessonActs.length > 0" #acts><UiButton v-for="name in lessonActs" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
          <template v-if="lesson"><blockquote class="lesson" :lang="lesson.language" dir="auto">{{ lesson.text }}</blockquote><p class="quiet">{{ lessonSays }}</p></template>
        </Tile>
        <Tile v-if="hasFound" :title="word('found')" :wide="before.length > 0 ? 7 : 12">
          <template v-if="foundActs.length > 0" #acts><UiButton v-for="name in foundActs" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
          <FoundOut :one="one" />
        </Tile>
        <Tile v-if="before.length > 0" :title="word('before')" :wide="hasFound ? 5 : 12"><RowList :rows="before" bare /></Tile>
        <Tile v-if="isSaid" :title="word('evidence')" :period="isOneSpan ? word('countsFor', { days: span(one) }) : null" :wide="12">
          <template v-if="ofWorth.length > 0" #acts><UiButton v-for="name in ofWorth" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton></template>
          <p class="quiet">{{ [word('worthSays'), judged].filter(Boolean).join(' ') }}</p>
          <WorthTable :values="said" :days-said="isOneSpan" />
          <FoldedPart v-if="one.earlier.length > 0" :label="word('earlier')"><WorthTable :values="one.earlier" amounts /></FoldedPart>
        </Tile>
        <Tile v-if="overlaps.length > 0" :title="word('overlaps')" :wide="links.length > 0 ? 7 : 12">
          <template v-if="some('say_overlap').length > 0" #acts><UiButton size="sm" variant="secondary" @click="act('say_overlap')">{{ word('acts.say_overlap') }}</UiButton></template>
          <p class="quiet">{{ word('overlapsSay') }}</p>
          <RowList :rows="overlaps" bare />
        </Tile>
        <!-- Where nothing hangs on it the heading says so itself, and the piece is one line. -->
        <Tile :title="word('hangsOn')" :period="links.length > 0 ? null : word('hangsNothing')" :wide="overlaps.length > 0 && links.length > 0 ? 5 : 12">
          <template v-if="some('link', ...(overlaps.length > 0 ? [] : ['say_overlap'])).length > 0" #acts>
            <UiButton v-for="name in some('link', ...(overlaps.length > 0 ? [] : ['say_overlap']))" :key="name" size="sm" variant="secondary" @click="act(name)">{{ word(`acts.${name}`) }}</UiButton>
          </template>
          <RowList v-if="links.length > 0" :rows="links" bare />
        </Tile>
      </TileGrid>
      <FoldedPart class="under" :label="word('history')" :says="tn('enterprise.assure.stepsOf', steps.length, { day: day(one.steps.at(-1)?.at) })"><RowList :rows="steps" bare /></FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.road { margin-block-start: var(--space-4); }
.hands { margin-block-start: var(--space-3); }
.under { margin-block-start: var(--space-2); }
.lesson { max-inline-size: 60ch; margin: var(--space-3) 0 var(--space-2); font-size: var(--type-3); line-height: var(--leading-body); }
.brought { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
