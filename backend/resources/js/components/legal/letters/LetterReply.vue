<script setup>
/*
 * Our answer: its words in either language, what each statement rests on, and its earlier versions.
 *
 * Every save is a version of its own. An older one is read here and never edited.
 */
import { computed, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import OpenableName from '../../OpenableName.vue';
import Paper from '../Paper.vue';
import ReplyComposer from './ReplyComposer.vue';
import ReplyWords from './ReplyWords.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { useLetterActs } from './useLetterActs.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);
/** Whether the writing is open. The page's first button opens it too. */
const writing = defineModel('writing', { type: Boolean, default: false });

const { t, tn, locale } = useI18n();
const { here, mayFile } = useLetterActs(props, emit);

const language = ref(locale.value === 'ar' ? 'ar' : 'en');
const languages = computed(() => [{ value: 'ar', label: t('legal.letter.reply.arabic') }, { value: 'en', label: t('legal.letter.reply.english') }]);

const latest = computed(() => props.letter.draft);
const older = ref(null);
const version = useResource((signal) => api.letterDraft(...here(), older.value, signal));
const shown = computed(() => (older.value === null ? latest.value : (version.isReady.value && version.data.value?.data) || null));

function read(one) {
    older.value = one === latest.value.version ? null : one;
    if (older.value !== null) version.load();
}
/* A version saved by an act is the one to read next. */
watch(() => latest.value?.version, () => { older.value = null; });

const number = (value) => formatNumber(value, { locale: locale.value });
const versionName = (one) => t('legal.letter.reply.version', { n: number(one.version), who: one.by_the_officer ? t('legal.officer.mark.itself') : named(one.author), when: formatDate(one.authored_at, locale.value) });
const state = computed(() => [
    shown.value.gaps > 0 && tn('legal.letter.reply.gaps', shown.value.gaps),
    shown.value.unsupported > 0 && tn('legal.letter.reply.unsupported', shown.value.unsupported),
].filter(Boolean));

const mayWrite = computed(() => mayFile.value && !props.letter.masked && props.letter.state === 'internal_draft');
const enclosures = computed(() => props.letter.enclosures);

function saved(letter) {
    writing.value = false;
    emit('changed', letter);
}
</script>

<template>
  <Paper :title="t(letter.replies_to_id === null ? 'legal.letter.reply.titleOwn' : 'legal.letter.reply.title')" :subtitle="letter.state === 'internal_draft' ? t('legal.letter.reply.notAdvice') : null">
    <template #actions>
      <div v-if="!writing" class="acts">
        <SegmentedTabs v-if="latest && !latest.masked" v-model="language" :options="languages" :aria-label="t('legal.letter.reply.language')" />
        <UiButton v-if="mayWrite" size="sm" variant="secondary" @click="writing = true">{{ t('legal.letter.write.open') }}</UiButton>
      </div>
    </template>

    <ReplyComposer v-if="writing" :letter="letter" @close="writing = false" @changed="saved" />

    <template v-else>
      <p v-if="!latest" class="none">{{ t(letter.legal_document_id ? 'legal.letter.approval.noWords' : 'legal.letter.reply.empty') }}</p>
      <p v-else-if="latest.masked" class="none">{{ t('legal.letter.reply.withheld') }}</p>
      <template v-else>
        <AlertBanner v-if="older !== null" tone="info" :title="isolateFigures(t('legal.letter.reply.readOnly', { n: number(older), latest: number(latest.version) }))">
          <template #actions><UiButton size="sm" variant="ghost" @click="read(latest.version)">{{ t('legal.letter.reply.latest') }}</UiButton></template>
        </AlertBanner>
        <ResourceState v-if="!shown" :resource="version" :rows="4" />
        <template v-else>
          <div class="about">
            <p>{{ isolateFigures(versionName(shown)) }}</p>
            <p v-for="line in state" :key="line" class="about__open">{{ isolateFigures(line) }}</p>
            <p v-if="state.length === 0">{{ t('legal.letter.reply.sound') }}</p>
          </div>
          <ReplyWords :paragraphs="shown.paragraphs" :entity="letter.legal_entity_id" :language="language" />
        </template>
      </template>

      <div class="with">
        <h3>{{ t('legal.letter.approval.enclosures') }}</h3>
        <p v-if="enclosures.length === 0">{{ t('legal.letter.approval.noEnclosures') }}</p>
        <ul v-else>
          <li v-for="paper in enclosures" :key="paper.id">
            <OpenableName :to="{ name: 'legal.document', params: { document: paper.id }, query: { entity: letter.legal_entity_id } }">{{ isolateFigures(t('legal.letter.approval.enclosureNamed', {
              title: named(titleOf(paper, locale) ?? t('legal.document.nameWithheld')), version: number(paper.version),
            })) }}</OpenableName>
          </li>
        </ul>
        <p v-if="letter.enclosures_not_read > 0" class="with__unread">{{ isolateFigures(tn('legal.letter.approval.enclosuresNotRead', letter.enclosures_not_read)) }}</p>
      </div>

      <details v-if="latest && latest.versions.length > 1" class="older">
        <summary>{{ t('legal.letter.reply.older') }}</summary>
        <ul>
          <li v-for="one in latest.versions.slice(1)" :key="one.version">
            <p>{{ isolateFigures(versionName(one)) }}</p>
            <UiButton v-if="!latest.masked" size="sm" variant="ghost" :disabled="older === one.version" @click="read(one.version)">{{ t('legal.letter.reply.loadOlder') }}</UiButton>
          </li>
        </ul>
      </details>
    </template>
  </Paper>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin-block-end: var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.about p { margin: 0; }
.about__open { font-weight: var(--weight-word); color: var(--warning-text); }
.with { margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.with h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-muted); }
.with p { margin: 0; }
.with .with__unread { margin-block-start: var(--space-1); max-width: 46rem; color: var(--warning-text); }
.with ul, .older ul { margin: 0; padding: 0; list-style: none; }
.with a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.older { margin-block-start: var(--space-3); font-size: var(--type-1); }
.older summary { padding-block: var(--space-1); font-weight: var(--weight-word); color: var(--text-muted); cursor: pointer; }
.older summary:hover { color: var(--text); }
.older li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding-block: var(--space-1); }
.older p { margin: 0; color: var(--text-muted); }
</style>
