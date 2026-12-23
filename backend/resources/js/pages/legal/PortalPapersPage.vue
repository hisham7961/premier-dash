<script setup>
/*
 * The papers between an adviser and the business: what the adviser brought in, and what they were
 * given in answer. A file is offered to be taken away only where the engagement lets them.
 */
import { computed } from 'vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RowList from '../../components/legal/RowList.vue';
import UiButton from '../../components/UiButton.vue';
import { fileSize } from '../../lib/closing.js';
import { formatDate, formatList } from '../../lib/format.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { titleOf } from '../../lib/legalWords.js';
import { useDialog } from '../../composables/useDialog.js';
import { useDownload } from '../../composables/useDownload.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const ui = useUiStore();
const mine = useMyEngagement();
const papers = mine.asks((entity, signal) => api.papers(entity, signal));
const meta = computed(() => papers.data.value?.meta ?? null);
const { fetching, download } = useDownload();

/** What it is, once somebody has said so. */
const kindOf = ({ classification, classification_label: label }) => (classification === 'unclassified' ? null : label?.[locale.value]);
const rows = computed(() => papers.data.value.data.map((paper) => ({
    key: paper.id,
    of: paper,
    name: titleOf(paper, locale.value) ?? t('legal.document.nameWithheld'),
    about: [
        t(paper.brought_by_you ? 'legal.portal.papers.brought' : 'legal.portal.papers.given', { date: formatDate(paper.at, locale.value) }),
        kindOf(paper),
        !paper.has_file && t('legal.portal.papers.noFile'),
        paper.has_file && paper.held && t(`legal.portal.papers.shut.${paper.held}`),
        paper.has_file && !paper.held && !paper.may_download && t('legal.portal.papers.noCopies'),
    ],
})));

const dialog = useDialog((answer) => {
    ui.toast(t(answer.meta.was_here_already ? 'legal.portal.papers.again' : 'legal.portal.papers.said'), answer.meta.was_here_already ? 'info' : 'success');
    papers.load();
});
const bring = () => ({
    title: t('legal.portal.papers.bring'),
    body: t('legal.portal.papers.bringBody', { size: fileSize(meta.value.max_bytes, locale.value) }),
    action: t('legal.portal.papers.bring'),
    said: '',
    fields: [
        { key: 'file', type: 'file', label: t('legal.portal.papers.file'), hint: formatList(meta.value.accepted_extensions.map((kind) => kind.toUpperCase()), locale.value), accept: meta.value.accepted_extensions.map((kind) => `.${kind}`).join(','), required: true },
        { key: 'title', type: 'text', label: t('legal.portal.papers.name'), hint: t('legal.portal.papers.nameHint'), wide: true },
    ],
    send: (body) => api.bring(mine.entityId.value, body),
});
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.papers')" :mine="mine" :resource="papers">
    <template #actions>
      <UiButton v-if="meta" variant="primary" @click="dialog.ask(bring)">{{ t('legal.portal.papers.bring') }}</UiButton>
    </template>

    <PageSection :title="t('legal.portal.papers.title')">
      <NothingYet v-if="rows.length === 0" :text="t('legal.portal.papers.none')" />
      <RowList v-else :rows="rows">
        <template #acts="{ row }">
          <UiButton v-if="row.of.may_download" size="sm" variant="secondary" :loading="fetching === row.of.id" @click="download(() => api.paperFile(mine.entityId.value, row.of.id), row.name, row.of.id)">{{ t('legal.portal.papers.take') }}</UiButton>
        </template>
      </RowList>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>
