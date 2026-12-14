<script setup>
/*
 * The assistant — المساعد.
 *
 * A conversation with the business, not with a model. Three things about this screen are
 * deliberate and worth knowing before changing it.
 *
 * **Nothing here renders model text.** An answer arrives as blocks in a closed vocabulary —
 * paragraph, list, figures, table, note — and each is drawn by type. There is no `v-html` on
 * this page and there must never be one: the server strips markup rather than escaping it, and
 * this is the other half of that decision.
 *
 * **Sources are the application's.** A citation under an answer resolves to a record the server
 * read. A model cannot add one.
 *
 * **Warnings are part of the answer.** A figure the system did not measure, or a reference the
 * model invented, arrives as a note block in the same list. They are not styled away.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import AlertBanner from '../components/AlertBanner.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiButton from '../components/UiButton.vue';
import UiIcon from '../components/UiIcon.vue';
import { ai, conversations as api } from '../api/endpoints.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const ui = useUiStore();

const status = ref(null);
const list = ref([]);
const current = ref(null);
const messages = ref([]);
const question = ref('');
const sending = ref(false);
const loading = ref(true);
const failed = ref(false);
const withheld = ref(0);
const thread = ref(null);

const ready = computed(() => status.value?.ready === true);
const blockers = computed(() => status.value?.blockers ?? []);

/** A reader who may ask but cannot yet: the gateway is not configured or not verified. */
const notReady = computed(() => status.value !== null && !ready.value);

async function loadStatus() {
    try {
        status.value = (await ai.status()).data;
    } catch {
        status.value = null;
    }
}

async function loadList() {
    try {
        list.value = (await api.list()).data ?? [];
    } catch {
        list.value = [];
    }
}

async function open(id) {
    if (!id) return;
    loading.value = true;
    failed.value = false;

    try {
        const body = await api.show(id);
        current.value = body.data;
        messages.value = body.data.messages ?? [];
        withheld.value = body.meta?.withheld ?? 0;
        await scroll();
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function startNew() {
    current.value = null;
    messages.value = [];
    withheld.value = 0;
    question.value = '';
}

async function ask() {
    const asked = question.value.trim();
    if (asked.length < 2 || sending.value) return;

    sending.value = true;

    // Shown immediately as the reader's own words. Replaced by the stored turn on the reply,
    // so a question that fails to send does not sit on screen looking answered.
    messages.value = [
        ...messages.value,
        { id: 'pending', role: 'user', state: 'answered', content: asked, blocks: [], sources: [] },
    ];
    question.value = '';
    await scroll();

    try {
        const body = await api.ask({
            question: asked,
            ...(current.value ? { conversation_id: current.value.id } : {}),
        });

        current.value = body.data.conversation;
        messages.value = [
            ...messages.value.filter((m) => m.id !== 'pending'),
            { id: `q-${body.data.message.id}`, role: 'user', state: 'answered', content: asked, blocks: [], sources: [] },
            body.data.message,
        ];
        await loadList();
        await scroll();
    } catch (error) {
        messages.value = messages.value.filter((m) => m.id !== 'pending');
        question.value = asked;
        ui.toast(error?.body?.message ?? t('assistant.failed'), 'danger');
    } finally {
        sending.value = false;
    }
}

async function remove(id) {
    // Asked first. The turns go with the conversation and no endpoint returns them: there
    // is no archive behind this, which is the point of it and the reason for the question.
    if (!window.confirm(t('assistant.deleteAsk'))) return;

    try {
        await api.remove(id);
        if (current.value?.id === id) startNew();
        await loadList();
        ui.toast(t('assistant.deleted'), 'positive');
    } catch {
        ui.toast(t('assistant.failed'), 'danger');
    }
}

/** Bring the newest turn into view after it lands. */
async function scroll() {
    await nextTick();

    const last = thread.value?.lastElementChild;

    if (last instanceof HTMLElement) {
        last.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }
}

function noteTone(block) {
    return block.tone === 'warning' ? 'warning' : 'info';
}

/**
 * A citation is only followed when it names a path inside this application.
 *
 * The server builds every source, so this is belt and braces rather than the defence — but
 * it is the one line that keeps a stored `href` from ever becoming an outbound link.
 */
function internal(href) {
    return typeof href === 'string' && href.startsWith('/') && !href.startsWith('//');
}

onMounted(async () => {
    await Promise.all([loadStatus(), loadList()]);
    loading.value = false;
});

watch(locale, loadStatus);
</script>

<template>
    <PageBody>
        <div class="assistant">
            <!-- Earlier conversations. This reader's own; there is no sharing. -->
            <aside class="rail">
                <div class="rail__top">
                    <h2 class="rail__title">{{ t('assistant.conversations') }}</h2>
                    <UiButton variant="ghost" size="sm" @click="startNew">{{ t('assistant.new') }}</UiButton>
                </div>

                <p v-if="!list.length" class="rail__empty">{{ t('assistant.noConversations') }}</p>

                <ul v-else class="rail__list">
                    <li v-for="item in list" :key="item.id">
                        <button
                            type="button"
                            class="rail__item"
                            :class="{ 'rail__item--on': current && current.id === item.id }"
                            @click="open(item.id)"
                        >
                            <!--
                                `dir="auto"`: a conversation titled with an English question
                                inside an Arabic page would otherwise be clipped from its
                                first word rather than its last, because the ellipsis lands
                                at the container's logical end.
                            -->
                            <span class="rail__item-title" dir="auto">
                                {{ item.title || t('assistant.untitled') }}
                            </span>
                            <span class="rail__item-meta">{{ item.message_count }}</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <section class="chat">
                <AlertBanner
                    v-if="notReady"
                    tone="warning"
                    :title="t('assistant.notReady')"
                    :body="blockers.join(' ')"
                />

                <div ref="thread" class="thread">
                    <StateBlock v-if="loading" state="loading" :rows="3" />
                    <StateBlock v-else-if="failed" state="error" :retryable="true" @retry="open(current?.id)" />

                    <div v-else-if="!messages.length" class="opener">
                        <h1 class="opener__title">{{ t('assistant.openerTitle') }}</h1>
                        <p class="opener__body">{{ t('assistant.openerBody') }}</p>
                        <ul class="opener__examples">
                            <li v-for="n in 4" :key="n">
                                <!--
                                    Disabled with the composer. An example that fills a box
                                    nothing can be sent from is an invitation the screen
                                    cannot honour.
                                -->
                                <button
                                    type="button"
                                    class="example"
                                    :disabled="notReady"
                                    @click="question = t(`assistant.example${n}`)"
                                >
                                    {{ t(`assistant.example${n}`) }}
                                </button>
                            </li>
                        </ul>
                    </div>

                    <template v-else>
                        <p v-if="withheld" class="withheld">{{ tn('assistant.withheld', withheld, { n: withheld }) }}</p>

                        <article
                            v-for="message in messages"
                            :key="message.id"
                            class="turn"
                            :class="`turn--${message.role}`"
                        >
                            <!-- The reader's own words, as text. -->
                            <!--
                        `dir="auto"` on every piece of text in a turn. The interface language
                        and the language of the conversation are not the same choice: an owner
                        reading an Arabic dashboard may ask in English, and a sentence set
                        against its own direction puts its full stop at the wrong end.
                    -->
                    <p v-if="message.role === 'user'" class="turn__asked" dir="auto">{{ message.content }}</p>

                            <div v-else class="turn__answer">
                                <!--
                                    Drawn by type, never interpreted. A block the client does not
                                    recognise is skipped rather than guessed at.
                                -->
                                <template v-for="(block, i) in message.blocks" :key="i">
                                    <p v-if="block.type === 'paragraph'" class="block-p" dir="auto">
                                        {{ block.text }}
                                    </p>

                                    <ul v-else-if="block.type === 'list'" class="block-list" dir="auto">
                                        <li v-for="(line, j) in block.items" :key="j">{{ line }}</li>
                                    </ul>

                                    <dl v-else-if="block.type === 'figures'" class="block-figures">
                                        <div v-for="(figure, j) in block.items" :key="j" class="block-figures__pair">
                                            <dt>{{ figure.label }}</dt>
                                            <dd dir="ltr">{{ figure.value }}</dd>
                                        </div>
                                    </dl>

                                    <div v-else-if="block.type === 'table'" class="block-table-wrap">
                                        <!--
                                            Rows the engine measured, drawn against the columns
                                            the metric registry named. Read by key, never by
                                            position: a column the client does not know about
                                            is simply not drawn.
                                        -->
                                        <table class="block-table">
                                            <thead>
                                                <tr>
                                                    <th v-for="column in block.columns" :key="column.key">
                                                        {{ column.label }}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="(row, j) in block.rows" :key="j">
                                                    <!--
                                                        A measured column is set left-to-right
                                                        and aligned to the end of the cell
                                                        whichever way the page runs: without
                                                        the isolation a minus sign or a
                                                        currency code jumps to the wrong end
                                                        of an Arabic row.
                                                    -->
                                                    <td
                                                        v-for="column in block.columns"
                                                        :key="column.key"
                                                        :class="{ 'block-table__num': column.kind === 'metric' }"
                                                    >
                                                        <!--
                                                            `dir` on the span, not the cell: a
                                                            cell marked `auto` takes the
                                                            direction of its own text, and an
                                                            Arabic customer name then aligns
                                                            against the opposite edge from the
                                                            Latin one above it. The column
                                                            should line up with the page; only
                                                            the text inside needs isolating.
                                                        -->
                                                        <span dir="auto">{{ row[column.key] }}</span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <p
                                            v-if="block.total_rows > block.rows.length"
                                            class="block-table__note"
                                        >
                                            {{ tn('assistant.tableTruncated', block.total_rows, {
                                                shown: block.rows.length,
                                                total: block.total_rows,
                                            }) }}
                                        </p>
                                    </div>

                                    <AlertBanner
                                        v-else-if="block.type === 'note'"
                                        :tone="noteTone(block)"
                                        :body="block.text"
                                    />
                                </template>

                                <!-- Citations the application built from records it read. -->
                                <ul v-if="message.sources && message.sources.length" class="sources">
                                    <li v-for="(source, i) in message.sources" :key="i">
                                        <router-link
                                            v-if="internal(source.href)"
                                            :to="source.href"
                                            class="sources__item sources__item--link"
                                        >
                                            <UiIcon name="link" :size="12" />
                                            <span dir="auto">{{ source.label }}</span>
                                        </router-link>
                                        <span v-else class="sources__item" dir="auto">{{ source.label }}</span>
                                    </li>
                                </ul>

                                <p v-if="message.model || message.tool_calls" class="turn__foot">
                                    <StatusChip
                                        v-if="message.state === 'refused'"
                                        tone="warning"
                                        :label="t('assistant.refused')"
                                    />
                                    <span v-if="message.tool_calls">
                                        {{ tn('assistant.lookups', message.tool_calls, { n: message.tool_calls }) }}
                                    </span>
                                    <span v-if="message.model">{{ message.model }}</span>
                                </p>
                            </div>
                        </article>
                    </template>
                </div>

                <form class="composer" @submit.prevent="ask">
                    <label class="sr-only" for="assistant-question">{{ t('assistant.ask') }}</label>
                    <textarea
                        id="assistant-question"
                        v-model="question"
                        class="composer__input"
                        rows="2"
                        maxlength="4000"
                        :placeholder="t('assistant.placeholder')"
                        :disabled="sending || notReady"
                        @keydown.enter.exact.prevent="ask"
                    ></textarea>
                    <UiButton
                        type="submit"
                        :loading="sending"
                        :disabled="question.trim().length < 2 || notReady"
                    >
                        {{ t('assistant.send') }}
                    </UiButton>
                </form>

                <p class="caution">{{ t('assistant.caution') }}</p>

                <div v-if="current" class="chat__actions">
                    <UiButton variant="ghost" size="sm" @click="remove(current.id)">
                        {{ t('assistant.delete') }}
                    </UiButton>
                </div>
            </section>
        </div>
    </PageBody>
</template>

<style scoped>
.assistant {
    display: grid;
    /*
     * `minmax(0, 1fr)`, not `1fr`: a grid track's default minimum is the content's own
     * minimum width, so a long answer or a wide table pushed the chat column past its track
     * and the prose rendered underneath the conversation rail. The same reason `.chat` and
     * `.rail__item-title` below carry `min-width: 0`.
     */
    grid-template-columns: 15rem minmax(0, 1fr);
    gap: 1rem;
    align-items: start;
}

@media (max-width: 56rem) {
    .assistant {
        grid-template-columns: 1fr;
    }

    .rail {
        order: 2;
    }
}

.rail {
    border: 1px solid var(--border);
    border-radius: 0.5rem;
    padding: 0.75rem;
}

.rail__top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
}

.rail__title {
    margin: 0;
    font-size: 0.8125rem;
    color: var(--text-muted);
    font-weight: 600;
}

.rail__empty {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.rail__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    /*
     * One column that is allowed to be narrower than its content. A grid item's default
     * minimum is its content's minimum width, so without this a conversation titled with a
     * long question stretched the row past the rail and ran across the answer beside it —
     * `text-overflow: ellipsis` on the label inside never got the chance to apply.
     */
    grid-template-columns: minmax(0, 1fr);
    gap: 0.125rem;
}

.rail__item {
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    width: 100%;
    padding: 0.4375rem 0.5rem;
    border: 0;
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 0.8125rem;
    text-align: start;
    cursor: pointer;
}

.rail__item:hover,
.rail__item:focus-visible {
    background: var(--surface-2, rgba(127, 127, 127, 0.08));
}

.rail__item--on {
    background: var(--surface-2, rgba(127, 127, 127, 0.12));
    font-weight: 600;
}

.rail__item-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.rail__item-meta {
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-variant-numeric: tabular-nums;
}

.chat {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: 0;
    /* A readable measure. Prose set across a 1600px column is not read, it is scanned past. */
    max-width: 58rem;
}

/*
 * The page scrolls, not a panel inside it.
 *
 * An inner scroll region would keep the composer in view, and would also mean that a printed
 * page, an exported view or a full-page capture shows one screenful of a long conversation
 * and nothing else. The turns are the content; they scroll with everything else.
 */
.thread {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    min-width: 0;
}

.opener {
    padding: 2rem 0;
}

.opener__title {
    margin: 0 0 0.375rem;
    font-size: 1.375rem;
}

.opener__body {
    margin: 0 0 1.25rem;
    max-width: 60ch;
    color: var(--text-muted);
    line-height: 1.6;
}

.opener__examples {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 0.375rem;
    max-width: 34rem;
}

.example {
    width: 100%;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 0.875rem;
    text-align: start;
    cursor: pointer;
}

.example:hover,
.example:focus-visible {
    border-color: var(--brand-500, currentColor);
}

.withheld {
    margin: 0;
    padding: 0.5rem 0.75rem;
    border-inline-start: 2px solid var(--warning-text);
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.turn--user {
    display: flex;
    justify-content: flex-end;
}

.turn__asked {
    margin: 0;
    padding: 0.5rem 0.75rem;
    border-radius: 0.5rem;
    background: var(--surface-2, rgba(127, 127, 127, 0.1));
    max-width: 85%;
    line-height: 1.55;
}

.turn__answer {
    display: grid;
    gap: 0.625rem;
    max-width: 48rem;
}

.block-p {
    margin: 0;
    line-height: 1.65;
    font-variant-numeric: tabular-nums;
}

.block-list {
    margin: 0;
    padding-inline-start: 1.25rem;
    line-height: 1.65;
    font-variant-numeric: tabular-nums;
}

.block-figures {
    display: flex;
    flex-wrap: wrap;
    gap: 0.625rem 1.5rem;
    margin: 0;
    padding: 0.625rem 0;
    border-block: 1px solid var(--border);
}

.block-figures__pair {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.block-figures dt {
    font-size: 0.6875rem;
    color: var(--text-muted);
}

.block-figures dd {
    margin: 0;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.block-table-wrap {
    overflow-x: auto;
}

.block-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.block-table th,
.block-table td {
    padding: 0.375rem 0.625rem;
    border-bottom: 1px solid var(--border);
    text-align: start;
    font-variant-numeric: tabular-nums;
}

.block-table th {
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 600;
}

/* Specific enough to beat `.block-table td` above, which sets `text-align: start`. */
.block-table td.block-table__num {
    text-align: end;
}

.block-table td.block-table__num span {
    direction: ltr;
    unicode-bidi: isolate;
}

.block-table__note {
    margin: 0.375rem 0 0;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.sources {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
}

.sources__item--link {
    color: inherit;
    text-decoration: none;
}

.sources__item--link:hover,
.sources__item--link:focus-visible {
    border-color: var(--hero);
    color: var(--text);
}

.sources__item {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.1875rem 0.4375rem;
    border: 1px solid var(--border);
    border-radius: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.turn__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin: 0;
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-variant-numeric: tabular-nums;
}

.composer {
    display: flex;
    gap: 0.5rem;
    align-items: flex-end;
    padding-top: 0.75rem;
    border-top: 1px solid var(--border);
}

/*
 * A disabled control has to look disabled. Without this the composer on an assistant that is
 * not switched on was indistinguishable from a working one: the banner above said so, and
 * the box below invited a question anyway.
 */
.composer__input:disabled,
.example:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.composer__input {
    flex: 1;
    padding: 0.5rem 0.625rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: transparent;
    color: inherit;
    font: inherit;
    line-height: 1.5;
    resize: vertical;
}

.caution {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.chat__actions {
    display: flex;
    justify-content: flex-end;
}
</style>
