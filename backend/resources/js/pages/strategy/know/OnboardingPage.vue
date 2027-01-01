<script setup>
/*
 * Getting to know a company: what its records say is put before somebody as a question of yes or no, and only what nobody knows is asked.
 * One question leads, large, beside a ring with a petal for each of them, so that how much of the company is known is seen before it is read.
 * What was found for the other questions waits on the signal; what the answers are needed for, which decides the order, is chosen in the
 * bar; the questions that are open stand under it by the part of the company they ask after, and the settled ones are folded.
 * It can be left at any question and gone on with later: every answer is kept as it is given.
 */
import { computed, useId } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskTheBooks from '../../../components/strategy/know/AskTheBooks.vue';
import BarField from '../../../components/frame/BarField.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FirstFew from '../../../components/FirstFew.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import KnownRing from '../../../components/marks/KnownRing.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Piece from '../../../components/layout/Piece.vue';
import QuestionList from '../../../components/strategy/know/QuestionList.vue';
import QuestionPanel from '../../../components/strategy/know/QuestionPanel.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { provideKnow } from '../../../composables/useKnow.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const here = route.path;
const ids = useId();
/** How far what waits reaches over the lead: over the ring, which stands under it. */
const REACH = 304, ROWS = [280, 128];
const know = provideKnow();
const word = (key, more) => t(`strategy.know.onboarding.${key}`, more);
const n = (value) => formatNumber(value, { locale: locale.value });

const inAddress = (name) => computed((before) => (route.path === here ? route.query[name] ?? '' : before ?? ''));
const purpose = inAddress('purpose');
const wanted = inAddress('question');
const set = (changes) => router.replace({ path: here, query: { ...route.query, ...changes } });

const answer = useStrategyResource((ask) => ask('/profile/questions', purpose.value ? { purpose: purpose.value } : {}), { also: () => purpose.value });
const asked = computed(() => answer.data.value?.data ?? null);
/** Until the answer names it the choice holds its place in the bar with its own name. */
const purposes = computed(() => (asked.value ? know.optionsOf('purposes') : [{ value: '', label: word('purpose') }]));
const chosen = computed(() => (asked.value ? purpose.value || answer.data.value.meta.purpose : ''));
const idOf = ({ section, key }) => (key === null ? section : `${section}.${key}`);
const isOpen = ({ state }) => ['to_confirm', 'to_answer'].includes(state);

const questions = computed(() => asked.value?.questions ?? []);
/** The one the address names, or the first that is open. None is left once all is said. */
const current = computed(() => questions.value.find((one) => idOf(one) === wanted.value) ?? questions.value.find(isOpen) ?? null);
const following = computed(() => {
    const at = questions.value.indexOf(current.value);

    return [...questions.value.slice(at + 1), ...questions.value.slice(0, Math.max(at, 0))].find(isOpen) ?? null;
});
function open(key) {
    set({ question: key });
    document.getElementById(`${ids}-now`)?.scrollIntoView?.({ block: 'start' });
}
const next = () => (following.value ? open(idOf(following.value)) : set({ question: undefined }));

/** Every question as a row, by the part of the company it asks after: where it stands stays the same whatever is answered. */
const order = computed(() => know.optionsOf('sections').map(({ value }) => value));
const placeOf = ({ section }) => (order.value.indexOf(section) < 0 ? order.value.length : order.value.indexOf(section));
const rows = computed(() => questions.value.map((one) => ({
    key: idOf(one), question: one, part: one.section, partName: know.nameOf('sections', one.section), name: sentenceOf(one.ask, locale.value), isNow: one === current.value,
    state: one.state, waits: one.waiting > 0,
    // An open question is what the list is of. Another standing is said, and what was found is counted.
    says: one.waiting > 0 ? tn('strategy.know.onboarding.waits', one.waiting, { n: n(one.waiting) }) : ['to_answer', 'done'].includes(one.state) ? null : word(`states.${one.state}`),
    stands: word(`states.${one.state}`),
})));
const petals = computed(() => [...rows.value].sort((one, other) => placeOf(one.question) - placeOf(other.question) || one.key.localeCompare(other.key)));
/** What was found for the others: a yes or a no settles each of them. */
const found = computed(() => rows.value.filter(({ waits, isNow }) => waits && !isNow));
const foundCount = computed(() => found.value.reduce((sum, { question }) => sum + question.waiting, 0));

const groups = computed(() => ['first', 'then', 'later'].map((group) => ({ group, rows: rows.value.filter(({ question }) => question.state !== 'done' && question.needed === group) })).filter((one) => one.rows.length > 0));
const settled = computed(() => rows.value.filter(({ state }) => state === 'done'));
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <BarField v-if="asked || ['idle', 'loading'].includes(answer.state.value)" :label="word('purpose')" :for-id="`${ids}-purpose`" :coming="!asked"><UiSelect :id="`${ids}-purpose`" :options="purposes" :model-value="chosen" @update:model-value="set({ purpose: $event, question: undefined })" /></BarField>
    <ResourceState :resource="know.choices">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :reach="REACH" :rows="ROWS" words @retry="again" /></template>
      <ResourceState :resource="answer">
        <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :reach="REACH" :rows="ROWS" words @retry="again" /></template>
        <div v-if="asked" class="know">
          <Gripping form="step" :wide="8" :reach="REACH" :rows="ROWS" stacked>
            <template #lead="{ grips }">
              <Piece :id="`${ids}-now`" as="section" class="now" hue="ink" :grips="found.length > 0 ? grips : {}" :aria-label="current ? sentenceOf(current.ask, locale) : word('finished')">
                <div class="now__said">
                  <QuestionPanel v-if="current" :key="idOf(current)" :question="current" :has-next="following !== null" @next="next" @changed="answer.load()" />
                  <div v-else class="finished">
                    <h2>{{ word('finished') }}</h2>
                    <p>{{ word('finishedNote') }}</p>
                    <UiButton variant="primary" to="/strategy/knowledge?tab=version">{{ word('toVersion') }}</UiButton>
                  </div>
                </div>
                <div class="now__known" :class="{ 'is-under': found.length > 0 }">
                  <p class="sr-only">{{ isolateFigures(word('done', { done: n(asked.done), of: n(asked.of) })) }}</p>
                  <KnownRing :petals="petals" :done="asked.done" :of="word('settledOf', { of: n(asked.of) })" :label="word('ring')" @open="open" />
                </div>
              </Piece>
            </template>
            <template v-if="found.length > 0" #beside="{ grips }">
              <Tile rank="signal" :title="word('found')" :grips="grips">
                <div class="found">
                  <div class="found__count"><strong><FigureText :value="String(foundCount)" kind="count" /></strong><DotCount :count="foundCount" /></div>
                  <FirstFew v-slot="{ rows: shown }" :rows="found" :most="3">
                    <ul><li v-for="row in shown" :key="row.key"><button type="button" @click="open(row.key)"><span class="sr-only">{{ word('open') }}: </span><span>{{ row.name }}</span><FigureText :value="String(row.question.waiting)" kind="count" /></button></li></ul>
                  </FirstFew>
                </div>
              </Tile>
            </template>
            <AskTheBooks v-if="know.may.value.profile" @done="answer.load()" />
          </Gripping>
          <Tile v-if="groups.length > 0" :title="word('stillOpen')" :period="groups.length === 1 ? word(`groups.${groups[0].group}`) : null">
            <p class="hint">{{ word('orderedBy') }}</p>
            <section v-for="one in groups" :key="one.group" class="ahead">
              <h3 v-if="groups.length > 1">{{ word(`groups.${one.group}`) }}</h3>
              <QuestionList :rows="one.rows" @open="open" />
            </section>
          </Tile>
          <!-- What is settled steps back: it has its answer, and can be looked at again. -->
          <div class="foot">
            <FoldedPart v-if="settled.length > 0" :label="`${word('groups.done')}: ${tn('strategy.know.onboarding.questions', settled.length, { n: n(settled.length) })}`"><QuestionList :rows="settled" @open="open" /></FoldedPart>
            <router-link to="/strategy/knowledge">{{ word('toKnowledge') }}</router-link>
          </div>
        </div>
      </ResourceState>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.know { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); min-width: 0; }
/* How wide a tile asks to be is for a grid of twelve. */
.know > :deep(.tile) { grid-column: auto; }
/* A question with much written under it makes the lead tall: what stands beside it stays as high as what it says. */
.know > :deep(.gripping--step.is-gripping) { grid-template-rows: auto minmax(0, 1fr); }
.know > :deep(.is-gripping > .gripping__others > .look) { max-block-size: 200px; }
.now { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6) var(--space-5); padding: var(--space-6); scroll-margin-block-start: 96px; }
.now__said { display: grid; min-width: 0; }
@media (min-width: 720px) { .now { grid-template-columns: minmax(0, 1fr) 292px; } }
.is-gripping .now__known.is-under { padding-block-start: var(--space-8); }
.finished { display: grid; align-content: center; justify-items: start; gap: var(--space-4); }
.finished h2 { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); }
.finished p { margin: 0; max-width: 34rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.found { display: grid; gap: var(--space-3); }
.found__count { display: flex; align-items: center; gap: var(--space-4); }
.found__count strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.found ul { display: grid; margin: 0; padding: 0; list-style: none; }
.found button:not(.btn) { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); width: 100%; min-height: 40px; padding: var(--space-2) 0; border: 0; background: none; font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--on); text-align: start; cursor: pointer; }
.found button:not(.btn):hover { text-decoration: underline; text-underline-offset: 0.3em; }
.hint { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ahead h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.foot { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-6); padding-inline: var(--space-2); }
.foot > details[open] { flex: 1 1 100%; }
.foot a { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
@media (max-width: 40rem) { .now { padding: var(--space-5) var(--space-4); } }
</style>
