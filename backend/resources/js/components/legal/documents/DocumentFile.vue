<script setup>
/*
 * The file itself: what became of it, whether it was scanned, and how a reader can tell that the
 * copy they were handed is the one that was filed.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FactList from '../FactList.vue';
import PageCertainty from '../../PageCertainty.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolate, isolateFigures } from '../../figureText.js';
import { sizeOf } from '../../../lib/documentUpload.js';
import { isShut, titleOf } from '../../../lib/legalWords.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, act, mayFile } = useDocumentActs(props, emit);

const reading = computed(() => props.document.readings[0] ?? null);
/** Something looked for words in it and proposes what it found. The words of a draft were there before its paper. */
const wasRead = computed(() => !props.document.drafted_as);
/** What the malware scan said. A file it holds is what the note at the top of the page is about. */
const scanned = computed(() => (isShut(props.document) ? null : props.document.file.scan?.sentence ?? null));
const facts = computed(() => {
    const paper = props.document;
    const { unit, n } = sizeOf(paper.bytes ?? 0);

    return [
        { key: 'name', label: t('legal.document.about.name'), value: paper.masked ? t('legal.document.file.withheld') : paper.original_name },
        { key: 'size', label: t('legal.document.about.size'), value: paper.bytes ? t(unit, { n: formatNumber(n, { locale: locale.value, decimals: Number.isInteger(n) ? 0 : 1 }) }) : null },
        { key: 'pages', label: t('legal.document.about.pages'), value: reading.value?.pages ? formatNumber(reading.value.pages, { locale: locale.value }) : null },
        wasRead.value && {
            key: 'reader', label: t('legal.document.about.readBy'), sentence: true,
            value: reading.value?.reader && t('legal.document.about.reader', {
                name: isolate(reading.value.recogniser ?? reading.value.reader),
                version: reading.value.recogniser_version ?? reading.value.reader_version ?? '',
            }),
        },
        wasRead.value && { key: 'read', label: t('legal.document.about.readAt'), value: reading.value ? formatDate(reading.value.read_at, locale.value) : null },
        // A file that was removed is not stored in any way.
        paper.encrypted_at_rest !== null && { key: 'storage', label: t('legal.document.about.storage'), value: t(paper.encrypted_at_rest ? 'legal.document.about.sealed' : 'legal.document.about.unsealed') },
        { key: 'sha256', label: t('legal.document.about.fingerprint', { name: isolate('SHA-256') }), value: paper.sha256, mono: true },
    ].filter(Boolean);
});
</script>

<template>
  <PageSection :title="t('legal.document.about.title')">
    <p v-if="!document.file" class="line">{{ t('legal.document.about.none') }}</p>
    <template v-else>
      <!-- Words that came out of a picture are announced at the top of the page. -->
      <template v-if="wasRead && document.file.readable">
        <p v-if="!document.file.recognition" class="line">{{ document.file.sentence }}</p>
        <p v-if="document.values.length === 0" class="line">{{ t('legal.document.values.none') }}</p>
      </template>
      <p v-for="remark in document.file.remarks" :key="remark" class="line">{{ isolateFigures(remark) }}</p>
      <p v-if="scanned" class="line">{{ scanned }}</p>
      <FactList :facts="facts" />
      <PageCertainty v-if="document.file.recognition" :recognition="document.file.recognition" />
      <div v-if="document.same_file_as.length > 0" class="same">
        <p class="line">{{ t('legal.document.about.same') }}</p>
        <OpenableName
          v-for="other in document.same_file_as"
          :key="other.id"
          :to="{ name: 'legal.document', params: { document: other.id }, query: { entity: document.legal_entity_id } }"
        ><bdi>{{ titleOf(other, locale) ?? t('legal.document.nameWithheld') }}</bdi></OpenableName>
      </div>
      <UiButton v-if="mayFile && document.bytes_available && !isShut(document) && document.file.state !== 'waiting' && wasRead" class="again" size="sm" variant="ghost" :loading="busy" @click="act('readings')">{{ t('legal.document.about.again') }}</UiButton>
      <RefusalNote :reasons="refusals" />
    </template>
  </PageSection>
</template>

<style scoped>
.line { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.same { display: grid; justify-items: start; gap: var(--space-1); margin-block-start: var(--space-2); font-size: var(--type-1); }
.same a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.again { margin-block-start: var(--space-2); margin-inline-start: calc(-1 * var(--space-3)); }
</style>
