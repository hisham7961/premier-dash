<script setup>
/*
 * A room of documents, for whoever holds a link to it.
 *
 * What a stamp and a missing button can and cannot do is said above the documents, before one is
 * opened. A document is asked for again each time it is opened, with the key of the link in a header,
 * and stands in this tab only while it is read. How many copies are left is the server's count.
 *
 * The papers are what somebody came for and take the width. Who shares them, with whom, what for and until when stands beside
 * them under the name of the house, and goes to a band over the paper while one is read.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { saveResponse } from '../lib/download.js';
import { formatDate, formatDateTime } from '../lib/format.js';
import OutsideFrame from './OutsideFrame.vue';
import { count, either, locale, say } from './language.js';
import { ask, Refused } from './request.js';
import { takeSecret } from './secret.js';

const key = takeSecret();
const headers = { 'X-Room-Key': key };

const room = ref(null);
const meta = ref({});
const refusal = ref(null);
const looking = ref(true);

/** What is on its way: `read` or `save`, and which document. */
const under = ref(null);
/** What went wrong or was saved, beside the document it is about. */
const said = ref(null);

/** The document being read, and the address its copy has inside this tab. */
const open = ref(null);
const frame = ref(null);
const cannotPrint = ref(false);

/*
 * A phone may have no viewer that draws inside a page, or one that draws the first page and stops.
 * Neither says so by itself, and somebody who has read one page of nine believes they have read it.
 */
const drawsHere = navigator.pdfViewerEnabled !== false;
const touched = window.matchMedia('(pointer: coarse)').matches;

async function enter() {
    looking.value = room.value === null;
    refusal.value = null;

    try {
        const answer = await ask('/outside/room', { headers });
        room.value = answer.data;
        meta.value = answer.meta ?? {};
    } catch (cause) {
        room.value = null;
        refusal.value = cause;
    } finally {
        looking.value = false;
    }
}

onMounted(() => (key ? enter() : (looking.value = false)));
onBeforeUnmount(close);

const refused = computed(() => (key ? (refusal.value?.sentence ?? null) : say('frame.halfALink')));
const titleOf = (paper) => either(paper.title, paper.title_ar);
const readsApart = computed(() => open.value !== null && (open.value.paper.allows !== 'view' || (drawsHere && touched)));

/** Until when leads: it is the one of them that changes what is done today. */
const facts = computed(() => [
    ['closes', formatDateTime(room.value?.closes_at, locale.value)],
    ['sharedBy', either(room.value?.shared_by?.name, room.value?.shared_by?.name_ar)],
    ['sharedWith', room.value?.recipient],
    ['holder', room.value?.holder],
    ['purpose', room.value?.purpose],
].filter(([, value]) => value));

const aboutPaper = (paper) => [
    say('room.version', { version: paper.version }),
    paper.issued_on ? say('room.dated', { date: formatDate(paper.issued_on, locale.value) }) : null,
    either(paper.allows_label?.name, paper.allows_label?.name_ar),
    paper.downloads_left === null ? null : paper.downloads_left > 0 ? count('room.left', paper.downloads_left) : say('room.noneLeft'),
].filter(Boolean);

async function fetchPaper(paper, act, path, options, then) {
    under.value = { id: paper.id, act };
    said.value = null;

    try {
        await then(await ask(path, { ...options, headers, asFile: true }));
    } catch (cause) {
        // The link itself was taken back or the room is over: the whole page says so.
        if (cause instanceof Refused && cause.status === 404) {
            close();
            room.value = null;
            refusal.value = cause;
        } else {
            said.value = { id: paper.id, cause };
        }
    } finally {
        under.value = null;
    }
}

const read = (paper) => fetchPaper(paper, 'read', `/outside/room/documents/${paper.id}`, {}, async (response) => {
    open.value = { paper, address: URL.createObjectURL(await response.blob()) };
    await nextTick();
    document.getElementById('back')?.focus();
});

const save = (paper) => fetchPaper(paper, 'save', `/outside/room/documents/${paper.id}/copy`, { method: 'POST' }, async (response) => {
    said.value = { id: paper.id, saved: await saveResponse(response, `${titleOf(paper)}.pdf`) };
    await enter();
    // The one being read is a picture of the room as it was; the count beside it is not.
    if (open.value) open.value.paper = room.value?.documents.find(({ id }) => id === paper.id) ?? open.value.paper;
});

function close() {
    if (open.value) URL.revokeObjectURL(open.value.address);
    open.value = null;
    cannotPrint.value = false;
    said.value = null;
}

function print() {
    try {
        frame.value.contentWindow.focus();
        frame.value.contentWindow.print();
    } catch {
        // Some browsers draw a PDF as a page of their own, which this one may not touch.
        cannotPrint.value = true;
    }
}

const busyWith = (paper, act) => under.value?.id === paper.id && under.value.act === act;
</script>

<template>
  <OutsideFrame
    :look="open ? 'band' : 'room'"
    :title="room?.name ?? say('room.title')"
    :waiting="looking"
    :refused="refused"
    :passes="refusal?.passes"
    @retry="enter"
  >
    <template v-if="room && !open" #about>
      <dl class="facts">
        <div v-for="[name, value] in facts" :key="name" class="facts__one" :class="`facts__one--${name}`">
          <dt>{{ say(`room.${name}`) }}</dt>
          <dd><bdi>{{ value }}</bdi></dd>
        </div>
      </dl>
    </template>

    <section v-if="open" class="reader" :aria-label="titleOf(open.paper)">
      <div class="reader__bar">
        <UiButton id="back" class="reader__back" variant="ghost" @click="close"><UiIcon name="chevron" :size="18" class="reader__turned" />{{ say('room.back') }}</UiButton>
        <div class="reader__acts">
          <a v-if="readsApart" class="asked__way" :href="open.address" target="_blank" rel="noopener">{{ say('room.apart') }}</a>
          <UiButton v-if="open.paper.allows !== 'view' && drawsHere" @click="print">{{ say('room.print') }}</UiButton>
          <UiButton v-if="open.paper.downloads_left > 0" :loading="busyWith(open.paper, 'save')" @click="save(open.paper)">{{ say('room.save') }}</UiButton>
        </div>
      </div>
      <div>
        <h1 class="reader__title">{{ titleOf(open.paper) }}</h1>
        <p class="facts-line about"><span v-for="fact in aboutPaper(open.paper)" :key="fact">{{ fact }}</span></p>
      </div>

      <p v-if="said?.saved" class="about" role="status">{{ say('room.saved', { name: said.saved }) }}</p>
      <p v-else-if="said" class="wrong" role="alert">{{ said.cause.sentence }}</p>
      <p v-if="cannotPrint" class="about" role="status">{{ say('room.printApart') }}</p>

      <p v-if="!drawsHere">{{ say(readsApart ? 'room.noViewerApart' : 'room.noViewer') }}</p>
      <template v-else>
        <p v-if="touched" class="about">{{ say('room.firstPageOnly') }}</p>
        <!-- Without the viewer's own bar: its save button would take a copy that nobody counts. -->
        <iframe ref="frame" class="reader__frame" :src="`${open.address}#toolbar=0&navpanes=0`" :title="titleOf(open.paper)" />
      </template>
    </section>

    <template v-else-if="room">
      <section class="before" aria-labelledby="before">
        <h2 id="before" class="before__name"><UiIcon name="info" :size="18" />{{ say('room.before') }}</h2>
        <p>{{ either(meta.limits?.text, meta.limits?.text_ar) }}</p>
        <p>{{ either(meta.recorded?.text, meta.recorded?.text_ar) }}</p>
      </section>

      <section aria-labelledby="papers">
        <h2 id="papers" class="papers__name">{{ say('room.papers') }}</h2>
        <p v-if="room.documents.length === 0" class="about">{{ say('room.empty') }}</p>
        <ul v-else class="papers">
          <li v-for="paper in room.documents" :key="paper.id" class="paper" :class="{ 'paper--shut': !paper.opens }">
            <UiIcon name="invoices" :size="20" class="paper__sign" />
            <div class="paper__said">
              <p class="paper__title">{{ titleOf(paper) }}</p>
              <p class="facts-line about"><span v-for="fact in aboutPaper(paper)" :key="fact">{{ fact }}</span></p>
              <p v-if="under?.id === paper.id" class="about" role="status">{{ say('room.stamping') }}</p>
              <p v-else-if="said?.id === paper.id && said.saved" class="about" role="status">{{ say('room.saved', { name: said.saved }) }}</p>
              <p v-else-if="said?.id === paper.id" class="wrong" role="alert">{{ said.cause.sentence }}</p>
            </div>
            <p v-if="!paper.opens" class="about paper__acts">{{ say('room.shut') }}</p>
            <div v-else class="paper__acts">
              <UiButton
                v-if="paper.downloads_left > 0"
                variant="ghost"
                :loading="busyWith(paper, 'save')"
                :disabled="under !== null"
                :aria-label="say('room.about', { act: say('room.save'), title: titleOf(paper) })"
                @click="save(paper)"
              >{{ say('room.save') }}</UiButton>
              <UiButton
                :loading="busyWith(paper, 'read')"
                :disabled="under !== null"
                :aria-label="say('room.about', { act: say('room.read'), title: titleOf(paper) })"
                @click="read(paper)"
              >{{ say('room.read') }}</UiButton>
            </div>
          </li>
        </ul>
      </section>
    </template>
  </OutsideFrame>
</template>

<style scoped>
p { margin: 0; }
.about { color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.wrong { color: var(--critical); font-size: var(--type-1); line-height: var(--leading-body); }

/* On the tile of the house. */
.facts { display: grid; gap: var(--space-4); margin: var(--space-3) 0 0; }
.facts__one { min-width: 0; }
.facts dt { color: color-mix(in srgb, currentColor 74%, transparent); font-size: var(--type-0); font-weight: 400; }
.facts dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.facts__one--closes dd { font-size: var(--type-3); }
@media (max-width: 899px) { .facts { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2) var(--space-4); } .facts__one:is(.facts__one--closes, .facts__one--purpose) { grid-column: 1 / -1; } }

.before { display: grid; gap: var(--space-2); max-width: 74ch; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.before__name { display: flex; align-items: center; gap: var(--space-2); margin: 0; color: var(--text); font-size: var(--type-2); }

.papers__name { margin: 0 0 var(--space-3); padding-block-end: var(--space-3); border-block-end: 1px solid var(--line); font-size: var(--type-2); }
.papers { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.paper { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); min-height: 72px; padding-block: var(--space-2); }
.paper__sign { align-self: start; height: 1lh; color: var(--text-3); }
.paper__said { display: grid; gap: var(--space-1); min-width: 0; }
.paper__title { font-size: var(--type-3); line-height: var(--leading-head); overflow-wrap: anywhere; }
.paper--shut .paper__title { color: var(--text-2); }
.paper__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (max-width: 639px) { .paper { grid-template-columns: auto minmax(0, 1fr); } .paper__acts { grid-column: 2; flex-direction: row-reverse; justify-content: flex-end; } }

.reader { display: grid; gap: var(--space-3); }
.reader__bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); }
/* Its mark begins where the title under it does, and not where its padding ends. */
.reader__back { margin-inline-start: calc(-1 * var(--space-4)); }
.reader__turned { transform: rotate(180deg); }
html[dir='rtl'] .reader__turned { transform: none; }
.reader__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.reader__title { margin: 0; font-size: var(--type-4); font-weight: 400; line-height: var(--leading-head); overflow-wrap: anywhere; }
.reader__frame { width: 100%; height: calc(100dvh - 260px); min-height: 420px; border: 0; border-radius: var(--corner-inner); background: var(--up); }
</style>
