<script setup>
/* One message with everything that was answered to it, under what it is about. Opening it is what reads it. */
import { computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MessageWhole from '../../../components/workforce/talk/MessageWhole.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWriting } from '../../../composables/useTalk.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const id = Number(useRoute().params.message);
const office = useWorkforceApi();
const record = useWorkforceResource((ask) => ask(`/messages/${id}`));
const thread = computed(() => record.data.value?.data.thread ?? []);
const may = computed(() => record.data.value?.data.may ?? []);
const about = computed(() => thread.value[0]?.about ?? null);
const name = computed(() => (about.value ? inLocale(about.value, 'title', locale.value) : null));
const last = computed(() => thread.value.at(-1) ?? null);

const read = new Set();
watch(thread, (all) => all.filter((one) => one.in_your_inbox && one.in_your_inbox.read_at === null && !read.has(one.id)).forEach((one) => {
    read.add(one.id);
    // One that was not marked stays unread, and is marked when it is opened again.
    office.post(`/messages/${one.id}/read`, {}).catch(() => read.delete(one.id));
}));

const dialog = useDialog(() => record.load());
const write = useWriting();
/** To whoever wrote last, if that was a person. An AI employee answers by its work and reads no letters. */
const answer = () => dialog.ask(write({ about: { ...about.value, name: name.value }, answers: last.value.id, to: last.value.told === null && last.value.from?.being === 'human' ? last.value.from.id : null, may: may.value }));
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.message')">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <p class="subject"><span>{{ word(`subject.${about.kind}`) }}</span><strong><OpenableName :to="about.to ?? null"><bdi>{{ name ?? word(`closedAbout.${about.kind}`) }}</bdi></OpenableName></strong></p>
      <WorkforceRegion quiet :title="word('thread')">
        <ol class="thread"><MessageWhole v-for="one in thread" :key="one.id" :message="one" /></ol>
      </WorkforceRegion>
      <p v-if="may.includes('write')" class="acts"><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="answer">{{ word('answer') }}</UiButton></p>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.subject { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-3); line-height: var(--leading-body); overflow-wrap: anywhere; }
.subject span { font-size: var(--type-1); color: var(--text-muted); }
.subject strong { font-weight: 500; }
.thread { margin: 0; padding: var(--space-1) var(--space-5); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.acts { margin: 0; }
@media (max-width: 640px) { .thread { padding-inline: var(--space-4); } }
</style>
