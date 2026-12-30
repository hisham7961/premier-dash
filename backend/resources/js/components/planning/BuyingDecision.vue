<script setup>
/*
 * What is decided about buying one product, and what waits to be.
 *
 * A decision holds for the quantity it was taken for. Where the suggestion has moved since, the page
 * says what it is now and leaves the decision as it was. Nothing here writes to Odoo: it is kept that
 * somebody decided, and ordering is done elsewhere.
 */
import { computed } from 'vue';
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import WaitingRequest from './WaitingRequest.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { reorder as api } from '../../api/endpoints.js';
import { useAct } from '../../composables/useAct.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    /** One suggestion, with the `decision` that stands and the request in `waiting`. */
    row: { type: Object, required: true },
    mayDecide: { type: Boolean, default: false },
    /** Whether somebody else has to approve what is decided. */
    takesTwo: { type: Boolean, default: false },
    /** The one form of the page (`useDialog`), which reads the list again once it is done. */
    dialog: { type: Object, required: true },
});
/** Something was decided, or the figures were no longer the ones on the page. */
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();

const quantity = (figure) => [figure, asWritten(props.row.unit)].filter(Boolean).join(' ');
/** The words with the quantity in them, or those for one that nobody could work out. */
const withQuantity = (key, figure) => (figure ? t(`reorder.${key}`, { what: quantity(figure) }) : t(`reorder.${key}Plain`));

const suggested = computed(() => props.row.suggested_quantity ?? null);
const stands = computed(() => (props.row.decision?.status === 'cleared' ? null : props.row.decision ?? null));
const waiting = computed(() => props.row.waiting ?? null);
const asked = computed(() => waiting.value?.asked ?? null);

const decided = computed(() => stands.value && {
    what: withQuantity(`stands.${stands.value.status}`, stands.value.decided_against?.quantity),
    lines: [
        t('reorder.by', { who: asWritten(stands.value.decided_by_name), when: formatDate(stands.value.decided_at, locale.value) }),
        stands.value.reference && t('reorder.reference', { what: asWritten(stands.value.reference) }),
        // Beside a request it is said of that one, which is what is about to be decided.
        !waiting.value && props.row.decision_moved && t('reorder.nowAsks', { what: quantity(props.row.decision_moved.now) }),
    ].filter(Boolean),
    note: stands.value.note,
});
const asks = computed(() => (asked.value ? withQuantity(`waits.${asked.value.decision}`, asked.value.quantity) : t('reorder.waits.unsaid')));
const hasMoved = computed(() => Boolean(asked.value?.quantity && suggested.value && asked.value.quantity !== suggested.value));

/* ── What the reader decides ────────────────────────────────────────────────────────────── */

const acts = computed(() => {
    if (waiting.value || !props.mayDecide) return [];
    // A purchase is decided on where one is suggested. What stands can be taken back at any time.
    const buy = props.row.actionable ? ['approved'] : [];

    return {
        approved: ['ordered', ...(props.row.decision_moved ? buy : []), 'cleared'],
        ordered: [...buy, 'cleared'],
        rejected: [...buy, 'cleared'],
    }[stands.value?.status] ?? (props.row.actionable ? ['approved', ...(props.takesTwo ? [] : ['ordered']), 'rejected'] : []);
});
const labelOf = (act) => t(act === 'approved' && props.takesTwo ? 'reorder.ask' : `reorder.record.${act}`);

/** What was approved is ordered at the quantity it was approved for. Everything else is about the one on the page. */
const figureOf = (act) => (act === 'ordered' && stands.value?.status === 'approved' ? stands.value.decided_against?.quantity : suggested.value) ?? null;

async function send(status, figure, more = {}) {
    try {
        return await api.decide({ company: props.row.company_id, product: props.row.product_id, status, against_quantity: figure ?? undefined, ...more });
    } catch (cause) {
        // The suggestion moved while the page was open. The reason stays, beside the figure as it is now.
        if (cause?.status === 409) emit('changed');
        throw cause;
    }
}

async function approve() {
    let done = null;
    if (!await run(async () => { done = await send('approved', suggested.value); })) return;

    useUiStore().toast(t(done?.data?.waiting ? 'reorder.recorded.waits' : 'reorder.recorded.approved'), 'success');
    emit('changed');
}

/** Everything but a plain yes may be told something: the number of the order, or why not. */
function tell(act) {
    const figure = act === 'cleared' ? null : figureOf(act);
    const product = asWritten(props.row.product);

    props.dialog.ask({
        title: t(`reorder.record.${act}`),
        action: t(`reorder.record.${act}`),
        body: isolateFigures(figure ? t('reorder.actOn', { product, what: quantity(figure) }) : product),
        fields: [
            ...(act === 'ordered' ? [{ key: 'reference', type: 'text', label: t('reorder.yourReference'), hint: t('reorder.yourReferenceHint'), wide: true }] : []),
            { key: 'note', type: 'long', label: t('reorder.note') },
        ],
        send: (body) => send(act, figure, body),
        said: t(`reorder.recorded.${act}`),
    });
}

/** The answer to a request that waits: the same address, with the fingerprint of what was read. */
const answer = (how, said) => api.decide({
    company: props.row.company_id,
    product: props.row.product_id,
    status: { approved: 'approved', refused: 'rejected', withdrawn: 'cleared' }[how],
    ...said,
});
</script>

<template>
  <div v-if="decided || waiting || acts.length > 0" class="buying">
    <div v-if="decided" class="buying__part">
      <p class="buying__what">{{ isolateFigures(decided.what) }}</p>
      <p v-for="line in decided.lines" :key="line">{{ isolateFigures(line) }}</p>
      <p v-if="decided.note" class="buying__note"><bdi>{{ decided.note }}</bdi></p>
    </div>

    <WaitingRequest v-if="waiting" :waiting="waiting" :send="answer" :dialog="dialog" :about="[asWritten(row.product), asks]" @changed="emit('changed')">
      <p class="buying__what">{{ isolateFigures(asks) }}</p>
      <p v-if="hasMoved">{{ isolateFigures(t('reorder.nowAsks', { what: quantity(suggested) })) }}</p>
      <p v-if="asked?.reference">{{ isolateFigures(t('reorder.reference', { what: asWritten(asked.reference) })) }}</p>
    </WaitingRequest>

    <div v-if="acts.length > 0" class="buying__acts">
      <UiButton
        v-for="(act, at) in acts"
        :key="act"
        size="sm"
        :variant="at === 0 ? 'secondary' : 'ghost'"
        :loading="busy && act === 'approved'"
        :disabled="busy"
        @click="act === 'approved' ? approve() : tell(act)"
      >{{ labelOf(act) }}</UiButton>
    </div>
    <p v-if="takesTwo && acts.includes('approved')">{{ t('reorder.askWhy') }}</p>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.buying { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); padding-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); border-block-start: 1px solid var(--border); }
.buying__part { display: grid; gap: var(--space-1); }
.buying p { margin: 0; overflow-wrap: anywhere; }
.buying .buying__what { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.buying .buying__note { padding-inline-start: var(--space-3); color: var(--text); border-inline-start: 2px solid var(--border-strong); }
.buying__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
