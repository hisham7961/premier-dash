<script setup>
/*
 * The options of a version beside one another, leaving things as they are among them: what each is, where, what it
 * serves, whether it can be done, who may react, what can go wrong and what it costs. What nobody said is said to be so.
 */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import FactValue from '../FactValue.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { amountOf } from '../../../lib/strategy/board.js';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    version: { type: Object, required: true },
    /** `(kind, key) => name` of a goal or a lever, or null where this reader has no list of them. */
    nameOf: { type: Function, default: () => null },
    mayWrite: { type: Boolean, default: false },
    seesMoney: { type: Boolean, default: false },
});
const emit = defineEmits(['ask']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.board.options.${key}`, values);
const list = (all) => formatList(all, locale.value);
const chosen = (option) => option.key === props.version.chosen;
const things = computed(() => props.version.options.map((one) => ({ key: one.key, name: one.name, note: chosen(one) ? word('chosen') : null, one })));

const judged = (its, family) => (its?.state ? { said: { text: [t(`strategy.board.${family}.${its.state}`), its.because ? asWritten(its.because) : null].filter(Boolean).join('. ') } } : null);
const risksOf = (risks) => ({ lines: risks.map((one) => word(one.answer ? 'riskAnswered' : 'risk', { text: asWritten(one.text), likelihood: t(`strategy.board.steps.${one.likelihood}`), effect: t(`strategy.board.steps.${one.effect}`), answer: asWritten(one.answer ?? '') })) });
const leversOf = (levers) => ({ said: { text: list(levers.map((one) => `${props.nameOf('levers', one.lever) ?? t(`strategy.board.levers.${one.lever}`)} ${formatPercent(one.percent, { locale: locale.value, signed: true, decimals: Number(one.percent) % 1 === 0 ? 0 : 2 })}`)) } });
const plain = (text) => ({ said: { text } });

function moneyOf(one) {
    if (one.money_withheld) return plain(t('strategy.board.notOpen'));
    const said = [
        one.cost ? word('costs', { amount: amountOf(one.cost.amount, one.cost, locale.value), basis: t(`strategy.parts.project.bases.${one.cost.basis}`) }) : null,
        one.project ? tn('strategy.board.options.worked', Number(one.project.months), { lines: formatNumber(one.project.lines.length, { locale: locale.value }) }) : null,
    ].filter(Boolean);

    return said.length > 0 ? plain(said.join('. ')) : null;
}

/** Nothing is asked of leaving things as they are, so its cells do not say that nobody answered. */
const facts = (of) => Object.fromEntries(props.version.options.map((one) => [one.key, one.is_nothing ? plain(word('same')) : of(one)]));
const has = (name) => props.version.options.some((one) => (one[name] ?? []).length > 0);
const lines = computed(() => [
    { key: 'what', label: word('what'), facts: facts((one) => (one.what ? { text: one.what } : null)) },
    { key: 'money', label: word('money'), facts: facts(moneyOf) },
    { key: 'countries', label: word('where'), facts: facts((one) => (one.countries?.length > 0 ? plain(list(one.countries.map((code) => countryName(code, locale.value)))) : null)) },
    { key: 'serves', label: word('serves'), facts: facts((one) => (one.serves?.length > 0 ? plain(list(one.serves.map((key) => asWritten(props.nameOf('goals', key) ?? word('aGoal'))))) : plain(word('servesNone')))) },
    { key: 'ability', label: word('ability'), facts: facts((one) => judged(one.ability, 'ability')) },
    { key: 'reaction', label: word('reaction'), facts: facts((one) => judged(one.reaction, 'reaction')) },
    { key: 'risks', label: word('risks'), note: word('risksNote'), facts: facts((one) => (one.risks?.length > 0 ? risksOf(one.risks) : plain(word('noRisks')))) },
    ...(has('levers') ? [{ key: 'levers', label: word('levers'), facts: facts((one) => (one.levers?.length > 0 ? leversOf(one.levers) : plain(word('noLevers')))) }] : []),
    ...(has('evidence_ids') ? [{ key: 'evidence', label: word('evidence'), facts: facts((one) => ({ count: one.evidence_ids?.length ?? 0 })) }] : []),
    ...(props.mayWrite ? [{ key: 'acts', label: word('acts'), facts: {} }] : []),
]);
</script>

<template>
  <CompareTable :things="things" :lines="lines" :caption="word('caption')">
    <template #cell-risks="{ fact }"><SaidLines v-if="fact?.lines" :said="fact.lines" /><FactValue v-else :fact="fact" /></template>
    <template #cell-acts="{ thing }">
      <div v-if="!thing.one.is_nothing" class="acts">
        <UiButton size="sm" :aria-label="word('of', { act: word('change'), what: thing.name })" @click="emit('ask', 'option', thing.one)">{{ word('change') }}</UiButton>
        <UiButton v-if="seesMoney" size="sm" :aria-label="word('of', { act: word('workOut'), what: thing.name })" @click="emit('ask', 'money', thing.one)">{{ word('workOut') }}</UiButton>
        <UiButton size="sm" variant="danger-quiet" :aria-label="word('of', { act: word('drop'), what: thing.name })" @click="emit('ask', 'drop', thing.one)">{{ word('drop') }}</UiButton>
      </div>
      <span v-else class="none">{{ word('always') }}</span>
    </template>
  </CompareTable>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.none { font-size: var(--type-1); color: var(--text-muted); }
</style>
