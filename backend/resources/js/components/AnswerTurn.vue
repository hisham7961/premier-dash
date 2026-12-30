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
 *
 * The answer leads: its first figure and its words are large, and the question above it is quiet. What it rests on stands on the
 * figure it proves, or under the words where an answer has no figure.
 */
import { computed, ref } from 'vue';
import AlertBanner from './AlertBanner.vue';
import AnswerOffer from './AnswerOffer.vue';
import FileNeeds from './FileNeeds.vue';
import LegalBasis from './legal/LegalBasis.vue';
import StatusChip from './StatusChip.vue';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';
import DirectionMark from './ui/DirectionMark.vue';
import SourcesRead from './assistant/SourcesRead.vue';
import { barsOf, figureOf, hueOf, readAs } from '../lib/answerFigure.js';
import { canSpeak, spokenText } from '../lib/voice.js';
import { exportsApi } from '../api/endpoints.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatBucket, formatDateRange, formatDateTime, formatNumber } from '../lib/format.js';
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

/** Why nothing was answered comes in both languages, and is read in the one on screen. */
const ARABIC = /[\u0600-\u06ff]/u;
const blocks = computed(() => {
    const all = props.message.blocks ?? [];
    const isBoth = props.message.state === 'refused' && all.length === 2 && all.every(({ type }) => type === 'note') && ARABIC.test(all[0].text) !== ARABIC.test(all[1].text);

    if (isBoth) return all.filter(({ text }) => ARABIC.test(text) === (locale.value === 'ar')).map((note) => ({ ...note, tone: 'warning' }));

    // What was asked is answered first; the report it can be opened and exported from stands under it.
    const isReport = ({ type }) => type === 'report';

    return [...all.filter((block) => !isReport(block)), ...all.filter(isReport)];
});

/** A period as this reader writes it: the month where the rows go month by month, and otherwise the day it begins. */
function periodIn(block, begins) {
    const at = (value) => Date.parse(String(value ?? '').slice(0, 10));
    if (Number.isNaN(at(begins))) return String(begins ?? '');
    const key = block.columns.find(({ kind }) => kind === 'period').key;
    const [first, second] = block.rows.map((row) => at(row[key]));
    const isMonths = block.rows.every((row) => String(row[key]).slice(8, 10) === '01') && Math.abs(first - second) < 32 * 86400000;

    return formatBucket(String(begins).slice(0, 10), isMonths ? 'month' : 'day', locale.value, { long: true });
}

const read = computed(() => (props.message.sources ?? []).map((source) => ({ says: cited(source), to: internal(source.href) ? source.href : null })));
/** Where the figures are that the sources prove; an answer without any names its sources under its words. */
const firstFigures = computed(() => blocks.value.findIndex((block) => block.type === 'figures' && block.items?.length > 0));

const sayable = computed(
    () => props.canReadAloud
        && props.message.role !== 'user'
        && canSpeak()
        && spokenText(props.message.blocks).length > 0,
);

/** An answer for which nothing was looked up says so. Where nobody counted, nothing is said. */
const readNothing = computed(() => props.message.tool_calls === 0 && !props.message.legal && !props.message.sources?.length);
const hasGround = computed(() => Boolean(answeredBy.value || props.message.model || props.message.tool_calls || props.message.created_at
    || props.message.sources?.length || sayable.value || readNothing.value));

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
                <UiIcon name="attach" :size="14" />{{ file.name }}
            </span>
        </p>

        <!--
            A condition of its own, not `v-else`. As the else of the attachments block above,
            this rendered for every question that carried no file — invisibly, until the footer
            gained a control and a speaker button appeared under a reader's own words.
        -->
        <div v-if="message.role !== 'user'" class="turn__answer">
          <div class="turn__said">
            <StatusChip v-if="message.state === 'refused'" tone="warning" :label="t('assistant.refused')" />
            <!--
                Drawn by type, never interpreted. A block the client does not recognise is
                skipped rather than guessed at.
            -->
            <template v-for="(block, i) in blocks" :key="i">
                <p v-if="block.type === 'paragraph'" class="block-p" dir="auto">{{ block.text }}</p>

                <ul v-else-if="block.type === 'list'" class="block-list" dir="auto">
                    <li v-for="(line, j) in block.items" :key="j">{{ line }}</li>
                </ul>

                <dl v-else-if="block.type === 'figures'" class="block-figures" :style="{ '--beside': Math.min(4, block.items.length - 1) }">
                    <!-- The first is the one the answer is about. -->
                    <div v-for="(figure, j) in block.items.map((one) => ({ label: one.label, ...figureOf(one.value) }))" :key="j" class="block-figures__pair" :class="j === 0 ? `block-figures__pair--first block block--${hueOf(message.sources)}` : null">
                        <dt>{{ figure.label }}</dt>
                        <dd dir="ltr"><DirectionMark v-if="figure.sign && !figure.moved" :direction="figure.sign" /> {{ readAs(figure.figure).whole }}<span class="block-figures__rest">{{ readAs(figure.figure).rest }}</span></dd>
                        <dd v-if="figure.moved" class="block-figures__moved"><b><DirectionMark v-if="figure.sign" :direction="figure.sign" /> <bdi dir="ltr">{{ figure.moved }}</bdi></b> <span dir="auto">{{ figure.against }}</span></dd>
                        <!-- What it was read from, on the figure it proves. -->
                        <dd v-if="j === 0 && i === firstFigures && read.length" class="block-figures__from"><span>{{ t('assistant.restsOn') }}</span><SourcesRead :sources="read" /></dd>
                    </div>
                </dl>

                <div v-else-if="block.type === 'table'" class="block-table-wrap">
                    <!--
                        Rows the engine measured, drawn against the columns the metric registry
                        named. Read by key, never by position: a column the client does not
                        know about is simply not drawn.
                    -->
                    <!-- One measured column is drawn as well: a bar under the name of each row, against the longest. -->
                    <table class="block-table" :class="[`hue-${hueOf(message.sources)}`, { 'block-table--drawn': barsOf(block), 'block-table--wide': block.columns.length > 2 }]" role="table">
                        <!-- What the rows are, where an answer holds the tables of several readings. -->
                        <caption v-if="block.title" dir="auto">{{ block.title }}</caption>
                        <thead role="rowgroup">
                            <tr role="row">
                                <th v-for="column in block.columns" :key="column.key" scope="col" role="columnheader" :class="{ 'block-table__num': column.kind === 'metric' }">
                                    {{ column.label }}
                                </th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            <tr v-for="(row, j) in block.rows" :key="j" role="row">
                                <!--
                                    A measured column is set left-to-right and aligned to the
                                    end of the cell whichever way the page runs: without the
                                    isolation a minus sign or a currency code jumps to the
                                    wrong end of an Arabic row.
                                -->
                                <td
                                    v-for="(column, at) in block.columns"
                                    :key="column.key"
                                    role="cell"
                                    :data-label="column.label"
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
                                    <span v-else-if="column.kind === 'period'">{{ isolateFigures(periodIn(block, row[column.key])) }}</span>
                                    <span v-else dir="auto">{{ row[column.key] }}</span>
                                    <i v-if="at === 0 && barsOf(block)" class="block-table__bar" :class="{ hatched: barsOf(block)[j].estimate }" :style="{ '--share': barsOf(block)[j].share }" aria-hidden="true" />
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

          </div>

          <aside v-if="hasGround" class="turn__ground" :aria-label="t('assistant.restsOn')">
            <!-- Citations the application built from records it read. -->
            <template v-if="message.sources?.length">
              <div v-if="firstFigures === -1" class="turn__read">
                <p class="turn__groundName">{{ t('assistant.restsOn') }}</p>
                <SourcesRead :sources="read" />
              </div>
            </template>
            <p v-else-if="readNothing">{{ t('assistant.nothingRead') }}</p>

            <div class="turn__foot">
                <span v-if="answeredBy">{{ t('assistant.answeredBy', { who: answeredBy }) }}</span>
                <span v-if="message.tool_calls">{{ isolateFigures(tn('assistant.lookups', message.tool_calls, { n: formatNumber(message.tool_calls, { locale }) })) }}</span>
                <bdi v-if="message.model" class="turn__model">{{ message.model }}</bdi>
                <!-- An answer is kept as it was given, and its figures are those of that moment. -->
                <time v-if="message.created_at" :datetime="message.created_at">{{ isolateFigures(t('assistant.givenAt', { when: formatDateTime(message.created_at, locale) })) }}</time>
            </div>

            <!--
                Read aloud, on this device. No model, no network, no approval: `speechSynthesis` reads text already on the
                screen. The prose and the figures are read; the table is not, because twelve rows of numbers with no column
                names, spoken, is worse than silence.
            -->
            <button v-if="sayable" type="button" class="turn__speak" :aria-pressed="speaking === message.id" @click="$emit('speak', message)">
                <UiIcon :name="speaking === message.id ? 'stop' : 'speaker'" :size="18" />{{ speaking === message.id ? t('assistant.readAloudStop') : t('assistant.readAloud') }}
            </button>
          </aside>
        </div>
    </article>
</template>

<style scoped>
/* It stands on the page and in a panel beside a record: what it does follows from its own width. */
.turn { container-type: inline-size; min-width: 0; }
.turn--user { display: grid; justify-items: start; gap: var(--space-1); }

/* The question is what the answer is read by. It is somebody's own words, in the direction they were written in. */
.turn__asked { max-width: 46ch; margin: 0; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); border-end-start-radius: var(--corner-mark); background: var(--bone); color: var(--on-bone); font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-body); overflow-wrap: anywhere; white-space: pre-line; }

/* Asked from where: one line over the question, smaller than it. */
.turn__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; color: var(--text-3); font-size: var(--type-0); }
.turn__about-chip { overflow-wrap: anywhere; }
/* An identifier is one token: broken at a hyphen of its own it reads as two codes. */
.turn__about-ref { margin-inline-start: var(--space-2); white-space: nowrap; }
.turn__about-period { font-variant-numeric: tabular-nums; }

/* An answer drawn partly from a file somebody sent is not the same claim as one drawn from the books alone. */
.turn__files { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; }
.turn__file { display: inline-flex; align-items: center; gap: var(--space-1); color: var(--text-3); font-size: var(--type-0); overflow-wrap: anywhere; }
.turn__file svg { flex: none; }
.turn__file--unread { color: var(--watch); }

.turn__answer { display: grid; gap: var(--space-4); min-width: 0; }
.turn__said { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-4); min-width: 0; }

.turn__said > .chip { justify-self: start; }
.block-p, .block-list { justify-self: start; max-width: 68ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-read); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.block-list { display: grid; gap: var(--space-2); padding-inline-start: var(--space-5); list-style: disc; }
.block-list li { text-align: start; }
.block-list li::marker { color: var(--text-3); }

/* The first figure of the answer with what it was read from, and what stands beside it. */
.block-figures { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; }
.block-figures__pair { flex: 1 1 9rem; display: grid; align-content: space-between; gap: var(--space-2); min-width: 0; padding: var(--space-4); border-radius: var(--corner-inner); }
.block-figures__pair:not(.block) { background: color-mix(in srgb, var(--text) 6%, transparent); }
.block-figures__pair--first { flex-basis: 100%; gap: var(--space-3); padding: var(--space-5); border-radius: var(--corner-tile); }
.block-figures dt { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.block-figures dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); font-variant-numeric: tabular-nums; }
.block-figures dd[dir='ltr'] { justify-self: start; text-align: start; unicode-bidi: isolate; }
.block-figures .block-figures__pair--first dd[dir='ltr'] { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.block-figures .block-figures__moved { font-size: var(--type-1); font-weight: var(--weight-word); }
.block-figures__moved b { font-size: var(--type-2); font-weight: var(--weight-figure); unicode-bidi: isolate; }
.block-figures .block-figures__from { display: grid; gap: var(--space-2); margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); }

.block-table-wrap { overflow-x: auto; padding: var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 4%, transparent); }
.block-table { width: 100%; border-collapse: collapse; font-size: var(--type-1); }
.block-table caption { padding-block-end: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); text-align: start; }
.block-table th, .block-table td { padding: var(--space-2) var(--space-4); text-align: start; font-variant-numeric: tabular-nums; }
.block-table :is(th, td):first-child { padding-inline-start: 0; }
.block-table :is(th, td):last-child { padding-inline-end: 0; }
.block-table th { border-block-end: 1px solid var(--line); color: var(--text-3); font-size: var(--type-0); font-weight: 400; }
.block-table tbody tr:first-child td { padding-block-start: var(--space-3); }
/* Under the pointer the row is held together, which no line does for it. */
.block-table tbody tr:hover td { background: var(--up); }
.block-table .block-table__num { text-align: end; white-space: nowrap; }
.block-table td.block-table__num span { direction: ltr; unicode-bidi: isolate; }
.block-table--drawn td:first-child { inline-size: 100%; }
.block-table--drawn td { vertical-align: top; }
.block-table__bar { display: block; inline-size: max(6px, calc(var(--share) * 100%)); block-size: 10px; margin-block-start: var(--space-1); border-radius: var(--corner-pill); background-color: var(--hue); }
.block-table__bar.hatched { --hatch-line: var(--hue); background-color: transparent; }
.block-figures__rest { opacity: 0.72; font-size: var(--type-0); font-weight: var(--weight-word); }
.block-figures__pair--first .block-figures__rest { font-size: var(--type-2); }
.block-table__note { margin: var(--space-3) 0 0; color: var(--text-3); font-size: var(--type-0); }

/* A report the application ran: what it is stands before the figures it gave, and what can be done with it under that. */
.block-report { display: grid; gap: var(--space-2); padding: var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 6%, transparent); }
.block-report__head { display: grid; gap: var(--space-1); margin: 0; }
.block-report__kicker { color: var(--text-3); font-size: var(--type-0); }
.block-report__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.block-report__how { max-width: 68ch; margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.block-report__actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.block-report__open { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--control); color: inherit; font-size: var(--type-1); font-weight: var(--weight-word); text-decoration: none; }
.block-report__open:hover { background: var(--control-lit); }

/* What it rests on, where no figure carries it, and who gave it when. */
.turn__ground { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-4); min-width: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.turn__ground p { margin: 0; }
.turn__read { display: grid; flex: 1 0 100%; gap: var(--space-2); margin-block-end: var(--space-3); color: var(--text); }
.turn__groundName { color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.turn__foot { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-variant-numeric: tabular-nums; }
.turn__model { overflow-wrap: anywhere; }
.turn__speak { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; margin-inline-start: calc(-1 * var(--space-3)); padding-inline: var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
.turn__speak:hover { background: var(--control); color: var(--text); }
.turn__speak[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }

@container (max-width: 30rem) {
    .block-table th, .block-table td { padding-inline: var(--space-2); }
    .block-table { font-size: var(--type-1); }
    /* More than one measure to a row: its name takes the line, and each measure stands under it with its own name. */
    .block-table--wide thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
    .block-table--wide :is(tbody, tr, td) { display: block; }
    .block-table--wide tr { padding-block: var(--space-3); }
    .block-table--wide tr + tr { border-block-start: 1px solid var(--line); }
    .block-table--wide td { padding: 0; }
    .block-table--wide tbody tr:first-child td { padding-block-start: 0; }
    .block-table--wide td:first-child { margin-block-end: var(--space-2); font-weight: var(--weight-name); }
    .block-table--wide td:not(:first-child) { display: flex; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-1); }
    .block-table--wide td:not(:first-child)::before { content: attr(data-label); color: var(--text-3); font-size: var(--type-0); white-space: normal; text-align: start; }
}
@container (min-width: 32rem) {
    .block-figures .block-figures__pair--first dd[dir='ltr'] { font-size: var(--type-6); }
    .block-figures__pair--first .block-figures__rest { font-size: var(--type-4); }
}
@container (min-width: 60rem) {
    .block-figures .block-figures__pair--first dd[dir='ltr'] { font-size: var(--type-7); }
    .block-figures__pair--first .block-figures__rest { font-size: var(--type-5); }
    .turn__asked { font-size: var(--type-4); }
    .block-p, .block-list { font-size: var(--type-3); }
    .block-figures { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 1fr); }
    .block-figures__pair--first { grid-column: 1; grid-row: 1 / span var(--beside); }
    .block-figures__pair--first:only-child { grid-column: 1 / -1; grid-row: auto; }
    .block-figures dd { font-size: var(--type-4); }
}
</style>
