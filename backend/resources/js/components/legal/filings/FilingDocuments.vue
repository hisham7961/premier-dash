<script setup>
/*
 * Every document made from one filing, the latest first: what it is, what its checks said, and the
 * file itself.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { filings as api } from '../../../api/endpoints.js';
import { useCopies } from '../../../composables/useCopies.js';
import { useDownload } from '../../../composables/useDownload.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { fileSize } from '../../../lib/closing.js';
import { formatName, nextOf } from '../../../lib/filings.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['make']);

const { t, tn, locale } = useI18n();
const { fetching, download } = useDownload();
const { mayTake } = useCopies();

const said = (row, key) => inLocale(row, key, locale.value);

/** Whether the filing stands on it, and why not where it does not. */
function standing(row) {
    if (row.is_approved) return ['approved', 'positive'];
    if (row.is_current) return ['current', 'neutral'];

    return ['earlier', 'neutral'];
}

const rows = computed(() => props.one.documents.map((row) => {
    const [state, tone] = standing(row);
    const failed = ['invalid', 'incomplete'].includes(row.validation.outcome);

    return {
        key: row.id,
        row,
        name: said(row, 'layout')
            ? t('legal.filing.documents.laidOut', { format: formatName(row.format), layout: asWritten(said(row, 'layout')) })
            : t('legal.filing.documents.called', { format: formatName(row.format), language: t(`legal.filing.documents.in.${row.language}`) }),
        about: [
            said(row, 'class_label'),
            t('legal.filing.documents.made', { name: asWritten(row.made_by), date: formatDateTime(row.made_at, locale.value), size: fileSize(row.bytes, locale.value) ?? '' }),
            said(row, 'taxonomy') && t('legal.filing.documents.writtenIn', { taxonomy: asWritten(said(row, 'taxonomy')) }),
            { text: t('legal.filing.documents.checked', { outcome: said(row.validation, 'outcome_label'), by: asWritten(row.validation.checked_by) }), tone: failed ? 'danger' : null },
            said(row.validation, 'schema_label'),
            ...(row.validation.findings ?? []).map((finding) => said(finding, 'message')),
            row.withheld && [t('legal.filing.documents.withheld'), saidIn(row.withheld_because, locale.value)].filter(Boolean).join('. '),
            !row.withheld && !row.download_url && t('legal.filing.documents.gone'),
        ],
        // The lines a document in a taxonomy or a layout does not report, each with why.
        leftOut: (row.validation.left_out ?? []).map((line) => `${said(line, 'label')}: ${said(line, 'why')}`),
        state: t(`legal.filing.documents.standing.${state}`),
        tone,
    };
}));
</script>

<template>
  <PageSection :title="t('legal.filing.documents.title')" :subtitle="rows.length > 0 ? t('legal.filing.documents.note') : null">
    <template v-if="one.may.make_document && nextOf(one) !== 'make'" #actions><UiButton variant="secondary" size="sm" @click="emit('make')">{{ t('legal.filing.documents.make') }}</UiButton></template>
    <NothingYet v-if="rows.length === 0" :text="t('legal.filing.documents.none')" />
    <RowList v-else :rows="rows">
      <template #within="{ row: { leftOut } }">
        <FoldedPart v-if="leftOut.length > 0" :label="tn('legal.filing.documents.leftOut', leftOut.length)"><ListNotes :notes="leftOut" /></FoldedPart>
      </template>
      <template #acts="{ row: { row } }">
        <UiButton v-if="row.download_url && mayTake" variant="secondary" size="sm" :loading="fetching === row.id" @click="download(() => api.document(row.id), `filing-${one.id}-${row.id}.${row.format}`, row.id)">{{ t('legal.filing.documents.download') }}</UiButton>
      </template>
    </RowList>
    <ListNotes v-if="one.document_needs" :notes="[t('legal.filing.documents.needs', { why: saidIn(one.document_needs, locale) })]" />
  </PageSection>
</template>
