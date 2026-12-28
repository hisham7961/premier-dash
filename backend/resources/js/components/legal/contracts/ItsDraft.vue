<script setup>
/*
 * How far the writing of a contract has come, on its entry in the register.
 *
 * A contract that was signed before it was entered has nothing to say here, and the section is not
 * drawn for it.
 */
import { computed } from 'vue';
import LegalDialog from '../LegalDialog.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { contractTexts as api } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { toneOf } from '../../../lib/contractTexts.js';
import { useContractBeginning } from '../../../composables/useContractBeginning.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The contract's entry. */
    record: { type: Object, required: true },
    entity: { type: Number, required: true },
});

const { t, tn, locale } = useI18n();
const { dialog, draft } = useContractBeginning();
const list = useResource((signal) => api.list(props.entity, { kind: 'draft', record_id: props.record.id, include_ended: 1 }, signal), { immediate: true });

const drafts = computed(() => (list.data.value?.data ?? []).map((row) => ({
    key: row.id,
    name: titleOf(row, locale.value) ?? t('legal.document.nameWithheld'),
    to: { name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } },
    about: [
        t('legal.contractText.versionBy', { n: formatNumber(row.version, { locale: locale.value }), who: row.by_the_officer ? t('legal.officer.mark.itself') : named(row.written_by), when: formatDateTime(row.written_at, locale.value) }),
        row.open_places > 0 && !['signed', 'put_aside'].includes(row.state) && tn('legal.contractText.openCount', row.open_places),
    ],
    state: inLocale(row.state_label, 'name', locale.value),
    tone: toneOf(row),
})));

/** The server lists what can still be drafted, for whoever may write one, and which have a draft already. */
const mayBegin = computed(() => !props.record.document
    && (list.data.value?.meta.begin?.contracts ?? []).some(({ id, draft_id: begun }) => id === props.record.id && begun === null));
</script>

<template>
  <PageSection v-if="drafts.length > 0 || mayBegin" :title="t('legal.contractText.itsDraft')">
    <template v-if="mayBegin" #actions>
      <UiButton size="sm" :loading="dialog.opening.value !== null" @click="draft(entity, { record: record.id })">{{ t('legal.contractText.begin.draft') }}</UiButton>
    </template>
    <RowList v-if="drafts.length > 0" :rows="drafts" />
    <p v-else class="quiet">{{ t('legal.contractText.noDraft') }}</p>
    <LegalDialog :dialog="dialog" />
  </PageSection>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
