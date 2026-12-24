<script setup>
/*
 * Asking about one legal entity: the questions and their answers, each with what it stands on, and
 * what the reader asked about it before.
 *
 * `?conversation=` opens one of the reader's own conversations, which is where the legal history and
 * the words of a review lead. Another entity is another conversation.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AnswerTurn from '../../components/AnswerTurn.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiTextArea from '../../components/UiTextArea.vue';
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
const id = useId();
const { entity, entityId } = useLegalEntity();

const words = (key, values) => t(`legal.workspace.ask.${key}`, values);
const name = computed(() => entity.value && (entity.value.display_name || entity.value.name));

const subject = computed(() => (entityId.value === null ? null : { kind: 'legal_entity', id: entityId.value }));
const { messages, conversation, question, sending, speaking, opening, thread, canReadAloud, offered, ask, goOn, startAgain, readAloud } = useAsking(subject, {
    answered(now) {
        address(now.id);
        earlier.load();
    },
});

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
        <div ref="thread" class="talk__turns">
          <StateBlock v-if="opening === 'loading'" state="loading" :rows="4" />
          <StateBlock v-else-if="opening === 'missing'" state="empty" :title="words('notHere')" :body="words('notHereBody')" :retryable="false" />
          <StateBlock v-else-if="opening" :state="opening" @retry="goOn(named)" />
          <div v-else-if="messages.length === 0" class="talk__start">
            <h2 class="talk__title">{{ words('title', { name: asWritten(name) }) }}</h2>
            <p class="talk__body">{{ words('body') }}</p>
          </div>
          <AnswerTurn v-for="message in messages" :key="message.id" :message="message" :speaking="speaking" :can-read-aloud="canReadAloud" @speak="readAloud" />
          <div v-if="sending" class="busy-bar" role="progressbar" :aria-label="t('ask.thinking')" />
        </div>

        <div v-if="offered.length > 0" class="talk__offered">
          <UiButton v-for="one in offered" :key="one.intent" size="sm" variant="secondary" :disabled="sending || closed" @click="ask({ intent: one.intent })">{{ one.label }}</UiButton>
        </div>
        <form class="talk__composer" @submit.prevent="ask()">
          <label class="sr-only" :for="id">{{ t('assistant.ask') }}</label>
          <UiTextArea :id="id" v-model="question" :rows="2" :placeholder="words('placeholder')" :disabled="sending || closed" @keydown.enter.exact.prevent="ask()" />
          <UiButton type="submit" :loading="sending" :disabled="closed || question.trim().length < 2">{{ t('assistant.send') }}</UiButton>
        </form>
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
.columns { display: grid; gap: 24px 32px; align-items: start; }
.talk {
    display: grid;
    gap: 14px;
    min-width: 0;
    padding: 20px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.talk__turns { display: grid; gap: 18px; min-width: 0; }
.talk__turns > * { min-width: 0; }
.talk__title { margin: 0; font-size: 18px; line-height: 1.5; font-weight: 600; }
.talk__body { margin: 6px 0 0; max-width: 44rem; font-size: 14px; line-height: 1.75; color: var(--text-muted); }
.talk__offered { display: flex; flex-wrap: wrap; gap: 8px; }
.talk__composer { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 10px; padding-block-start: 14px; border-block-start: 1px solid var(--border); }
.talk__foot { display: flex; flex-wrap: wrap; gap: 6px 20px; margin: 0; }
.talk__link { padding: 0; border: 0; background: none; font: inherit; font-size: 13.5px; line-height: 32px; color: var(--brand-ink); text-decoration: none; cursor: pointer; }
.talk__link:hover, .talk__link:focus-visible { text-decoration: underline; }
.quiet { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
@media (min-width: 1100px) {
    .columns { grid-template-columns: minmax(0, 1fr) minmax(16rem, 20rem); }
}
@media (max-width: 640px) {
    .talk { padding: 16px; }
    .talk__composer { grid-template-columns: minmax(0, 1fr); }
}
</style>
