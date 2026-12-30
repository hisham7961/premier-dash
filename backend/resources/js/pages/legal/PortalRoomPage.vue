<script setup>
/*
 * A room of papers that was assigned to an adviser. How long it stays open leads, and what a stamp can and cannot do is said beside it,
 * before a paper is opened. A paper is asked for again each time and stands in the page only while it is read, with the others of the room
 * beside it so that the next one is a press away. How many copies are left is the server's count.
 */
import { computed, onBeforeUnmount, ref } from 'vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FactList from '../../components/legal/FactList.vue';
import Gripping from '../../components/layout/Gripping.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PaperSheets from '../../components/legal/portal/PaperSheets.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { refusalsOf } from '../../lib/refusals.js';
import { today } from '../../lib/legalRisk.js';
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
    if (reading.value?.paper.id === paper.id) return;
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
]);
const notes = computed(() => [inLocale(meta.value.limits, 'text', locale.value), inLocale(meta.value.recorded, 'text', locale.value)].filter(Boolean));
/** The day it closes on, by the clock of the business. */
const closesOn = computed(() => today(new Date(room.value.closes_at)));
const rows = computed(() => room.value.documents.map((paper) => ({
    key: paper.id,
    of: paper,
    name: titleOf(paper),
    isShut: !paper.opens,
    isOpen: reading.value?.paper.id === paper.id,
    left: paper.downloads_left,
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
  <PortalFrame :title="room?.name ?? t('legal.trail.room')" :mine="mine" :resource="answer" form="step">
    <div v-if="reading" class="desk">
      <Tile rank="lead" :title="titleOf(reading.paper)" :wide="12" class="desk__paper">
        <template #acts><UiButton size="sm" variant="secondary" @click="close">{{ word('back') }}</UiButton></template>
        <!-- Without the viewer's own bar: its save button would take a copy that nobody counts. -->
        <iframe v-if="drawsHere" class="reader" :src="`${reading.address}#toolbar=0&navpanes=0`" :title="titleOf(reading.paper)" />
        <p v-else class="says">{{ word('noViewer') }}</p>
      </Tile>
      <Tile v-if="rows.length > 1" :title="t('legal.portal.roomPapers')" :wide="12">
        <ul class="next">
          <li v-for="{ key, of: paper, name, isOpen } in rows" :key="key">
            <button type="button" :disabled="!paper.opens || opening !== null" :aria-current="isOpen ? 'true' : null" @click="read(paper)"><bdi>{{ name }}</bdi></button>
          </li>
        </ul>
      </Tile>
    </div>

    <template v-else>
      <Gripping form="step" beside-first :rows="[190, 60]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('closes')" :wide="12" :grips="grips">
            <p class="left"><DaysAway :on="closesOn" :soon="3" /></p>
            <p class="says">{{ isolateFigures(formatDateTime(room.closes_at, locale)) }}</p>
            <section class="papers">
              <h3>{{ t('legal.portal.tabs.papers') }}</h3>
              <NothingYet v-if="rows.length === 0" stays :text="word('empty')" />
              <PaperSheets v-else :rows="rows" hue="sky" fills>
                <template #acts="{ row: { of: paper } }">
                  <UiButton v-if="paper.opens" size="sm" variant="secondary" :loading="opening === paper.id" @click="read(paper)">{{ word('read') }}</UiButton>
                  <UiButton v-if="paper.opens && paper.downloads_left > 0 && room.may_take_copies" size="sm" variant="ghost" :loading="fetching === paper.id" @click="take(paper)">{{ t('legal.portal.papers.take') }}</UiButton>
                </template>
              </PaperSheets>
            </section>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="amber" :title="word('before')" :wide="12" :grips="grips">
            <p v-for="line in notes" :key="line" class="says says--on">{{ line }}</p>
          </Tile>
        </template>
        <Tile :title="t('legal.adviser.engage.purpose')" :wide="12">
          <p class="for"><bdi>{{ room.purpose }}</bdi></p>
          <FactList :facts="facts" />
        </Tile>
      </Gripping>
    </template>
  </PortalFrame>
</template>

<style scoped>
.left { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.left :deep(*) { font-size: inherit; font-weight: inherit; color: inherit; }
.papers { margin-block-start: var(--space-5); }
.papers h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.papers :deep(.sheets) { block-size: auto; }
.for { margin: 0 0 var(--space-4); font-size: var(--type-3); line-height: var(--leading-body); }
.says { max-width: 46rem; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.says--on { color: inherit; }
.says--on + .says--on { margin-block-start: var(--space-2); }
.desk { display: grid; gap: var(--space-3); }
.reader { display: block; width: 100%; height: calc(100dvh - 260px); min-height: 420px; background: var(--up); border: 0; border-radius: var(--corner-inner); }
.next { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.next button { inline-size: 100%; min-block-size: 44px; padding: var(--space-2) var(--space-3); font: inherit; font-size: var(--type-2); text-align: start; color: var(--text); background: none; border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.next button:hover { background: var(--up); }
.next button[aria-current] { font-weight: var(--weight-name); background: var(--up); }
.next button:disabled:not([aria-current]) { color: var(--text-3); cursor: default; }
@media (min-width: 1080px) { .desk { grid-template-columns: minmax(0, 3fr) minmax(0, 1fr); align-items: start; } }
</style>
