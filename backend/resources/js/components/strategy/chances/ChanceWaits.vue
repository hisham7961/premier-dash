<script setup>
/*
 * What waits for a yes, on lime for whoever may give it: the money first, large, then what is asked, on which version of the paper, and which
 * amounts in it are assumptions. A yes is bound to what is shown here; what changed since is not said yes to.
 */
import { computed } from 'vue';
import ChanceNext from './ChanceNext.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, sumOf, written } from '../../../lib/strategy/chances.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ one: { type: Object, required: true }, steps: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.chances.waits.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const asked = computed(() => props.one.waits_for);

const facts = computed(() => {
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });
    const { paper, person, assumptions } = asked.value;

    return [
        line('what', asked.value.kind.value === 'mandate' ? labelOf(asked.value.kind, locale.value) : labelOf(asked.value.to, locale.value)),
        line('outside', asked.value.is_outside ? word('isOutside') : null),
        line('paper', paper ? word('paperOf', { name: asWritten(asked.value.title), n: paper.version }) : null, { to: paper ? `/strategy/papers/${paper.id}?version=${paper.version}` : null }),
        line('person', written(person?.name)), line('until', day(asked.value.due_on)), line('because', written(asked.value.because)),
        line('by', word('byOn', { name: asWritten(asked.value.by ?? ''), day: day(asked.value.at) })),
        line('assumptions', assumptions.length > 0 ? tn('strategy.chances.waits.assumed', assumptions.length, { of: formatList(assumptions.map(asWritten), locale.value) }) : null),
    ];
});
const acts = computed(() => [
    ...(asked.value.may_answer ? [
        { key: 'approve', label: word('approve'), main: true, body: word('approveNote'), said: word('approved'), fields: [{ key: 'note', type: 'long', label: t('strategy.chances.form.note') }] },
        { key: 'refuse', label: word('refuse'), danger: true, body: word('refuseNote'), said: word('refused'), fields: [{ key: 'note', type: 'long', label: t('strategy.parts.decision.reason'), required: true }] },
    ] : []),
    ...(asked.value.may_take_back ? [{ key: 'withdraw', label: word('withdraw'), body: word('withdrawNote'), said: word('withdrawn') }] : []),
]);
const act = (key, body) => center.post(`/opportunities/${props.one.id}/moves/${asked.value.id}/${key}`, key === 'withdraw' ? {} : { ...body, digest: asked.value.digest });
</script>

<template>
  <Tile v-bind="onSignal(asked.may_answer)" class="waits" :title="word('title')" :wide="12" :grips="grips">
    <p class="waits__label">{{ word('budget') }}</p>
    <p class="waits__sum" :class="{ 'is-none': !asked.budget }">{{ asked.budget ? isolateFigures(sumOf(asked.budget, locale)) : word('noBudget') }}</p>
    <p class="waits__whose">{{ word(asked.may_answer ? 'yours' : 'others') }}</p>
    <FactList class="waits__facts" :facts="facts" />
    <DecisionBar class="waits__acts" :acts="acts" :act="act" @done="emit('done')" />
    <ChanceNext follows :one="one" :steps="steps" />
  </Tile>
</template>

<style scoped>
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.waits .waits__sum { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.waits .waits__sum.is-none { font-size: var(--type-4); }
.waits .waits__whose { margin-block-start: var(--space-1); font-weight: var(--weight-name); }
.waits__facts { margin-block-start: var(--space-3); }
.waits__acts { margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
