<script setup>
/*
 * The papers between an adviser and the business, a shelf for each side: what they were given leads, for it is there to be read; what they
 * brought stands under where one is handed in. A file is offered to be taken away only where the engagement lets them.
 */
import { computed } from 'vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import PaperSheets from '../../components/legal/portal/PaperSheets.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { fileSize } from '../../lib/closing.js';
import { formatDate, formatList } from '../../lib/format.js';
import { inOneLine } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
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
    isShut: !paper.has_file || Boolean(paper.held),
    name: titleOf(paper, locale.value) ?? t('legal.document.nameWithheld'),
    about: [
        t(paper.brought_by_you ? 'legal.portal.papers.brought' : 'legal.portal.papers.given', { date: formatDate(paper.at, locale.value) }),
        kindOf(paper),
        !paper.has_file && t('legal.portal.papers.noFile'),
        paper.has_file && paper.held && t(`legal.portal.papers.shut.${paper.held}`),
        paper.has_file && !paper.held && !paper.may_download && t('legal.portal.papers.noCopies'),
    ],
})));

const theirs = computed(() => rows.value.filter(({ of: paper }) => !paper.brought_by_you));
const own = computed(() => rows.value.filter(({ of: paper }) => paper.brought_by_you));
const kinds = computed(() => meta.value.accepted_extensions.map((kind) => kind.toUpperCase()));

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
        { key: 'file', type: 'file', label: t('legal.portal.papers.file'), hint: formatList(kinds.value, locale.value), accept: meta.value.accepted_extensions.map((kind) => `.${kind}`).join(','), required: true },
        { key: 'title', type: 'text', label: t('legal.portal.papers.name'), hint: t('legal.portal.papers.nameHint'), wide: true },
    ],
    send: (body) => api.bring(mine.entityId.value, body),
});
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.papers')" :mine="mine" :resource="papers" form="step">
    <Gripping form="step" beside-first :rows="[200, 120]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.portal.sides.theirs')" :wide="12" :grips="grips">
          <p v-if="theirs.length === 0" class="none none--sheet">{{ t('legal.portal.sides.noneTheirs') }}</p>
          <PaperSheets v-else :rows="theirs" hue="sky" fills>
            <template #acts="{ row }">
              <UiButton v-if="row.of.may_download" size="sm" variant="secondary" :loading="fetching === row.of.id" @click="download(() => api.paperFile(mine.entityId.value, row.of.id), row.name, row.of.id)">{{ t('legal.portal.papers.take') }}</UiButton>
            </template>
          </PaperSheets>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile rank="signal" :title="t('legal.portal.papers.bring')" :wide="12" :grips="grips" class="bring">
          <p class="bring__says">{{ isolateFigures(t('legal.portal.papers.bringBody', { size: fileSize(meta.max_bytes, locale) })) }}</p>
          <p class="bring__kinds">{{ isolateFigures(inOneLine(kinds, locale)) }}</p>
          <template #foot><UiButton variant="primary" @click="dialog.ask(bring)">{{ t('legal.portal.papers.bring') }}</UiButton></template>
        </Tile>
      </template>
      <Tile :title="t('legal.portal.sides.mine')" :wide="12">
        <p v-if="own.length === 0" class="none">{{ t('legal.portal.sides.noneMine') }}</p>
        <PaperSheets v-else :rows="own" hue="orchid">
          <template #acts="{ row }">
            <UiButton v-if="row.of.may_download" size="sm" variant="secondary" :loading="fetching === row.of.id" @click="download(() => api.paperFile(mine.entityId.value, row.of.id), row.name, row.of.id)">{{ t('legal.portal.papers.take') }}</UiButton>
          </template>
        </PaperSheets>
      </Tile>
    </Gripping>
    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>

<style scoped>
.none, .bring p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.none { color: var(--text-2); }
.none--sheet { max-inline-size: 20rem; block-size: 100%; min-block-size: 140px; padding: var(--space-4); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); }
.bring .bring__says { font-size: var(--type-3); font-weight: var(--weight-name); }
.bring .bring__kinds { margin-block-start: var(--space-3); font-size: var(--type-1); }
</style>
