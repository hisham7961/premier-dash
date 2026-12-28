<script setup>
/*
 * Whether the invoice lines of one account are known well enough to count units, and the one thing
 * that settles it if they are not.
 *
 * The server decides the state and counts everything; this says it and offers what comes next. The
 * second press, which marks the lines Odoo no longer returns, names the number the reader was shown,
 * and the server refuses it again if clearly more have gone missing since.
 */
import { computed, onMounted, watch } from 'vue';
import AskOnce from '../legal/AskOnce.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import UiButton from '../UiButton.vue';
import StateBlock from '../StateBlock.vue';
import { admin } from '../../api/endpoints.js';
import { useAsk } from '../../composables/useAsk.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { formatDateTime, formatNumber } from '../../lib/format.js';

const props = defineProps({
    /** The account this is about, or null for the one the server picks. */
    connectionId: { type: Number, default: null },
    /** Whether this reader may start a synchronisation. */
    canRun: { type: Boolean, default: false },
    /** Whether something is being read from this account now. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['run']);

const { t, locale } = useI18n();

const lines = useResource(() => admin.syncInvoiceLines(props.connectionId === null ? {} : { connection_id: props.connectionId }));
const now = computed(() => lines.data.value?.data ?? null);
const n = (value) => (value === null || value === undefined ? '—' : formatNumber(value, { locale: locale.value }));

/* The states another reading of the lines can end. */
const READING_HELPS = ['read_again', 'allow_the_removal', 'down_payments_not_read'];
/* Whether what Odoo is asked for matters now: another reading helps, or one is being made. */
const asks = computed(() => now.value.state === 'under_way' || READING_HELPS.includes(now.value.state));

const says = computed(() => t(`admin.sync.invoiceLines.says.${now.value.state}`, {
    open: n(now.value.of_no_known_kind + now.value.not_of_the_document),
    unanswered: n(now.value.no_down_payment_answer),
    held: n(now.value.held),
    refused: n(now.value.last_pass?.refused),
    percent: now.value.percent_allowed_unasked,
}));

/* A reading that broke off is the last one too, and has not read the lines in full. */
const lastReading = computed(() => {
    const { state, last_pass: last } = now.value;
    if (state === 'under_way') return t('admin.sync.invoiceLines.states.under_way');
    if (last === null) return t('admin.sync.never');
    const when = formatDateTime(last.finished_at ?? last.started_at, locale.value);

    return last.status === 'succeeded' ? when : t('admin.sync.invoiceLines.facts.notFinished', { when });
});

const facts = computed(() => {
    const { expected } = now.value;

    return [
        ['held', n(now.value.held)],
        ['known', n(now.value.of_a_known_kind)],
        ['unknown', n(now.value.of_no_known_kind)],
        ['other', n(now.value.not_of_the_document)],
        ['unanswered', n(now.value.no_down_payment_answer)],
        ['gone', n(now.value.marked_gone)],
        ['lastPass', lastReading.value],
        ...(asks.value ? [
            ['requests', n(expected.requests)],
            ['minutes', expected.seconds === null ? t('admin.sync.invoiceLines.notMeasured') : n(Math.ceil(expected.seconds / 60))],
        ] : []),
    ];
});

const { asked, ask, answer } = useAsk();

async function readAgain() {
    const name = t('admin.sync.invoiceLines.readAgain');
    if (!await ask({ title: name, body: t('admin.sync.invoiceLines.readAgainConfirm', { n: n(now.value.expected.requests) }), action: name })) return;
    emit('run', { steps: ['invoice_items'], mode: 'reconcile', confirm: true });
}

async function allow() {
    const { refused } = now.value.last_pass;
    const name = t('admin.sync.invoiceLines.allow', { n: n(refused) });
    if (!await ask({ title: name, body: t('admin.sync.invoiceLines.allowConfirm', { n: n(refused) }), action: name, danger: true })) return;
    emit('run', { steps: ['invoice_items'], mode: 'reconcile', confirm: true, allow_large_removal: true, at_most: refused });
}

/* A pass that has just ended changed what this says. */
watch(() => props.busy, () => lines.load());
watch(() => props.connectionId, () => { lines.clear(); lines.load(); });
onMounted(() => lines.load());
</script>

<template>
    <FoldedPart v-if="lines.blocked.value" :label="t('admin.sync.invoiceLines.title')" says="" open>
        <StateBlock :state="lines.state.value" @retry="lines.load" />
    </FoldedPart>

    <!-- Open while it waits for somebody, and otherwise one line that says how it stands. -->
    <FoldedPart
        v-else-if="now && now.state !== 'nothing_held'"
        :label="t('admin.sync.invoiceLines.title')"
        :says="t(`admin.sync.invoiceLines.states.${now.state}`)"
        :open="canRun && READING_HELPS.includes(now.state)"
    >
        <p class="says says--quiet">{{ t('admin.sync.invoiceLines.subtitle') }}</p>
        <p class="says">{{ says }}</p>

        <template v-if="now.would_go">
            <p v-if="now.would_go.documents_whose_money_would_change > 0" class="says says--strong" role="alert">
                {{ t('admin.sync.invoiceLines.moneyChanges', { changed: n(now.would_go.documents_whose_money_would_change), documents: n(now.would_go.documents) }) }}
            </p>
            <p v-else class="says">{{ t('admin.sync.invoiceLines.moneySame', { documents: n(now.would_go.documents) }) }}</p>
        </template>
        <p v-if="now.not_asked_for > 0 && asks" class="says">
            {{ t('admin.sync.invoiceLines.archived', { n: n(now.not_asked_for) }) }}
        </p>

        <dl class="facts">
            <div v-for="[key, value] in facts" :key="key">
                <dt>{{ t(`admin.sync.invoiceLines.facts.${key}`) }}</dt>
                <dd>{{ value }}</dd>
            </div>
        </dl>

        <div v-if="canRun && READING_HELPS.includes(now.state)" class="act">
            <UiButton v-if="now.state === 'allow_the_removal'" variant="primary" size="sm" :disabled="busy" @click="allow">
                {{ t('admin.sync.invoiceLines.allow', { n: n(now.last_pass.refused) }) }}
            </UiButton>
            <UiButton :variant="now.state === 'allow_the_removal' ? 'secondary' : 'primary'" size="sm" :disabled="busy" @click="readAgain">
                {{ t('admin.sync.invoiceLines.readAgain') }}
            </UiButton>
        </div>
        <AskOnce :asked="asked" @answer="answer" />
    </FoldedPart>
</template>

<style scoped>
.says { margin: 0 0 var(--space-2); max-inline-size: 78ch; }
.facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: var(--space-2) var(--space-5);
    margin: 0;
}
.facts dt { font-size: var(--type-1); color: var(--text-3); }
.facts dd { margin: var(--space-1) 0 0; font-variant-numeric: tabular-nums; }
.act { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.says--quiet { color: var(--text-3); }
.says--strong { color: var(--critical); }
</style>
