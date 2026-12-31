<script setup>
/*
 * Asking about one legal entity. Before the first question the page leads with what the reader would ask about: how its duties stand, the
 * tax duty that comes first, what nobody recorded and what is at risk, each under the question that has it answered in full. All of it runs
 * into the place where one writes, and where the assistant is switched off that place says so in one line. Once something was asked the
 * answers lead, and the same matters stand beside them with what was asked before.
 *
 * `?conversation=` opens one of the reader's own conversations, which is where the legal history and
 * the words of a review lead. Another entity is another conversation.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import QuestionStreams from '../../components/assistant/QuestionStreams.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import OpenMatters from '../../components/legal/workspace/OpenMatters.vue';
import UiIcon from '../../components/UiIcon.vue';
import AskingTalk from '../../components/AskingTalk.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { ai, duties, legalWorkspace as api, risks } from '../../api/endpoints.js';
import { asWritten, inOneLine } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { loadCapabilities } from '../../lib/aiCapabilities.js';
import { said } from '../../lib/legalDuty.js';
import { useAsking } from '../../composables/useAsking.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const { entity, entityId } = useLegalEntity();

const words = (key, values) => t(`legal.workspace.ask.${key}`, values);
const name = computed(() => entity.value && (entity.value.display_name || entity.value.name));

const subject = computed(() => (entityId.value === null ? null : { kind: 'legal_entity', id: entityId.value }));
const asking = useAsking(subject, {
    answered(now) {
        address(now.id);
        earlier.load();
    },
});
const { messages, conversation, opening, sending, offered, ask, goOn, startAgain } = asking;
/** Nothing is asked yet: the page is the question. */
const begins = computed(() => messages.value.length === 0 && !opening.value && !sending.value);

/* What is on record of what is asked most. Each is asked for by itself, and a reader who may not read one is offered its question alone. */
const report = useEntityResource((asked, signal) => duties.report(asked, {}, signal));
const register = useEntityResource((asked, signal) => risks.list(asked, { open: true, per_page: 1 }, signal));
const isComing = computed(() => [report, register].some(({ data, state }) => data.value === null && ['idle', 'loading'].includes(state.value)));
/** What did not come is said, and asked for again, or a question without a figure would read as one nothing is known about. */
const failed = computed(() => [report, register].filter(({ data, state }) => data.value === null && ['error', 'offline'].includes(state.value)));
/** The questions that have a figure stand with it; whatever else can be asked at once stands under the place to write. */
const WITH_FIGURES = ['standing', 'due', 'missing', 'risks'];
const HUES = ['teal', 'sky', 'amber', 'coral'];
const others = (offered) => offered.filter(({ intent }) => !WITH_FIGURES.includes(intent));

const earlier = useEntityResource((asked, signal) => api.history(asked, { kinds: ['consultation'], per_page: 8 }, signal));
const before = computed(() => (earlier.data.value?.data ?? []).map((entry) => ({
    key: entry.key,
    name: said(entry.title, locale.value) ?? said(entry.what, locale.value),
    to: entry.href,
    about: [inOneLine([formatDate(entry.on, locale.value), entry.withheld ? said(entry.note, locale.value) : said(entry.state, locale.value)], locale.value)],
})));
/** The server has answered that nobody asked about this company yet. */
const isNew = computed(() => Boolean(earlier.data.value) && !earlier.error.value && before.value.length === 0);
/** What was asked before stands under the question once it is known: a list, or the line that there is none. */
const isTold = computed(() => earlier.data.value !== null || !['idle', 'loading'].includes(earlier.state.value));

/** Why nothing can be asked at all, in the server's sentences. Null until it has answered. */
const standing = ref(null);
/** It is known whether anything can be asked, or will not be: the question can be written. What can be asked at once and its figures may still come, and their place is kept. */
const isKnown = ref(false);
ai.status().then(({ data }) => { standing.value = data; }).catch(() => {}).finally(() => { isKnown.value = true; });
loadCapabilities();
const closed = computed(() => standing.value !== null && standing.value.ready !== true);

const named = computed(() => (/^[1-9]\d*$/.test(route.query.conversation ?? '') ? Number(route.query.conversation) : null));
const here = route.path;
function address(wanted) {
    // The entity is named again: another one may just have been chosen, and is not in the address yet.
    if (route.path === here) router.replace({ query: { ...route.query, entity: entityId.value ?? undefined, conversation: wanted ?? undefined } });
}

watch([entityId, named], ([now, wanted], [last]) => {
    if (now === null || route.path !== here) return;

    if (last && last !== now) address(null);
    else if (wanted === null && conversation.value !== null) startAgain();
    else if (wanted !== null && wanted !== conversation.value?.id) goOn(wanted);
}, { immediate: true });

function another() {
    startAgain();
    address(null);
}
</script>

<template>
  <LegalPage :title="t('legal.workspace.title')" :subtitle="t('legal.workspace.subtitle')" entity>
    <WorkspaceTabs />
    <PageComing v-if="begins && !isKnown" state="loading" form="lead" words :rows="[560]" />
    <section v-else-if="begins" class="ask ink" :aria-label="words('title', { name: asWritten(name) })">
      <h2 class="ask__name">{{ words('title', { name: asWritten(name) }) }}</h2>
      <OpenMatters v-if="entityId !== null" :entity="entityId" :offered="offered" :report="report.data.value?.data ?? null" :risks="register.data.value?.meta ?? null" :coming="isComing" :closed="closed" :busy="sending" @ask="(intent) => ask({ intent })" />
      <p v-if="failed.length > 0" class="ask__failed"><span><strong>{{ t(`states.${failed[0].state.value}Title`) }}</strong>{{ ' ' }}{{ t(`states.${failed[0].state.value}Body`) }}</span><UiButton size="sm" variant="secondary" icon="sync" @click="failed.forEach((one) => one.load())">{{ t('app.retry') }}</UiButton></p>
      <div class="ask__place">
        <QuestionStreams :hues="HUES" :still="closed" into />
        <!-- What is switched off is one line, where one would write. -->
        <p v-if="closed" class="ask__off"><UiIcon name="info" :size="18" /><span><strong>{{ t('assistant.notReady') }}</strong>{{ ' ' }}{{ standing.blockers.join(' ') }}</span></p>
        <AskingTalk v-else box-first :asking="asking" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)">
          <template #offers="{ offered: all, shut, ask: put }">
            <div v-if="others(all).length > 0" class="ask__others"><UiButton v-for="one in others(all)" :key="one.intent" size="sm" variant="secondary" :disabled="shut" @click="put({ intent: one.intent })">{{ one.label }}</UiButton></div>
          </template>
        </AskingTalk>
      </div>
      <p class="told">{{ words('body') }} <OpenableLink to="/assistant" class="link">{{ words('full') }}</OpenableLink></p>
    </section>
    <TileGrid v-if="!begins || (isTold && !isNew)">
      <Tile v-if="!begins" :title="words('title', { name: asWritten(name) })" :wide="8">
        <template v-if="messages.length > 0" #acts><button type="button" class="link" @click="another">{{ words('start') }}</button></template>
        <AlertBanner v-if="closed" tone="warning" :title="t('assistant.notReady')" :body="standing.blockers.join(' ')" />
        <AskingTalk :asking="asking" :closed="closed" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)" />
        <template #foot><OpenableLink to="/assistant" class="link">{{ words('full') }}</OpenableLink></template>
      </Tile>

      <Tile v-if="!begins" class="beside ink" :title="t('legal.workspace.open.title')" :wide="4">
        <OpenMatters v-if="entityId !== null" beside :entity="entityId" :offered="offered" :report="report.data.value?.data ?? null" :risks="register.data.value?.meta ?? null" :coming="isComing" :closed="closed" :busy="sending" @ask="(intent) => ask({ intent })" />
      </Tile>

      <Tile v-if="!isNew" :title="t('legal.workspace.earlier.title')" :wide="12">
        <ResourceState :resource="earlier" :rows="3"><div class="across"><RowList :rows="before" bare /></div></ResourceState>
        <template #foot><router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></template>
      </Tile>
    </TileGrid>
    <!-- Nothing asked before is a line, and no piece of its own. -->
    <p v-if="isNew" class="told beneath">{{ t('legal.workspace.earlier.none') }} <router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></p>
  </LegalPage>
</template>

<style scoped>
.told { margin: 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.ask { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); padding: var(--space-6); border-radius: var(--corner-tile); color: var(--text); box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a); }
.ask__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.ask__place { display: grid; grid-template-columns: minmax(0, 1fr); }
.ask__others { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.ask__off { display: flex; align-items: center; gap: var(--space-3); margin: 0; padding: var(--space-4) var(--space-5); border: 1px dashed var(--control); border-radius: var(--corner-inner); color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); }
.ask__off > :first-child { flex: none; }
.ask__off strong { color: var(--text); font-weight: var(--weight-name); }
.ask__failed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.ask__failed strong { color: var(--text); font-weight: var(--weight-name); }
.beneath { padding-inline: var(--space-5); }
.link { padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; cursor: pointer; }
.link:hover { color: var(--text); }
@media (min-width: 900px) { .across :deep(> ul) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-6); } }
@media (max-width: 640px) { .ask { padding: var(--space-4); } }
</style>
