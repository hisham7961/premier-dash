<script setup>
/*
 * Asking about one legal entity: the questions and their answers, each with what it stands on, and
 * what the reader asked about it before. Before the first question the box leads on black, and what can be asked at once runs into it:
 * each in the hue of its matter. Once something was asked the answers are read on the plain ground, with the earlier ones beside them.
 *
 * `?conversation=` opens one of the reader's own conversations, which is where the legal history and
 * the words of a review lead. Another entity is another conversation.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import QuestionStreams from '../../components/assistant/QuestionStreams.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AskingTalk from '../../components/AskingTalk.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { ai, legalWorkspace as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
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
const { messages, conversation, opening, sending, goOn, startAgain } = asking;
/** Nothing is asked yet: the page is the question. */
const begins = computed(() => messages.value.length === 0 && !opening.value && !sending.value);
/** The matter a question is about, by the order they are offered in: how it stands, what is owed, what is missing, what presses, what is written. */
const HUES = ['teal', 'violet', 'amber', 'coral', 'sky', 'orchid', 'azure'];
/** So many questions are offered about a company. */
const OFFERS = 5;

const earlier = useEntityResource((asked, signal) => api.history(asked, { kinds: ['consultation'], per_page: 8 }, signal));
const before = computed(() => (earlier.data.value?.data ?? []).map((entry) => ({
    key: entry.key,
    name: said(entry.title, locale.value) ?? said(entry.what, locale.value),
    to: entry.href,
    about: [formatDate(entry.on, locale.value), entry.withheld ? said(entry.note, locale.value) : said(entry.state, locale.value)],
})));
/** The server has answered that nobody asked about this company yet. */
const isNew = computed(() => Boolean(earlier.data.value) && !earlier.error.value && before.value.length === 0);
/** What was asked before stands under the question once it is known: a list, or the line that there is none. */
const isTold = computed(() => earlier.data.value !== null || !['idle', 'loading'].includes(earlier.state.value));

/** Why nothing can be asked at all, in the server's sentences. Null until it has answered. */
const standing = ref(null);
/** It is known whether anything can be asked, or will not be: the question can be written. What can be asked at once may still come, and its place is kept. */
const isKnown = ref(false);
ai.status().then(({ data }) => { standing.value = data; }).catch(() => {}).finally(() => { isKnown.value = true; });
const hasOffers = ref(false);
loadCapabilities().finally(() => { hasOffers.value = true; });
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
    <PageComing v-if="begins && !isKnown" state="loading" form="lead" words :rows="[380]" />
    <section v-else-if="begins" class="ask ink" :aria-label="words('title', { name: asWritten(name) })">
      <h2 class="ask__name">{{ words('title', { name: asWritten(name) }) }}</h2>
      <p class="told">{{ words('body') }}</p>
      <!-- Why nothing can be typed is said where one would type. -->
      <AlertBanner v-if="closed" tone="warning" :title="t('assistant.notReady')" :body="standing.blockers.join(' ')" />
      <AskingTalk box-first :asking="asking" :closed="closed" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)">
        <template v-if="!hasOffers" #start>
          <div class="offers" :style="{ '--offers': OFFERS }" aria-hidden="true">
            <QuestionStreams :hues="HUES.slice(0, OFFERS)" still />
            <ul><li v-for="hue in HUES.slice(0, OFFERS)" :key="hue" :class="`hue-${hue}`"><span class="offer offer--coming" /></li></ul>
          </div>
        </template>
        <template #offers="{ offered, shut, ask }">
          <div class="offers" :style="{ '--offers': offered.length }">
            <QuestionStreams :hues="HUES.slice(0, offered.length)" :still="closed" />
            <ul>
              <li v-for="(one, at) in offered" :key="one.intent" :class="`hue-${HUES[at % HUES.length]}`"><button type="button" class="offer" :disabled="shut" @click="ask({ intent: one.intent })">{{ one.label }}</button></li>
            </ul>
          </div>
        </template>
      </AskingTalk>
      <p class="ask__foot"><OpenableLink to="/assistant" class="link">{{ words('full') }}</OpenableLink></p>
    </section>
    <TileGrid v-if="!begins || (isTold && !isNew)">
      <Tile v-if="!begins" :title="words('title', { name: asWritten(name) })" :wide="isNew ? 12 : 8">
        <template v-if="messages.length > 0" #acts><button type="button" class="link" @click="another">{{ words('start') }}</button></template>
        <AlertBanner v-if="closed" tone="warning" :title="t('assistant.notReady')" :body="standing.blockers.join(' ')" />
        <AskingTalk :asking="asking" :closed="closed" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)" />
        <template #foot><OpenableLink to="/assistant" class="link">{{ words('full') }}</OpenableLink></template>
      </Tile>

      <Tile v-if="!isNew" :title="t('legal.workspace.earlier.title')" :wide="begins ? 12 : 4">
        <ResourceState :resource="earlier" :rows="3"><div :class="{ across: begins }"><RowList :rows="before" bare /></div></ResourceState>
        <template #foot><router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></template>
      </Tile>
    </TileGrid>
    <!-- Nothing asked before is a line, and no piece of its own. -->
    <p v-if="isNew" class="told beneath">{{ t('legal.workspace.earlier.none') }} <router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></p>
  </LegalPage>
</template>

<style scoped>
.told { margin: 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.ask { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); padding: var(--space-6); border-radius: var(--corner-tile); color: var(--text); box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a); }
.ask__name { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.ask__foot { margin: 0; }
.offers ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.offer { display: block; inline-size: 100%; block-size: 100%; min-height: 56px; padding: var(--space-3) var(--space-4); border: 0; border-inline-start: 3px solid var(--hue); border-radius: var(--corner-small); background: color-mix(in srgb, var(--hue) 13%, var(--fill-b)); color: var(--text); font: inherit; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-body); text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.offer:hover:not(:disabled) { background: color-mix(in srgb, var(--hue) 26%, var(--fill-b)); }
.offer:disabled { color: var(--text-3); cursor: not-allowed; }
.offer--coming { pointer-events: none; }
.beneath { padding-inline: var(--space-5); }
.link { padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; cursor: pointer; }
.link:hover { color: var(--text); }
@media (min-width: 900px) {
    .ask__name { font-size: var(--type-6); }
    .offers { margin-block-start: calc(-1 * var(--space-3)); }
    .offers ul { grid-template-columns: repeat(var(--offers), minmax(0, 1fr)); }
    .offer { min-height: 112px; border-inline-start: 0; border-block-start: 3px solid var(--hue); border-radius: var(--corner-mark) var(--corner-mark) var(--corner-inner) var(--corner-inner); vertical-align: top; }
    .across :deep(> ul) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-6); }
}
@media (max-width: 640px) { .ask { padding: var(--space-4); } }
</style>
