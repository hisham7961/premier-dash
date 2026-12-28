<script setup>
/*
 * Every paper kept with a letter, what each one is there for, and taking a copy of it.
 *
 * A copy is asked for through the letter, so whoever may no longer read the letter may no longer
 * have its papers either. Somebody from outside is given theirs on their own pages.
 */
import { ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { fileKey, titleOf } from '../../../lib/legalWords.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { saveResponse } from '../../../lib/download.js';
import { useAct } from '../../../composables/useAct.js';
import { useCopies } from '../../../composables/useCopies.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const { fileOf } = useCopies();

const purpose = (paper) => paper.held_as.map((as) => t(`legal.letter.evidence.as.${as}`)).join(locale.value === 'ar' ? '، ' : ', ');
/** A file nobody could read is said to be so here, because its words will be missing everywhere else. */
const unread = (paper) => ['empty', 'no_text_layer', 'unreadable_text', 'unsupported', 'too_large', 'failed', 'waiting', 'quarantined', 'removed'].includes(fileKey(paper));
/** Its day has passed, and only a letter somebody still has to finish with keeps it. */
const kept = (paper) => paper.removal_waits_for === 'letter';

const taking = ref(null);
function take(paper) {
    taking.value = paper.id;

    const { id, legal_entity_id: entity } = props.letter;

    return run(async () => {
        await saveResponse(await fileOf(entity, paper.id, () => api.downloadEvidence(entity, id, paper.id)), paper.original_name ?? `document-${paper.id}`);
    });
}
</script>

<template>
  <PageSection :title="t('legal.letter.evidence.title')" :subtitle="letter.evidence.some(kept) ? t('legal.letter.evidence.kept') : null">
    <p v-if="letter.evidence.length === 0" class="none">{{ t('legal.letter.evidence.none') }}</p>
    <ul v-else class="papers">
      <li v-for="paper in letter.evidence" :key="paper.id">
        <div class="papers__what">
          <OpenableName :to="{ name: 'legal.document', params: { document: paper.id }, query: { entity: letter.legal_entity_id } }">
            <bdi v-if="titleOf(paper, locale)">{{ titleOf(paper, locale) }}</bdi>
            <template v-else>{{ t('legal.document.nameWithheld') }}</template>
          </OpenableName>
          <p>{{ purpose(paper) }}</p>
          <p v-if="unread(paper)" :class="{ papers__unread: fileKey(paper) !== 'removed' }">{{ t(`legal.document.file.${fileKey(paper)}`) }}</p>
          <p v-if="kept(paper)">{{ isolateFigures(t('legal.letter.evidence.ended', { date: formatDate(paper.retain_until, locale) })) }}</p>
          <RefusalNote v-if="taking === paper.id" :reasons="refusals" />
        </div>
        <UiButton v-if="paper.may_download" size="sm" variant="ghost" :loading="busy && taking === paper.id" @click="take(paper)">{{ t('legal.document.download') }}</UiButton>
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.papers { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.papers li { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-2); padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.papers li:last-child { border-block-end: 0; }
.papers li > .btn { margin-block: calc(-1 * var(--space-1)); margin-inline-end: calc(-1 * var(--space-3)); }
.papers__what { min-width: 0; }
.papers a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.papers p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.papers .papers__unread { color: var(--warning-text); }
</style>
