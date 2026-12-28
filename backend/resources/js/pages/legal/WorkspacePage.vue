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
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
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

    <div class="columns">
      <section class="talk">
        <AskingTalk :asking="asking" :closed="closed" :placeholder="words('placeholder')" :gone="{ title: words('notHere'), body: words('notHereBody') }" @again="goOn(named)">
          <template #start>
            <div>
              <h2 class="talk__title">{{ words('title', { name: asWritten(name) }) }}</h2>
              <p class="talk__body">{{ words('body') }}</p>
            </div>
          </template>
        </AskingTalk>
        <p class="talk__foot">
          <button v-if="messages.length > 0" type="button" class="talk__link" @click="another">{{ words('start') }}</button>
          <OpenableLink to="/assistant" class="talk__link">{{ words('full') }}</OpenableLink>
        </p>
      </section>

      <PageSection :title="t('legal.workspace.earlier.title')">
        <ResourceState :resource="earlier" :rows="3">
          <RowList v-if="before.length > 0" :rows="before" />
          <p v-else class="quiet">{{ t('legal.workspace.earlier.none') }}</p>
        </ResourceState>
        <p class="talk__foot"><router-link to="/legal/workspace/history" class="talk__link">{{ t('legal.workspace.earlier.all') }}</router-link></p>
      </PageSection>
    </div>
  </LegalPage>
</template>

<style scoped>
.columns { display: grid; gap: var(--space-5) var(--space-6); align-items: start; }
.talk {
    display: grid;
    gap: var(--space-3);
    min-width: 0;
    padding: var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.talk__title { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; }
.talk__body { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.talk__foot { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: 0; }
.talk__link { padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-read); color: var(--brand-ink); text-decoration-line: underline; cursor: pointer; }
.talk__link:hover, .talk__link:focus-visible { text-decoration: underline; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 1100px) {
    .columns { grid-template-columns: minmax(0, 1fr) minmax(16rem, 20rem); }
}
@media (max-width: 640px) {
    .talk { padding: var(--space-4); }
}
</style>
