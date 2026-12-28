<script setup>
/*
 * A room of documents, for whoever holds a link to it.
 *
 * What a stamp and a missing button can and cannot do is said above the documents, before one is
 * opened. A document is asked for again each time it is opened, with the key of the link in a header,
 * and stands in this tab only while it is read. How many copies are left is the server's count.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AlertBanner from '../components/AlertBanner.vue';
import UiButton from '../components/UiButton.vue';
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

const facts = computed(() => [
    ['sharedBy', either(room.value?.shared_by?.name, room.value?.shared_by?.name_ar)],
    ['sharedWith', room.value?.recipient],
    ['holder', room.value?.holder],
    ['purpose', room.value?.purpose],
    ['closes', formatDateTime(room.value?.closes_at, locale.value)],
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
        wide
        :title="room?.name ?? say('room.title')"
        :waiting="looking"
        :refused="refused"
        :passes="refusal?.passes"
        @retry="enter"
    >
        <section v-if="open" class="reader" :aria-label="titleOf(open.paper)">
            <div class="reader__bar">
                <UiButton id="back" variant="ghost" @click="close">{{ say('room.back') }}</UiButton>
                <div class="reader__acts">
                    <a v-if="readsApart" class="reader__apart" :href="open.address" target="_blank" rel="noopener">{{ say('room.apart') }}</a>
                    <UiButton v-if="open.paper.allows !== 'view' && drawsHere" @click="print">{{ say('room.print') }}</UiButton>
                    <UiButton v-if="open.paper.downloads_left > 0" :loading="busyWith(open.paper, 'save')" @click="save(open.paper)">
                        {{ say('room.save') }}
                    </UiButton>
                </div>
            </div>
            <div>
                <h2 class="t-h3 reader__title">{{ titleOf(open.paper) }}</h2>
                <p class="t-body-sm facts-line room__about">
                    <span v-for="fact in aboutPaper(open.paper)" :key="fact">{{ fact }}</span>
                </p>
            </div>

            <p v-if="said?.saved" class="t-body-sm room__said" role="status">{{ say('room.saved', { name: said.saved }) }}</p>
            <p v-else-if="said" class="t-body-sm room__wrong" role="alert">{{ said.cause.sentence }}</p>
            <p v-if="cannotPrint" class="t-body-sm room__said" role="status">{{ say('room.printApart') }}</p>

            <p v-if="!drawsHere" class="t-body">{{ say(readsApart ? 'room.noViewerApart' : 'room.noViewer') }}</p>
            <template v-else>
                <p v-if="touched" class="t-body-sm room__about">{{ say('room.firstPageOnly') }}</p>
                <!-- Without the viewer's own bar: its save button would take a copy that nobody counts. -->
                <iframe ref="frame" class="reader__frame" :src="`${open.address}#toolbar=0&navpanes=0`" :title="titleOf(open.paper)" />
            </template>
        </section>

        <template v-else-if="room">
            <dl class="room__facts">
                <div v-for="[name, value] in facts" :key="name" class="room__fact">
                    <dt class="t-label">{{ say(`room.${name}`) }}</dt>
                    <dd>{{ value }}</dd>
                </div>
            </dl>

            <AlertBanner tone="info" :title="say('room.before')" :body="either(meta.limits?.text, meta.limits?.text_ar)">
                <p class="t-body-sm room__recorded">{{ either(meta.recorded?.text, meta.recorded?.text_ar) }}</p>
            </AlertBanner>

            <section class="room__papers">
                <h2 class="t-h3 room__heading">{{ say('room.papers') }}</h2>
                <p v-if="room.documents.length === 0" class="t-body room__about">{{ say('room.empty') }}</p>
                <ul v-else class="room__list">
                    <li v-for="paper in room.documents" :key="paper.id" class="room__paper">
                        <div class="room__name">
                            <p class="room__title">{{ titleOf(paper) }}</p>
                            <p class="t-body-sm facts-line room__about">
                                <span v-for="fact in aboutPaper(paper)" :key="fact">{{ fact }}</span>
                            </p>
                            <p v-if="under?.id === paper.id" class="t-body-sm room__about" role="status">{{ say('room.stamping') }}</p>
                            <p v-else-if="said?.id === paper.id && said.saved" class="t-body-sm room__said" role="status">{{ say('room.saved', { name: said.saved }) }}</p>
                            <p v-else-if="said?.id === paper.id" class="t-body-sm room__wrong" role="alert">{{ said.cause.sentence }}</p>
                        </div>
                        <p v-if="!paper.opens" class="t-body-sm room__about">{{ say('room.shut') }}</p>
                        <div v-else class="room__acts">
                            <UiButton
                                :loading="busyWith(paper, 'read')"
                                :disabled="under !== null"
                                :aria-label="say('room.about', { act: say('room.read'), title: titleOf(paper) })"
                                @click="read(paper)"
                            >
                                {{ say('room.read') }}
                            </UiButton>
                            <UiButton
                                v-if="paper.downloads_left > 0"
                                variant="ghost"
                                :loading="busyWith(paper, 'save')"
                                :disabled="under !== null"
                                :aria-label="say('room.about', { act: say('room.save'), title: titleOf(paper) })"
                                @click="save(paper)"
                            >
                                {{ say('room.save') }}
                            </UiButton>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </OutsideFrame>
</template>

<style scoped>
.room__facts {
    margin: 0;
    display: grid;
    gap: var(--space-2) var(--space-5);
}
.room__fact dt {
    color: var(--text-muted);
}
.room__fact dd {
    margin: var(--space-1) 0 0;
    max-width: 66ch;
    overflow-wrap: anywhere;
}
.room__recorded {
    margin: var(--space-2) 0 0;
    color: var(--text-muted);
}
.room__heading,
.room__title,
.room__about,
.room__said,
.room__wrong,
.reader__title {
    margin: 0;
}
.room__title,
.reader__title {
    font-weight: 500;
    overflow-wrap: anywhere;
}
.room__about,
.room__said {
    color: var(--text-muted);
}
.room__wrong {
    color: var(--danger-text);
}
.room__list {
    margin: var(--space-2) 0 0;
    padding: 0;
    list-style: none;
}
.room__paper {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
    padding-block: var(--space-4);
    border-block-start: 1px solid var(--border);
}
.room__name {
    flex: 1 1 260px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}
.room__acts,
.reader__acts {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
}
.reader {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}
.reader__bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
}
/* Its words begin where the title above it does, and not where its padding ends. */
#back { margin-inline-start: calc(-1 * var(--space-4)); }
.reader__apart {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding-inline: var(--space-3);
    color: var(--brand-ink);
    text-decoration-line: underline;
    font-size: var(--type-1);
    font-weight: 500;
}
.reader__frame {
    width: 100%;
    height: calc(100dvh - 220px);
    min-height: 420px;
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-sm);
    background: var(--surface-sunken);
}

/* Name and value side by side once there is width for both. */
@media (min-width: 640px) {
    .room__fact {
        display: grid;
        grid-template-columns: 160px 1fr;
        align-items: baseline;
    }
    .room__fact dd {
        margin: 0;
    }
}
</style>
