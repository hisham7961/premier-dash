<script setup>
/*
 * What was written about one thing, on the page of that thing: `<MessagesAbout :about="{ kind: 'order', id: 4, name }" />`.
 * A region that asks by itself, with writing from here. It holds what its reader may open and says nothing of the rest.
 */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MessageRow from '../talk/MessageRow.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWriting } from '../../../composables/useTalk.js';

const props = defineProps({
    /** `{ kind: 'order'|'project'|'department'|'meeting', id, name }`; `name` is what the page is called. */
    about: { type: Object, required: true },
    /** Who a message begins with, `d12` or `u7`. */
    to: { type: String, default: null },
});

const { t, tn } = useI18n();
const MOST = 5;
const read = useWorkforceResource((ask) => ask('/messages', { box: 'all', [props.about.kind]: props.about.id, per_page: MOST }), { also: () => [props.about.kind, props.about.id] });
const answer = computed(() => read.data.value);
const more = computed(() => Math.max(0, (answer.value?.meta.total ?? 0) - MOST));
const dialog = useDialog(() => read.load());
const write = useWriting();
</script>

<template>
  <WorkforceRegion :title="t('workforce.talk.aboutThis.title')" :resource="read" :rows="2" :is-empty="() => (answer?.data.length ?? 0) === 0" :empty="t('workforce.talk.aboutThis.none')">
    <template #actions><UiButton v-if="answer?.meta.may?.includes('write')" size="sm" :loading="dialog.opening.value !== null" @click="dialog.ask(write({ about, to, may: answer.meta.may }))">{{ t('workforce.talk.write.open') }}</UiButton></template>
    <ul class="about"><MessageRow v-for="one in answer.data" :key="one.id" :message="one" own /></ul>
    <p v-if="more > 0 && about.kind !== 'department'" class="about__more"><OpenableLink :to="`/workforce/messages?box=all&${about.kind}=${about.id}`">{{ isolateFigures(tn('workforce.talk.aboutThis.more', more)) }}</OpenableLink></p>
  </WorkforceRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.about { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.about__more { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.about__more a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 640px) { .about { padding-inline: var(--space-4); } }
</style>
