<script setup>
/*
 * Getting to know a company: what its records say is put before somebody as a question of yes or no, and
 * only what nobody knows is asked. The one question leads, large, and beside it stand how far one is, what it is needed
 * for, which decides the order, and the questions still to come. It can be left at any question and gone on with
 * later: every answer is kept as it is given.
 */
import { computed, useId } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskTheBooks from '../../../components/strategy/know/AskTheBooks.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import QuestionList from '../../../components/strategy/know/QuestionList.vue';
import QuestionPanel from '../../../components/strategy/know/QuestionPanel.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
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
const know = provideKnow();
const word = (key, more) => t(`strategy.know.onboarding.${key}`, more);
const n = (value) => formatNumber(value, { locale: locale.value });

const inAddress = (name) => computed((before) => (route.path === here ? route.query[name] ?? '' : before ?? ''));
const purpose = inAddress('purpose');
const wanted = inAddress('question');
const set = (changes) => router.replace({ path: here, query: { ...route.query, ...changes } });

const answer = useStrategyResource((ask) => ask('/profile/questions', purpose.value ? { purpose: purpose.value } : {}), { also: () => purpose.value });
const asked = computed(() => answer.data.value?.data ?? null);
const idOf = ({ section, key }) => (key === null ? section : `${section}.${key}`);
const isOpen = ({ state }) => ['to_confirm', 'to_answer'].includes(state);

const questions = computed(() => asked.value?.questions ?? []);
/** The one the address names, or the first that is open. None is left once all is said. */
const current = computed(() => questions.value.find((one) => idOf(one) === wanted.value) ?? questions.value.find(isOpen) ?? null);
const following = computed(() => {
    const at = questions.value.indexOf(current.value);

    return [...questions.value.slice(at + 1), ...questions.value.slice(0, Math.max(at, 0))].find(isOpen) ?? null;
});
function open(question) {
    set({ question: idOf(question) });
    document.getElementById(`${ids}-now`)?.scrollIntoView?.({ block: 'start' });
}
const next = () => (following.value ? open(following.value) : set({ question: undefined }));

const groups = computed(() => ['first', 'then', 'later', 'done'].map((group) => ({
    group,
    rows: questions.value.filter((one) => (group === 'done' ? one.state === 'done' : one.state !== 'done' && one.needed === group)).map((one) => ({
        key: idOf(one), question: one, name: sentenceOf(one.ask, locale.value), isNow: one === current.value,
        // An open question is what the list is of. Another standing is said, and what was found is counted.
        says: one.waiting > 0 ? tn('strategy.know.onboarding.waits', one.waiting, { n: n(one.waiting) }) : ['to_answer', 'done'].includes(one.state) ? null : word(`states.${one.state}`),
        stands: word(`states.${one.state}`),
    })),
})).filter(({ rows }) => rows.length > 0));
const ahead = computed(() => groups.value.filter(({ group }) => group !== 'done'));
const settled = computed(() => groups.value.find(({ group }) => group === 'done') ?? null);
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <ResourceState :resource="know.choices" :rows="6">
      <ResourceState :resource="answer" :rows="8">
        <div v-if="asked" class="know">
          <div :id="`${ids}-now`" class="know__now">
            <QuestionPanel v-if="current" :key="idOf(current)" :question="current" :has-next="following !== null" @next="next" @changed="answer.load()" />
            <section v-else class="finished">
              <h2>{{ word('finished') }}</h2>
              <p>{{ word('finishedNote') }}</p>
              <router-link to="/strategy/knowledge?tab=version">{{ word('toVersion') }}</router-link>
            </section>
            <AskTheBooks v-if="know.may.value.profile" @done="answer.load()" />
          </div>
          <CenterRegion :title="word('far')">
            <div class="know__way">
              <div class="far">
                <p>{{ isolateFigures(word('done', { done: n(asked.done), of: n(asked.of) })) }}</p>
                <ProgressBar :percent="(asked.done * 100) / asked.of" :height="8" aria-hidden="true" />
              </div>
              <UiField :label="word('purpose')" :hint="word('purposeHint')" :for-id="`${ids}-purpose`"><UiSelect :id="`${ids}-purpose`" :options="know.optionsOf('purposes')" :model-value="purpose || answer.data.value.meta.purpose" @update:model-value="set({ purpose: $event, question: undefined })" /></UiField>
              <section v-for="{ group, rows } in ahead" :key="group" class="ahead">
                <h3>{{ word(`groups.${group}`) }}</h3>
                <QuestionList :rows="rows" @open="open" />
              </section>
              <!-- What is settled steps back: it has its answer, and can be looked at again. -->
              <FoldedPart v-if="settled" :label="`${word('groups.done')}: ${tn('strategy.know.onboarding.questions', settled.rows.length, { n: n(settled.rows.length) })}`"><QuestionList :rows="settled.rows" @open="open" /></FoldedPart>
              <p class="way"><router-link to="/strategy/knowledge">{{ word('toKnowledge') }}</router-link></p>
            </div>
          </CenterRegion>
        </div>
      </ResourceState>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.know, .know__now { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; min-width: 0; }
@media (min-width: 1100px) { .know { grid-template-columns: minmax(0, 5fr) minmax(0, 3fr); align-items: start; } }
.know__now { scroll-margin-block-start: 96px; }
.know__way { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.far { display: grid; gap: var(--space-3); }
.far p { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 400; color: var(--text); }
.ahead h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-3); }
.finished { display: grid; justify-items: start; gap: var(--space-3); padding: var(--space-6); background: var(--tile); border-radius: var(--corner-tile); }
.finished h2 { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: 400; color: var(--text); }
.finished p { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.finished a, .way a { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.way { margin: 0; }
</style>
