<script setup>
/*
 * The strategic workspace: the one assistant with one company of the center in view. The box to ask in leads, what can be asked at once stands under it, and
 * what this reader asked about that company before stands beside it. Nothing is kept here. Without a model, or without the right, it says which of them is
 * missing, and what is open without the assistant.
 *
 * `?conversation=` opens one of the reader's own conversations. Another company is another conversation.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import AskingTalk from '../../../components/AskingTalk.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { canRecord } from '../../../lib/voice.js';
import { capabilities } from '../../../lib/aiCapabilities.js';
import { conversations } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAsking } from '../../../composables/useAsking.js';
import { useDictation } from '../../../composables/useDictation.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.cso.workspace.${key}`, values);
const { scope } = useStrategyView();
const company = computed(() => scope.value?.id ?? null);

const read = useStrategyResource((ask) => ask('/officer/workspace'));
const place = computed(() => read.data.value?.data ?? null);
const closed = computed(() => place.value?.may_ask !== true);

const subject = computed(() => (place.value === null ? null : { ...place.value.subject, inView: place.value.in_view }));
const earlier = useStrategyResource((_, signal) => conversations.list({ about: `strategy_company:${company.value}` }, signal));
const asking = useAsking(subject, {
    answered(now) {
        address(now.id);
        earlier.load();
    },
});
const { messages, conversation, question, sending, goOn, startAgain } = asking;

const mayListen = computed(() => !closed.value && !sending.value && capabilities.value?.voice?.input === true && canRecord());
const dictation = useDictation(question, { mayListen, maxSeconds: () => capabilities.value?.voice?.max_seconds });

const named = computed(() => (/^[1-9]\d*$/.test(route.query.conversation ?? '') ? Number(route.query.conversation) : null));
const here = route.path;
function address(wanted) {
    if (route.path === here) router.replace({ query: { ...route.query, entity: company.value ?? undefined, conversation: wanted ?? undefined } });
}
// What is asked about is known once the workspace is read, and only then is an earlier conversation taken up.
watch([() => (place.value === null ? null : company.value), named], ([now, wanted], [last]) => {
    if (now === null || route.path !== here) return;

    if (last && last !== now) address(null);
    else if (wanted === null && conversation.value !== null) startAgain();
    else if (wanted !== null && wanted !== conversation.value?.id) goOn(wanted);
}, { flush: 'post' });

function put(one) {
    question.value = said(one, locale.value);
    asking.ask();
}
function another() {
    startAgain();
    address(null);
}

const before = computed(() => (earlier.data.value?.data ?? []).map((one) => ({
    key: one.id,
    name: one.title_withheld ? t('assistant.titleWithheld') : one.title || t('assistant.untitled'),
    to: { path: here, query: { ...route.query, conversation: one.id } },
    marked: one.id === conversation.value?.id,
    about: [one.last_message_at ? formatDateTime(one.last_message_at, locale.value) : null, tn('strategy.cso.workspace.turns', one.message_count, { n: formatNumber(one.message_count, { locale: locale.value }) })],
})));
/** What says something about the company without anybody being asked. */
/** Nothing was asked before, so the one conversation there is has the width. */
const hasBefore = computed(() => before.value.length > 0 || earlier.error.value !== null);
const OPEN = { tower: '/strategy', briefings: '/strategy/briefings', plans: '/strategy/plans', decisions: '/strategy/decisions', officer: '/strategy/officer' };
const NAMES = { tower: 'office.pages.tower', briefings: 'office.pages.briefings', plans: 'plans.pages.plans', decisions: 'board.pages.decisions', officer: 'cso.pages.officer' };
</script>

<template>
  <StrategyPage :title="t('strategy.cso.pages.workspace')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/officer">{{ word('officer') }}</OpenableLink>
    </template>
    <ResourceState :resource="read" :rows="8">
      <div v-if="place" class="columns" :class="{ 'is-one': !hasBefore }">
        <div class="main">
          <div v-if="closed" class="shut">
            <AlertBanner tone="warning" :title="word('closed')" :body="said(place.why_not, locale)" />
            <p class="shut__ways"><span>{{ word('without') }}</span><OpenableLink v-for="(to, key) in OPEN" :key="key" class="link" :to="to">{{ t(`strategy.${NAMES[key]}`) }}</OpenableLink></p>
          </div>
          <section class="talk ink">
            <header v-if="messages.length === 0 && !sending">
              <h2 class="talk__title">{{ word('about', { name: asWritten(inLocale(place.company, 'name', locale)) }) }}</h2>
              <p class="talk__body">{{ word('body') }}</p>
            </header>
            <AskingTalk box-first :asking="asking" :closed="closed" :placeholder="word('placeholder')" :gone="{ title: word('gone'), body: word('goneBody') }" :dictation="dictation" :hears="mayListen" @again="goOn(named)">
              <template #start>
                <ul v-if="!sending" class="talk__first">
                  <li v-for="one in place.questions" :key="one.key"><button type="button" class="talk__question" :disabled="closed" @click="put(one)">{{ said(one, locale) }}</button></li>
                </ul>
              </template>
            </AskingTalk>
            <p class="talk__foot">
              <button v-if="messages.length > 0" type="button" class="link" @click="another">{{ word('another') }}</button>
              <OpenableLink class="link" to="/assistant">{{ word('full') }}</OpenableLink>
            </p>
          </section>
        </div>
        <CenterRegion v-if="hasBefore" :title="word('earlier')" :resource="earlier" :rows="3" :is-empty="() => before.length === 0" :empty="word('earlierNone')">
          <RowList :rows="before" />
        </CenterRegion>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.columns { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.main, .shut { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.shut { gap: var(--space-2); }
.shut__ways { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.talk { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-5); border-radius: var(--corner-tile); }
.talk__title { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); text-wrap: balance; font-weight: 500; }
.talk__body { max-width: 46rem; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.talk__first { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--space-2); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.talk__question { width: 100%; height: 100%; min-height: 44px; padding: var(--space-3) var(--space-4); border: 0; border-radius: var(--corner-inner); background: var(--up); font: inherit; font-size: var(--type-2); line-height: var(--leading-body); text-align: start; color: var(--text); cursor: pointer; }
.talk__question:hover:not(:disabled) { background: var(--control-lit); }
.talk__question:disabled { color: var(--text-3); cursor: default; }
.talk__foot { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; }
.link { display: inline-flex; align-items: center; min-height: 40px; padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; cursor: pointer; }
.link:hover, .link:focus-visible { text-decoration: underline; }
.way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-3); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; font-size: var(--type-1); font-weight: 500; color: var(--text); }
@media (min-width: 1100px) {
    .talk__first { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .columns:not(.is-one) { grid-template-columns: minmax(0, 1fr) minmax(16rem, 20rem); }
}
@media (max-width: 640px) {
    .talk { padding: var(--space-4); }
    .talk__title { font-size: var(--type-4); }
}
</style>
