<script setup>
/*
 * A room of papers that was assigned to an adviser. What a stamp can and cannot do is said above the
 * papers, before one is opened. A paper is asked for again each time and stands in the page only while
 * it is read, and how many copies are left is the server's count.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import FactList from '../../components/legal/FactList.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RowList from '../../components/legal/RowList.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useDownload } from '../../composables/useDownload.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.portal.room.${key}`, params);
const mine = useMyEngagement();
const id = useRecordId('room');
const answer = mine.asks((entity, signal) => api.room(entity, id.value, signal), id);
const room = computed(() => answer.data.value?.data ?? null);
const meta = computed(() => answer.data.value?.meta ?? {});
const { fetching, download } = useDownload();

/** A browser may have no viewer that draws inside a page, and does not say so by itself. */
const drawsHere = navigator.pdfViewerEnabled !== false;
const reading = ref(null);
const opening = ref(null);

function close() {
    if (reading.value) URL.revokeObjectURL(reading.value.address);
    reading.value = null;
}
onBeforeUnmount(close);

async function read(paper) {
    opening.value = paper.id;
    try {
        const file = await (await api.roomPaper(mine.entityId.value, id.value, paper.id)).blob();
        close();
        reading.value = { paper, address: URL.createObjectURL(file) };
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        opening.value = null;
    }
}

async function take(paper) {
    await download(() => api.roomCopy(mine.entityId.value, id.value, paper.id), titleOf(paper), paper.id);
    answer.load();
}

const titleOf = (paper) => inLocale(paper, 'title', locale.value) ?? t('legal.document.nameWithheld');
const facts = computed(() => [
    { key: 'by', label: word('sharedBy'), value: asWritten(inLocale(room.value.shared_by, 'name', locale.value)) },
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: room.value.purpose },
    { key: 'closes', label: word('closes'), value: formatDateTime(room.value.closes_at, locale.value) },
]);
const rows = computed(() => room.value.documents.map((paper) => ({
    key: paper.id,
    of: paper,
    name: titleOf(paper),
    about: [
        word('version', { n: paper.version }),
        paper.issued_on && word('dated', { date: formatDate(paper.issued_on, locale.value) }),
        inLocale(paper.allows_label, 'name', locale.value),
        paper.downloads_left !== null && (paper.downloads_left > 0 ? tn('legal.portal.room.left', paper.downloads_left) : word('noneLeft')),
        !paper.opens && word('shut'),
    ],
})));
</script>

<template>
  <PortalFrame :title="room?.name ?? t('legal.trail.room')" :mine="mine" :resource="answer">
    <PageSection v-if="reading" :title="titleOf(reading.paper)">
      <template #actions><UiButton variant="secondary" @click="close">{{ word('back') }}</UiButton></template>
      <!-- Without the viewer's own bar: its save button would take a copy that nobody counts. -->
      <iframe v-if="drawsHere" class="reader" :src="`${reading.address}#toolbar=0&navpanes=0`" :title="titleOf(reading.paper)" />
      <p v-else>{{ word('noViewer') }}</p>
    </PageSection>

    <template v-else>
      <FactList :facts="facts" />
      <AlertBanner tone="info" :title="word('before')" :body="[inLocale(meta.limits, 'text', locale), inLocale(meta.recorded, 'text', locale)].filter(Boolean).join(' ')" />
      <PageSection :title="t('legal.portal.tabs.papers')">
        <NothingYet v-if="rows.length === 0" :text="word('empty')" />
        <RowList v-else :rows="rows">
          <template #acts="{ row: { of: paper } }">
            <UiButton v-if="paper.opens" size="sm" variant="secondary" :loading="opening === paper.id" @click="read(paper)">{{ word('read') }}</UiButton>
            <UiButton v-if="paper.opens && paper.downloads_left > 0 && room.may_take_copies" size="sm" variant="ghost" :loading="fetching === paper.id" @click="take(paper)">{{ t('legal.portal.papers.take') }}</UiButton>
          </template>
        </RowList>
      </PageSection>
    </template>
  </PortalFrame>
</template>

<style scoped>
.reader {
    width: 100%;
    height: calc(100dvh - 220px);
    min-height: 420px;
    background: var(--surface-sunken);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-sm);
}
</style>
