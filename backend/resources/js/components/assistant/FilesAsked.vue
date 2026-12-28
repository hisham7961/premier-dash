<script setup>
/*
 * The files of a conversation, where a question is written: which of them the next one is about.
 *
 * Each says what happened to it in a sentence, not in a colour. A scan that could not be read says so, and says why, or its
 * reader would take the answer to cover it. Those a question is about and those that want attention are in sight; the others
 * wait behind one press. Which files are asked about is a choice, so its control is a checkbox.
 */
import { computed, ref } from 'vue';
import PageCertainty from '../PageCertainty.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { formatFacts, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    files: { type: Array, required: true },
    /** The ids of those the next question is about. */
    carried: { type: Array, required: true },
    /** How many one question may be about. */
    most: { type: Number, required: true },
});
defineEmits(['toggle', 'download', 'remove']);

const { t, tn, locale } = useI18n();
const isOpen = ref(false);

const isCarried = (id) => props.carried.includes(id);

/** The malware scan found something in it or has not looked at it yet, so it opens for nobody. */
const isShut = (file) => file.state === 'quarantined' || (file.state === 'waiting' && file.failure !== 'reading_queued');

/** What could not be read stands first, then what carries a warning, then the rest as the server gave them. */
const weight = (file) => (file.readable ? (file.warnings?.length ? 1 : 2) : 0);
const sorted = computed(() => [...props.files].sort((a, b) => weight(a) - weight(b)));
const near = computed(() => sorted.value.filter((file) => isCarried(file.id) || weight(file) < 2));
const rest = computed(() => sorted.value.length - near.value.length);
const shown = computed(() => (isOpen.value ? sorted.value : near.value));

/*
 * First-strong isolate and pop, so that `1 KB` in an Arabic line is not taken apart and lies the same way in the browser and
 * on the handset.
 */
const whole = (run) => `\u2068${run}\u2069`;

function fileSize(bytes) {
    if (!bytes) return '';
    const mb = bytes / (1024 * 1024);

    return mb >= 0.1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** What was read out of it: the shape that was got, which can be held against the file somebody sent. */
function read(file) {
    const parts = [whole(file.extension.toUpperCase())];

    if (file.sheets) parts.push(tn('assistant.fileSheets', file.sheets, { n: file.sheets }));
    if (file.pages) parts.push(tn('assistant.filePages', file.pages, { n: file.pages }));
    if (file.rows) parts.push(tn('assistant.fileRows', file.rows, { n: file.rows }));

    parts.push(whole(fileSize(file.bytes)));

    if (file.truncated) parts.push(t('assistant.fileTruncated'));

    return formatFacts(parts, locale.value);
}
const called = (file) => file.name ?? t('assistant.fileNameWithheld');
</script>

<template>
  <section class="files" :aria-label="t('assistant.filesTitle')">
    <ul v-if="shown.length > 0" class="files__list">
      <li v-for="file in shown" :key="file.id" class="file">
        <!-- The buttons stand outside the label: one inside it would tick the box when it is pressed. -->
        <label class="file__pick" :class="{ 'file__pick--shut': !file.readable }">
          <input type="checkbox" :checked="isCarried(file.id)" :disabled="!file.readable" @change="$emit('toggle', file)" />
          <span class="file__said">
            <span class="file__name" dir="auto">{{ called(file) }}</span>
            <span class="file__meta">{{ read(file) }}</span>
          </span>
        </label>
        <span v-if="file.state !== 'withheld'" class="file__acts">
          <button v-if="!isShut(file)" type="button" class="file__act" :title="t('assistant.fileDownload')" @click="$emit('download', file)"><UiIcon name="exports" :size="18" /><span class="sr-only">{{ t('assistant.fileDownload') }}: {{ called(file) }}</span></button>
          <button type="button" class="file__act" :title="t('assistant.fileRemove')" @click="$emit('remove', file)"><UiIcon name="bin" :size="18" /><span class="sr-only">{{ t('assistant.fileRemove') }}: {{ called(file) }}</span></button>
        </span>
        <!-- A sentence only where there is something to say: a file that was read says so by being there to tick. -->
        <div v-if="!file.readable || file.recognition || file.warnings?.length" class="file__more">
          <p v-if="!file.readable || file.recognition">{{ file.detail }}</p>
          <p v-for="(warning, i) in file.warnings" :key="i" class="file__warning"><UiIcon name="alert" :size="14" />{{ warning }}</p>
          <PageCertainty v-if="file.recognition" :recognition="file.recognition" />
        </div>
      </li>
    </ul>
    <div class="files__foot">
      <UiButton v-if="rest > 0 || isOpen" variant="ghost" size="sm" :aria-expanded="isOpen" @click="isOpen = !isOpen">
        <UiIcon name="attach" :size="16" />{{ isOpen ? t('legal.compliance.showFewer') : tn('assistant.filesMore', rest, { n: formatNumber(rest, { locale }) }) }}
      </UiButton>
      <p v-if="isOpen || near.length > 0" class="files__hint">{{ t('assistant.filesHint', { n: most }) }}</p>
    </div>
  </section>
</template>

<style scoped>
.files { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.files__list { display: grid; gap: var(--space-1); width: 100%; max-height: 40vh; margin: 0; padding: 0; overflow-y: auto; list-style: none; }
.files__foot { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); }
.files__hint { margin: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.file { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-3); min-width: 0; }
.file__pick { display: flex; align-items: center; gap: var(--space-3); min-width: 0; min-height: 44px; cursor: pointer; }
.file__pick--shut { cursor: not-allowed; }
.file__pick input { flex: none; }
.file__said { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-width: 0; }
.file__name { min-width: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
.file__meta { color: var(--text-3); font-size: var(--type-0); font-variant-numeric: tabular-nums; }
.file__acts { display: flex; }
.file__act { display: grid; place-items: center; width: 40px; height: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-3); cursor: pointer; }
.file__act:hover { background: var(--control); color: var(--text); }
.file__more { grid-column: 1 / -1; display: grid; gap: var(--space-1); padding-block-end: var(--space-2); color: var(--text-2); font-size: var(--type-0); line-height: var(--leading-body); }
.file__more p { margin: 0; }
.file__warning { display: flex; align-items: baseline; gap: var(--space-2); color: var(--watch); }
.file__warning svg { flex: none; }
</style>
