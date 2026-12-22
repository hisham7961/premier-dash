<script setup>
/*
 * Writing an answer: its paragraphs in order, in both languages, and what each statement rests on.
 *
 * It saves a version and overwrites none. If somebody saved another meanwhile the server says so,
 * and what was typed here stays on screen.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import RefusalNote from '../RefusalNote.vue';
import SourceDialog from './SourceDialog.vue';
import SourceList from './SourceList.vue';
import TwoLanguages from '../TwoLanguages.vue';
import UiButton from '../../UiButton.vue';
import UiSelect from '../../UiSelect.vue';
import { blank, gapText, isChanged, moved, openedForWriting, writtenOut } from '../../../lib/letterWriting.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { useLetterActs } from './useLetterActs.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['close', 'changed']);

const { t, locale } = useI18n();
const { busy, refusals, act, here } = useLetterActs(props, emit);

const opened = openedForWriting(props.letter.draft);
const paragraphs = ref(openedForWriting(props.letter.draft));
/** The version these words started from, which is what a later save is checked against. */
const basedOn = props.letter.draft?.version ?? 0;

const changed = computed(() => isChanged(opened, paragraphs.value));
const sources = useResource((signal) => api.letterSources(...here(), signal), { immediate: true });
const kinds = computed(() => ['statement', 'wording'].map((kind) => ({ value: kind, label: t(`legal.letter.write.${kind}`) })));

const nth = (at) => t('legal.letter.write.kind', { n: formatNumber(at + 1, { locale: locale.value }) });
const list = ref(null);

async function add() {
    paragraphs.value = [...paragraphs.value, blank()];
    await nextTick();
    list.value?.lastElementChild?.querySelector?.('textarea')?.focus();
}
const remove = (at) => { paragraphs.value = paragraphs.value.filter((_, index) => index !== at); };
const shift = (at, by) => { paragraphs.value = moved(paragraphs.value, at, by); };

const citing = ref(null);
function cite(source) {
    paragraphs.value[citing.value].rests_on.push(source);
    citing.value = null;
}

const save = () => act('drafts', { based_on_version: basedOn, paragraphs: writtenOut(paragraphs.value) });

/* Leaving by a link or by closing the window loses what was typed, so both ask first. */
const mayLeave = () => !changed.value || busy.value || window.confirm(t('legal.letter.write.leave'));
const hold = (event) => { if (changed.value) event.preventDefault(); };
onBeforeRouteLeave(() => mayLeave());
onMounted(() => window.addEventListener('beforeunload', hold));
onBeforeUnmount(() => window.removeEventListener('beforeunload', hold));

function leave() {
    if (mayLeave()) emit('close');
}
</script>

<template>
  <form class="writing" @submit.prevent>
    <ol ref="list" class="writing__all">
      <li v-for="(paragraph, at) in paragraphs" :key="paragraph.key" class="one">
        <div class="one__head">
          <h3>{{ isolateFigures(nth(at)) }}</h3>
          <UiSelect
            v-if="paragraph.kind !== 'gap'"
            v-model="paragraph.kind"
            class="one__kind"
            :options="kinds"
            :aria-label="`${nth(at)}: ${t('legal.letter.write.type')}`"
          />
          <div class="one__acts">
            <UiButton size="sm" variant="ghost" :disabled="at === 0" @click="shift(at, -1)">{{ t('legal.letter.write.up') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="at === paragraphs.length - 1" @click="shift(at, 1)">{{ t('legal.letter.write.down') }}</UiButton>
            <UiButton size="sm" variant="ghost" :disabled="paragraphs.length === 1" :aria-label="`${t('legal.letter.write.remove')}: ${nth(at)}`" @click="remove(at)">{{ t('legal.letter.write.remove') }}</UiButton>
          </div>
        </div>
        <p v-if="paragraph.kind === 'gap'" class="one__gap">{{ gapText(paragraph, { t, locale }) }}</p>
        <TwoLanguages v-model:english="paragraph.text" v-model:arabic="paragraph.text_ar" :label="t('legal.letter.write.words')" long :required="false" />

        <div v-if="paragraph.kind !== 'wording'" class="one__basis">
          <SourceList v-if="paragraph.rests_on.length > 0" :sources="paragraph.rests_on" :entity="letter.legal_entity_id">
            <template #acts="{ at: source }">
              <UiButton size="sm" variant="ghost" @click="paragraph.rests_on.splice(source, 1)">{{ t('legal.letter.write.removeSource') }}</UiButton>
            </template>
          </SourceList>
          <UiButton size="sm" variant="secondary" @click="citing = at">{{ t('legal.letter.write.addSource') }}</UiButton>
        </div>
      </li>
    </ol>

    <UiButton size="sm" variant="secondary" @click="add">{{ t('legal.letter.write.add') }}</UiButton>

    <RefusalNote :reasons="refusals" />
    <div class="writing__foot">
      <p v-if="changed">{{ t('legal.letter.write.unsaved') }}</p>
      <UiButton variant="secondary" @click="leave">{{ t('legal.letter.write.discard') }}</UiButton>
      <UiButton type="submit" variant="primary" :loading="busy" :disabled="!changed" @click.prevent="save">{{ t('legal.letter.write.save') }}</UiButton>
    </div>
  </form>

  <SourceDialog :open="citing !== null" :sources="sources" :entity="letter.legal_entity_id" @close="citing = null" @chosen="cite" />
</template>

<style scoped>
.writing { display: grid; justify-items: start; gap: 14px; }
.writing__all { display: grid; gap: 14px; width: 100%; margin: 0; padding: 0; list-style: none; }
.one {
    display: grid;
    gap: 12px;
    padding: 14px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.one__head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; }
.one__head h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--text); }
.one__kind { width: auto; min-width: 11rem; }
.one__acts { display: flex; flex-wrap: wrap; margin-inline: auto -11px; }
.one__gap { margin: 0; font-size: 14px; line-height: 1.7; color: var(--warning-text); }
.one__basis { display: grid; justify-items: start; gap: 8px; }
.one__basis > :first-child:not(:last-child) { width: 100%; }
/* It stays in reach while a long letter is being written. */
.writing__foot {
    position: sticky;
    inset-block-end: 0;
    z-index: 2;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    width: 100%;
    padding-block: 12px;
    background: var(--bg);
    border-block-start: 1px solid var(--border);
}
.writing__foot p { flex: 1 1 12rem; margin: 0; font-size: 13.5px; color: var(--text-muted); }
</style>
