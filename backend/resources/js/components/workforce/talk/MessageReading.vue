<script setup>
/*
 * One message read beside its list: the face of whoever wrote it, its words large, the piece of work it is about and the answer to it, on one ink piece; what
 * was written before it and after it stands under that. It counts as read only once somebody opened it, and not because it lies first.
 */
import { computed, watch } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MessageWhole from './MessageWhole.vue';
import OpenableName from '../../OpenableName.vue';
import RecordState from '../../legal/RecordState.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWriting } from '../../../composables/useTalk.js';

const props = defineProps({
    id: { type: Number, required: true },
    /** Somebody opened it. */
    isOpened: { type: Boolean, default: false },
});
/** `known`: the message itself, once it is there, for a list that does not hold it. */
const emit = defineEmits(['read', 'known']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const office = useWorkforceApi();
const record = useWorkforceResource((ask) => ask(`/messages/${props.id}`));
const thread = computed(() => record.data.value?.data.thread ?? []);
const may = computed(() => record.data.value?.data.may ?? []);
const about = computed(() => thread.value[0]?.about ?? null);
const name = computed(() => (about.value ? inLocale(about.value, 'title', locale.value) : null));
const last = computed(() => thread.value.at(-1) ?? null);
watch(thread, (all) => { const one = all.find(({ id }) => id === props.id); if (one) emit('known', one); }, { immediate: true });

const read = new Set();
watch([thread, () => props.isOpened], () => props.isOpened && thread.value.filter((one) => one.in_your_inbox && one.in_your_inbox.read_at === null && !read.has(one.id)).forEach((one) => {
    read.add(one.id);
    // One that was not marked stays unread, and is marked when it is opened again.
    office.post(`/messages/${one.id}/read`, {}).then(() => emit('read'), () => read.delete(one.id));
}), { immediate: true });

const dialog = useDialog(() => record.load());
const write = useWriting();
/** To whoever wrote last, if that was a person. An AI employee answers by its work and reads no letters. */
const answer = () => dialog.ask(write({ about: { ...about.value, name: name.value }, answers: last.value.id, to: last.value.told === null && last.value.from?.being === 'human' ? last.value.from.id : null, may: may.value }));
</script>

<template>
  <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
    <Tile rank="lead" class="reading" :title="word(`subject.${about.kind}`)">
      <p v-if="name" class="reading__about"><OpenableName :to="about.to ?? null"><bdi>{{ name }}</bdi></OpenableName></p>
      <ol class="reading__thread"><MessageWhole v-for="one in thread" :key="one.id" :message="one" faced /></ol>
      <p v-if="may.includes('write')" class="reading__acts"><UiButton variant="primary" :loading="dialog.opening.value !== null" @click="answer">{{ word('answer') }}</UiButton></p>
    </Tile>
  </RecordState>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.reading { min-block-size: 100%; }
.reading p { margin: 0; }
.reading__about { font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.reading__thread { margin: 0; padding: 0; list-style: none; }
.reading__thread :deep(.whole__words) { max-inline-size: 30ch; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); }
</style>
