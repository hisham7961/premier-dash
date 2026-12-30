<script setup>
/*
 * Asking about one legal entity: the questions and their answers, each with what it stands on, and
 * what the reader asked about it before.
 *
 * `?conversation=` opens one of the reader's own conversations, which is where the legal history and
 * the words of a review lead. Another entity is another conversation.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AskingTalk from '../../components/AskingTalk.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { ai, legalWorkspace as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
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
const { messages, conversation, goOn, startAgain } = asking;

const earlier = useEntityResource((asked, signal) => api.history(asked, { kinds: ['consultation'], per_page: 8 }, signal));
const before = computed(() => (earlier.data.value?.data ?? []).map((entry) => ({
    key: entry.key,
    name: said(entry.title, locale.value) ?? said(entry.what, locale.value),
    to: entry.href,
    about: [formatDate(entry.on, locale.value), entry.withheld ? said(entry.note, locale.value) : said(entry.state, locale.value)],
})));
/** The server has answered that nobody asked about this company yet. */
const isNew = computed(() => Boolean(earlier.data.value) && !earlier.error.value && before.value.length === 0);

/** Why nothing can be asked at all, in the server's sentences. Null until it has answered. */
const standing = ref(null);
ai.status().then(({ data }) => { standing.value = data; }, () => {});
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
    <AlertBanner v-if="closed" tone="warning" :title="t('assistant.notReady')" :body="standing.blockers.join(' ')" />

    <TileGrid>
      <Tile :title="words('title', { name: asWritten(name) })" :wide="isNew ? 12 : 8">
        <template v-if="messages.length > 0" #acts><button type="button" class="link" @click="another">{{ words('start') }}</button></template>
        <AskingTalk :asking="asking" :closed="closed" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)">
          <template #start><p class="told">{{ words('body') }}</p></template>
        </AskingTalk>
        <template #foot><OpenableLink to="/assistant" class="link">{{ words('full') }}</OpenableLink></template>
      </Tile>

      <Tile v-if="!isNew" :title="t('legal.workspace.earlier.title')" :wide="4">
        <ResourceState :resource="earlier" :rows="3"><RowList :rows="before" bare /></ResourceState>
        <template #foot><router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></template>
      </Tile>
    </TileGrid>
    <!-- Nothing asked before is a line, and no piece of its own. -->
    <p v-if="isNew" class="told beneath">{{ t('legal.workspace.earlier.none') }} <router-link to="/legal/workspace/history" class="link">{{ t('legal.workspace.earlier.all') }}</router-link></p>
  </LegalPage>
</template>

<style scoped>
.told { margin: 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.beneath { padding-inline: var(--space-5); }
.link { padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; cursor: pointer; }
.link:hover { color: var(--text); }
</style>
