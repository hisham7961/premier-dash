<script setup>
/*
 * What waits for a yes: what is asked, with how much money, on which version of the paper, and which amounts in
 * it are assumptions. A yes is bound to what is shown here; what changed since is not said yes to.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { labelOf, sumOf, written } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.chances.waits.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const asked = computed(() => props.one.waits_for);

const facts = computed(() => {
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });
    const { paper, budget, person, assumptions } = asked.value;

    return [
        line('what', asked.value.kind.value === 'mandate' ? labelOf(asked.value.kind, locale.value) : labelOf(asked.value.to, locale.value)),
        line('budget', budget ? sumOf(budget, locale.value) : word('noBudget')),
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
  <CenterRegion framed :title="word('title')" :subtitle="asked.may_answer ? word('yours') : word('others')">
    <div class="waits"><FactList :facts="facts" /><DecisionBar :acts="acts" :act="act" @done="emit('done')" /></div>
  </CenterRegion>
</template>

<style scoped>
.waits { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .waits { padding: var(--space-3) 0; } }
</style>
