<script setup>
/*
 * Points of an analysis, each with what it rests on: where it was seen, or that it is the word of whoever wrote
 * it. One that was found from the figures waits for somebody to keep it and says so.
 */
import { computed, ref } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ProjectFigures from '../ProjectFigures.vue';
import RowList from '../../legal/RowList.vue';
import StandingChip from '../StandingChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts, formatList, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    points: { type: Array, required: true },
    /** `(point) => void` opens the form that replaces one. Without it nothing here can be changed. */
    change: { type: Function, default: null },
    /** Whether these wait for somebody to keep them or to leave them out. */
    waits: { type: Boolean, default: false },
    /** Whether each says the place it is written under. */
    placed: { type: Boolean, default: false },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.plans.points.${key}`, values);
const opened = ref(null);
const items = computed(() => `/analyses/${props.analysis.id}/items`);
const percent = (value) => formatPercent(value, { locale: locale.value, decimals: Math.min(quantityDecimals(value), 2) });

/** What the point says beside its words, by the kind it belongs to. */
function saysOf({ says }) {
    if (!says) return [];
    const share = says.our_share ? word('shares', { ours: percent(says.our_share), rival: percent(says.largest_rival_share), growth: percent(says.growth), year: says.year }) : null;
    const levers = says.levers?.length ? word('changes', { levers: formatList(says.levers.map((one) => `${t(`strategy.plans.levers.${one.lever}`)} ${formatPercent(one.percent, { locale: locale.value, signed: true, decimals: Math.min(quantityDecimals(one.percent), 2) })}`), locale.value) }) : null;
    const amount = says.amount ? word('asks', { amount: `${formatNumber(says.amount, { locale: locale.value, decimals: quantityDecimals(says.amount) })} ${says.currency}`, use: t(`strategy.plans.uses.${says.use}`), basis: t(`strategy.parts.project.bases.${says.basis}`) }) : null;

    return [share, says.definition ? word('counts', { what: asWritten(says.definition) }) : null, says.basis === 'proxy' ? { text: word('proxy', { what: asWritten(says.stands_for) }), tone: 'danger' } : null,
        says.basis === 'published' && says.our_share ? (says.quote ? word('quoted', { words: asWritten(says.quote) }) : { text: word('notQuoted'), tone: 'danger' }) : null, levers, amount];
}

const rows = computed(() => props.points.map((one) => ({
    key: one.id, one, name: sentenceOf(one.said, locale.value) ?? one.text,
    state: one.weight ? word('weighs', { weight: t(`strategy.parts.severity.${one.weight}`) }) : null, tone: { high: 'warning', medium: 'info', low: 'neutral' }[one.weight],
    about: [
        ...saysOf(one),
        formatFacts([props.placed ? sentenceOf(one.place.label, locale.value) : null, one.found_by === 'engine' ? word('fromFigures') : null, one.on ? word('of', { day: formatDate(one.on, locale.value) }) : null], locale.value),
        one.decided_by ? word(`decided.${one.state.value}`, { name: asWritten(one.decided_by), at: formatDateTime(one.decided_at, locale.value) }) : null,
        one.decided_because ? word('because', { why: asWritten(one.decided_because) }) : null,
    ].filter((line) => (line?.text ?? line)),
})));

const mayDecide = computed(() => auth.can('strategy.prepare'));
const acts = computed(() => (props.waits
    ? [{ key: 'keep', label: word('keep'), main: true, body: word('keepBody'), said: word('kept') }, { key: 'leave_out', label: word('leaveOut'), reason: true, said: word('leftOut') }]
    : [{ key: 'leave_out', label: word('leaveOut'), body: word('leaveOutBody'), reason: true, said: word('leftOut') }]));
const decide = (one, decision, { reason } = {}) => center.post(`${items.value}/${one.id}/decision`, { decision, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <div class="points">
    <RowList :rows="rows">
      <template #within="{ row }">
        <div class="points__rests"><StandingChip v-if="row.one.standing" :standing="row.one.standing" /></div>
        <FoldedPart v-if="row.one.figures" :label="t('strategy.plans.work.calculation')"><ProjectFigures :figures="row.one.figures" :name="row.name" /></FoldedPart>
      </template>
      <template #acts="{ row }">
        <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="opened = row.one">{{ t('strategy.parts.evidence.open') }}</UiButton>
        <UiButton v-if="change && !waits" size="sm" variant="ghost" :aria-label="`${word('change')}: ${row.name}`" @click="change(row.one)">{{ word('change') }}</UiButton>
        <DecisionBar v-if="mayDecide && (waits || change)" :acts="acts" :act="(key, body) => decide(row.one, key, body)" @done="emit('done')" />
      </template>
    </RowList>
    <EvidenceDialog :path="opened ? `${items}/${opened.id}/evidence` : null" :what="opened ? sentenceOf(opened.said, locale) ?? opened.text : null" @close="opened = null" />
  </div>
</template>

<style scoped>
.points { min-width: 0; }
.points__rests { margin-block-start: var(--space-1); }
</style>
