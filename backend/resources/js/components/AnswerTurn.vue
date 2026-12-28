<script setup>
/*
 * One turn of a conversation — the question, or the answer to one.
 *
 * It lives here rather than inside the assistant page because there are now two places a
 * conversation is read: the full page, and the panel that opens beside a record. A second copy
 * of this template would be a second copy of the block vocabulary, and the next block type
 * added would be drawn in one surface and silently skipped in the other.
 *
 * Three things about it are deliberate and must survive any edit.
 *
 * **Nothing here renders model text as markup.** An answer arrives as blocks in a closed
 * vocabulary — paragraph, list, figures, table, note — and each is drawn by type. There is no
 * `v-html` and there must never be one: the server strips markup rather than escaping it, and
 * this is the other half of that decision.
 *
 * **Sources are the application's.** A citation resolves to a record the server read, and is
 * followed only when it names a path inside this application. A model cannot add one.
 *
 * **Warnings are part of the answer.** A figure the system did not measure, or a reference the
 * model invented, arrives as a note block in the same list, in reading order. They are not
 * styled away and they are not moved to the bottom.
 */
import { computed, ref } from 'vue';
import AlertBanner from './AlertBanner.vue';
import AnswerOffer from './AnswerOffer.vue';
import FileNeeds from './FileNeeds.vue';
import LegalBasis from './legal/LegalBasis.vue';
import StatusChip from './StatusChip.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import { canSpeak, spokenText } from '../lib/voice.js';
import { exportsApi } from '../api/endpoints.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatDateRange, formatDateTime } from '../lib/format.js';
import { isolateFigures } from './figureText.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

const props = defineProps({
    message: { type: Object, required: true },
    /** The id of the turn currently being read aloud, if any. */
    speaking: { type: [String, Number], default: null },
    /** Whether this surface offers reading aloud at all. */
    canReadAloud: { type: Boolean, default: false },
});

defineEmits(['speak']);

const { t, tn, locale } = useI18n();
const ui = useUiStore();

/*
 * Exporting a report the assistant ran.
 *
 * The request is the reader's own, through the same endpoint the Reports Centre uses, so the
 * `reports.export` gate, the throttle and the audit row all still apply. The assistant produced
 * no file and this is not a second export path — it is the same one, reached from a different
 * screen. The parameters come off the block, which the server built from the report it actually
 * ran, so the file covers the period the answer describes rather than today's filters.
 */
const exporting = ref(null);

async function exportReport(block, format) {
    exporting.value = `${block.key}:${format}`;

    try {
        await exportsApi.create({
            report: block.key,
            format,
            ...(block.parameters?.range?.preset ? { range: block.parameters.range.preset } : {}),
            ...(block.parameters?.range?.start ? { from: block.parameters.range.start } : {}),
            ...(block.parameters?.range?.end ? { to: block.parameters.range.end } : {}),
        });
        ui.toast(t('assistant.report.exportQueued'), 'success');
    } catch (cause) {
        ui.toast(cause?.message ?? t('assistant.report.exportFailed'), 'danger');
    } finally {
        exporting.value = null;
    }
}

/*
 * What the reader was looking at when they asked.
 *
 * Stored on the question by the server, from the record it read — never from the request. It
 * is drawn on the question rather than on the answer because it is part of what was asked: a
 * reader scrolling back through a conversation needs to see that "how is this selling?" was
 * asked from one product's screen, and which product, and over which period.
 */
const about = computed(() => props.message.asked_about ?? null);

const aboutPeriod = computed(() => {
    const range = about.value?.range;

    return range ? formatDateRange(range.start, range.end, locale.value) : null;
});

/** The specialist this turn was sent to, where one was. */
const answeredBy = computed(() => inLocale(props.message.answered_by, 'label', locale.value));

/*
 * Whose record a citation is, where the answer is about several legal entities. Two of them can
 * hold a document of the same name.
 */
const entities = computed(() => new Map((props.message.legal?.entities ?? []).map((entity) => [entity.id, inLocale(entity, 'name', locale.value)])));

function cited(source) {
    const whose = entities.value.size > 1 ? entities.value.get(source.legal_entity_id) : null;

    return whose ? t('assistant.basis.ofEntity', { what: asWritten(source.label), entity: asWritten(whose) }) : source.label;
}

const sayable = computed(
    () => props.canReadAloud
        && props.message.role !== 'user'
        && canSpeak()
        && spokenText(props.message.blocks).length > 0,
);

function noteTone(block) {
    return block.tone === 'warning' ? 'warning' : 'info';
}

/**
 * A citation is only followed when it names a page of this application, and one its reader may open.
 *
 * An answer is kept, and read again after a right was taken away. What it is based on is named all
 * the same, as text. It is also what keeps a stored `href` from ever becoming an outbound link.
 */
const opens = useOpenable();
const internal = (href) => typeof href === 'string' && opens(href) !== null;
</script>

<template>
    <article class="turn" :class="`turn--${message.role}`">
        <!--
            The subject the question was asked about, above the question itself.

            Quiet, and read as one line: the record's own name, then the period it was being
            read under. Both came off the server — the label from the record, the period from
            the scope the answer was actually computed over — so this is provenance, not a
            caption the client wrote.
        -->
        <p v-if="message.role === 'user' && about" class="turn__about">
            <!--
                One phrase, not a row of three. As a flex row the name took the chip's whole
                width the moment it wrapped and pushed the reference to the far edge, which
                read as a little table rather than as "this record, that code".
            -->
            <span class="turn__about-chip" dir="auto"
                >{{ about.label
                }}<span v-if="about.reference" class="turn__about-ref mono">{{ about.reference }}</span
            ></span>
            <span v-if="aboutPeriod" class="turn__about-period">{{ isolateFigures(aboutPeriod) }}</span>
            <span v-if="about.currency" class="turn__about-period mono" dir="ltr">{{ about.currency }}</span>
        </p>

        <!--
            The reader's own words, as text.

            `dir="auto"` on every piece of text in a turn. The interface language and the
            language of the conversation are not the same choice: an owner reading an Arabic
            dashboard may ask in English, and a sentence set against its own direction puts its
            full stop at the wrong end.
        -->
        <p v-if="message.role === 'user'" class="turn__asked" dir="auto">{{ message.content }}</p>

        <!--
            Which files a question was about, on the question. Without this a reader scrolling
            back through a conversation cannot tell whether an answer was drawn from the ledger
            alone or from a document someone sent in, and the two carry very different weight.
        -->
        <p v-if="message.role === 'user' && message.attachments?.length" class="turn__files">
            <span
                v-for="file in message.attachments"
                :key="file.id"
                class="turn__file"
                :class="{ 'turn__file--unread': !file.readable }"
                dir="auto"
            >
                <UiIcon name="attach" :size="13" />{{ file.name }}
            </span>
        </p>

        <!--
            A condition of its own, not `v-else`. As the else of the attachments block above,
            this rendered for every question that carried no file — invisibly, until the footer
            gained a control and a speaker button appeared under a reader's own words.
        -->
        <div v-if="message.role !== 'user'" class="turn__answer">
            <!--
                Drawn by type, never interpreted. A block the client does not recognise is
                skipped rather than guessed at.
            -->
            <template v-for="(block, i) in message.blocks" :key="i">
                <p v-if="block.type === 'paragraph'" class="block-p" dir="auto">{{ block.text }}</p>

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
                        Rows the engine measured, drawn against the columns the metric registry
                        named. Read by key, never by position: a column the client does not
                        know about is simply not drawn.
                    -->
                    <table class="block-table">
                        <!-- What the rows are, where an answer holds the tables of several readings. -->
                        <caption v-if="block.title" dir="auto">{{ block.title }}</caption>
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
                                    A measured column is set left-to-right and aligned to the
                                    end of the cell whichever way the page runs: without the
                                    isolation a minus sign or a currency code jumps to the
                                    wrong end of an Arabic row.
                                -->
                                <td
                                    v-for="column in block.columns"
                                    :key="column.key"
                                    :class="{ 'block-table__num': column.kind === 'metric' }"
                                >
                                    <!--
                                        `dir` on the span, not the cell: a cell marked `auto`
                                        takes the direction of its own text, and an Arabic
                                        customer name then aligns against the opposite edge
                                        from the Latin one above it. The column should line up
                                        with the page; only the text inside needs isolating.
                                    -->
                                    <!-- What kind of statement a line is, which nobody may miss: a suggestion is no decision. -->
                                    <StatusChip v-if="column.kind === 'mark' && row[column.key]" :label="row[column.key]" />
                                    <span v-else dir="auto">{{ row[column.key] }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="block.total_rows > block.rows.length" class="block-table__note">
                        {{ tn('assistant.tableTruncated', block.total_rows, {
                            shown: block.rows.length,
                            total: block.total_rows,
                        }) }}
                    </p>
                </div>

                <!--
                    A report the application ran, and what the reader may do with it.

                    Bordered rather than shadowed, and placed above the figures it produced:
                    the reader sees what they are looking at before the numbers. Every value
                    here came from the server — the name, the link, which formats are offered —
                    so a model that claims to have made a report produces no card at all.
                -->
                <section v-else-if="block.type === 'report'" class="block-report">
                    <p class="block-report__head">
                        <span class="block-report__kicker">{{ t('assistant.report.ran') }}</span>
                        <span class="block-report__name" dir="auto">{{
                            locale === 'ar' ? block.label_ar : block.label
                        }}</span>
                    </p>

                    <p
                        v-if="locale === 'ar' ? block.methodology_ar : block.methodology"
                        class="block-report__how"
                        dir="auto"
                    >{{ locale === 'ar' ? block.methodology_ar : block.methodology }}</p>

                    <p v-if="block.kind === 'records'" class="block-report__how" dir="auto">
                        {{ t('assistant.report.register') }}
                    </p>

                    <div class="block-report__actions">
                        <!--
                            Followed only when the server's own href names a page of this
                            application that is theirs, the same rule the citations below are held to.
                        -->
                        <router-link
                            v-if="internal(block.href)"
                            :to="block.href"
                            class="block-report__open"
                        >{{ t('assistant.report.open') }}</router-link>

                        <UiButton
                            v-for="format in block.formats"
                            :key="format"
                            variant="ghost"
                            size="sm"
                            :loading="exporting === `${block.key}:${format}`"
                            @click="exportReport(block, format)"
                        >{{ t('assistant.report.exportAs', { format: format.toUpperCase() }) }}</UiButton>
                    </div>
                    <FileNeeds :needs="block.file_needs" />
                </section>

                <AnswerOffer v-else-if="block.type === 'offer'" :offer="block" :turn="message.id" />

                <AlertBanner
                    v-else-if="block.type === 'note'"
                    :tone="noteTone(block)"
                    :body="block.text"
                />
            </template>

            <!-- What an answer about the law stands on. Null for an answer about anything else. -->
            <LegalBasis v-if="message.legal" :legal="message.legal" />

            <!-- Citations the application built from records it read. -->
            <ul v-if="message.sources && message.sources.length" class="sources">
                <li v-for="(source, i) in message.sources" :key="i">
                    <router-link
                        v-if="internal(source.href)"
                        :to="source.href"
                        class="sources__item sources__item--link"
                    >
                        <UiIcon name="link" :size="12" />
                        <span dir="auto">{{ cited(source) }}</span>
                    </router-link>
                    <span v-else class="sources__item" dir="auto">{{ cited(source) }}</span>
                </li>
            </ul>

            <p v-if="answeredBy || message.model || message.tool_calls || message.created_at || sayable" class="turn__foot">
                <StatusChip
                    v-if="message.state === 'refused'"
                    tone="warning"
                    :label="t('assistant.refused')"
                />
                <span v-if="answeredBy">{{ t('assistant.answeredBy', { who: answeredBy }) }}</span>
                <span v-if="message.tool_calls">
                    {{ tn('assistant.lookups', message.tool_calls, { n: message.tool_calls }) }}
                </span>
                <span v-if="message.model">{{ message.model }}</span>
                <!-- An answer is kept as it was given, and its figures are those of that moment. -->
                <time v-if="message.created_at" :datetime="message.created_at">{{
                    isolateFigures(t('assistant.givenAt', { when: formatDateTime(message.created_at, locale) }))
                }}</time>

                <!--
                    Read aloud, on this device. No model, no network, no approval:
                    `speechSynthesis` reads text already on the screen. The prose and the
                    figures are read; the table is not, because twelve rows of numbers with no
                    column names, spoken, is worse than silence.
                -->
                <button
                    v-if="sayable"
                    type="button"
                    class="turn__speak"
                    :class="{ 'turn__speak--on': speaking === message.id }"
                    :title="speaking === message.id ? t('assistant.readAloudStop') : t('assistant.readAloud')"
                    @click="$emit('speak', message)"
                >
                    <UiIcon :name="speaking === message.id ? 'close' : 'speaker'" :size="13" />
                    <span class="sr-only">
                        {{ speaking === message.id ? t('assistant.readAloudStop') : t('assistant.readAloud') }}
                    </span>
                </button>
            </p>
        </div>
    </article>
</template>

<style scoped>
/*
 * A column, not a row: the question, the subject it was asked about and the files it carried
 * are separate lines, all aligned to the end of the thread. As a row the file names landed
 * beside the bubble instead of under it, and in Arabic they landed at the opposite edge.
 */
.turn--user {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.turn__asked {
    margin: 0;
    padding: var(--space-2) var(--space-3);
    border-radius: var(--corner-inner);
    background: var(--surface-sunken);
    max-width: 85%;
    line-height: var(--leading-body);
}

/*
 * The subject line. Set above the question and smaller than it, because it is the answer to
 * "asked from where?" rather than part of the question itself.
 */
.turn__about {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: var(--space-1) var(--space-2);
    margin: 0 0 var(--space-1);
    max-width: 85%;
}

.turn__about-chip {
    display: inline-block;
    padding: var(--space-1) var(--space-2);
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    color: var(--text-muted);
    font-size: var(--type-0);
    /* A long product name wraps inside the chip rather than widening the thread. */
    overflow-wrap: anywhere;
}

.turn__about-ref {
    margin-inline-start: var(--space-2);
    font-size: var(--type-0);
    color: var(--text-subtle);
    /* An identifier is one token. Allowed to wrap, GLV-NIT-PF-L broke at its own
       hyphens on a phone and read as two different codes. */
    white-space: nowrap;
}

.turn__about-period {
    color: var(--text-subtle);
    font-size: var(--type-0);
    font-variant-numeric: tabular-nums;
}

.turn__answer {
    display: grid;
    gap: var(--space-2);
    max-width: 48rem;
}

.block-p {
    margin: 0;
    line-height: var(--leading-body);
    font-variant-numeric: tabular-nums;
}

.block-list {
    display: grid;
    gap: var(--space-1);
    margin: 0;
    padding-inline-start: var(--space-5);
    list-style: disc;
    line-height: var(--leading-body);
    font-variant-numeric: tabular-nums;
}

.block-figures {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2) var(--space-5);
    margin: 0;
    padding: var(--space-3) 0;
    border-block: 1px solid var(--border);
}

.block-figures__pair {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}

.block-figures dt {
    font-size: var(--type-0);
    color: var(--text-muted);
}

.block-figures dd {
    margin: 0;
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}

.block-table-wrap {
    overflow-x: auto;
}

.block-table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--type-1);
}

.block-table caption {
    padding: var(--space-1) var(--space-3);
    text-align: start;
    font-weight: 500;
}

.block-table th,
.block-table td {
    padding: var(--space-2) var(--space-3);
    border-bottom: 1px solid var(--border);
    text-align: start;
    font-variant-numeric: tabular-nums;
}

.block-table th {
    color: var(--text-muted);
    font-size: var(--type-0);
    font-weight: 500;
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
    margin: var(--space-2) 0 0;
    color: var(--text-muted);
    font-size: var(--type-0);
}

/*
 * The report card: a hairline and a change of surface, no shadow.
 *
 * It is not floating above the answer, it is part of it — the same reason the tables here are
 * bordered rather than raised. The name is the one thing set large; the methodology and the
 * buttons stay quiet beneath it.
 */
.block-report {
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    padding: var(--space-3) var(--space-4);
    display: grid;
    gap: var(--space-2);
}

.block-report__head {
    margin: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-2);
}

.block-report__kicker {
    color: var(--text-muted);
    font-size: var(--type-0);
}

.block-report__name {
    font-size: var(--type-2);
    font-weight: 500;
}

.block-report__how {
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}

.block-report__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
}

.block-report__open {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 var(--space-4);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    font-size: var(--type-1);
    font-weight: 500;
    color: inherit;
    text-decoration: none;
}

.block-report__open:hover {
    background: var(--surface-raised);
}

.sources {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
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
    gap: var(--space-1);
    padding: var(--space-1) var(--space-2);
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    color: var(--text-muted);
    font-size: var(--type-0);
}

.turn__foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    margin: 0;
    color: var(--text-muted);
    font-size: var(--type-0);
    font-variant-numeric: tabular-nums;
}

/*
 * The files a question carried, under the question. Quiet by design — it is provenance, not
 * content — but present, because an answer drawn partly from a document someone sent in is
 * not the same claim as one drawn from the ledger alone.
 */
.turn__files {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: var(--space-1) var(--space-2);
    margin: var(--space-2) 0 0;
}

.turn__file {
    display: inline-flex;
    gap: var(--space-1);
    align-items: center;
    color: var(--text-muted);
    font-size: var(--type-0);
    overflow-wrap: anywhere;
}

.turn__file--unread {
    color: var(--warning-text);
}

/* Read aloud, in the answer's own footer, quiet until it is doing something. */
.turn__speak {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-1);
    border: 0;
    border-radius: var(--corner-mark);
    background: none;
    color: var(--text-subtle);
    cursor: pointer;
}

.turn__speak:hover {
    color: var(--text);
    background: var(--surface-sunken, var(--brand-50));
}

.turn__speak--on {
    color: var(--brand-ink);
    background: var(--brand-50);
}
</style>
