<script setup>
/*
 * Getting to know a company: what its records say is put before somebody as a question of yes or no, and
 * only what nobody knows is asked. What it is needed for decides the order, and it can be left at any
 * question and gone on with later: every answer is kept as it is given.
 */
import { computed, useId } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskTheBooks from '../../../components/strategy/know/AskTheBooks.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import PageSection from '../../../components/PageSection.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import QuestionPanel from '../../../components/strategy/know/QuestionPanel.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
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

const TONES = { to_confirm: 'warning', to_answer: 'info', not_known: 'neutral', done: 'positive' };
const groups = computed(() => ['first', 'then', 'later', 'done'].map((group) => ({
    group,
    rows: questions.value.filter((one) => (group === 'done' ? one.state === 'done' : one.state !== 'done' && one.needed === group)).map((one) => ({
        key: idOf(one), question: one, name: sentenceOf(one.ask, locale.value), marked: one === current.value, state: word(`states.${one.state}`), tone: TONES[one.state],
        about: [one.waiting > 0 ? tn('strategy.know.onboarding.waits', one.waiting, { n: n(one.waiting) }) : null],
    })),
})).filter(({ rows }) => rows.length > 0));
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <ResourceState :resource="know.choices" :rows="6">
      <ResourceState :resource="answer" :rows="8">
        <div v-if="asked" class="parts">
          <div class="top">
            <UiField :label="word('purpose')" :hint="word('purposeHint')" :for-id="`${ids}-purpose`"><UiSelect :id="`${ids}-purpose`" :options="know.optionsOf('purposes')" :model-value="purpose || answer.data.value.meta.purpose" @update:model-value="set({ purpose: $event, question: undefined })" /></UiField>
            <div class="top__done">
              <p>{{ isolateFigures(word('done', { done: n(asked.done), of: n(asked.of) })) }}</p>
              <ProgressBar :percent="(asked.done * 100) / asked.of" :height="6" aria-hidden="true" />
            </div>
          </div>
          <div :id="`${ids}-now`">
            <QuestionPanel v-if="current" :key="idOf(current)" :question="current" :has-next="following !== null" @next="next" @changed="answer.load()" />
            <section v-else class="finished">
              <h2>{{ word('finished') }}</h2>
              <p>{{ word('finishedNote') }}</p>
              <router-link to="/strategy/knowledge?tab=version">{{ word('toVersion') }}</router-link>
            </section>
          </div>
          <AskTheBooks v-if="know.may.value.profile" @done="answer.load()" />
          <!-- What is settled steps back: it has its answer, and can be looked at again. -->
          <component :is="group === 'done' ? FoldedPart : PageSection" v-for="{ group, rows } in groups" :key="group" v-bind="group === 'done' ? { label: word(`groups.${group}`), says: tn('strategy.know.onboarding.questions', rows.length, { n: n(rows.length) }) } : { title: word(`groups.${group}`) }">
            <RowList :rows="rows" :bare="group === 'done'"><template #acts="{ row }"><UiButton v-if="!row.marked" size="sm" variant="ghost" :aria-label="`${word('open')}: ${row.name}`" @click="open(row.question)">{{ word('open') }}</UiButton></template></RowList>
          </component>
          <p class="way"><router-link to="/strategy/knowledge">{{ word('toKnowledge') }}</router-link></p>
        </div>
      </ResourceState>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); min-width: 0; }
.top { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); align-items: start; gap: var(--space-4) var(--space-6); }
.top__done { display: grid; gap: var(--space-2); }
.top__done p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.finished { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-5); background: var(--surface); border-radius: var(--radius-lg); }
.finished h2 { margin: 0; font-size: var(--type-4); color: var(--text); }
.finished p { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.finished a, .way a { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.way { margin: 0; }
</style>
