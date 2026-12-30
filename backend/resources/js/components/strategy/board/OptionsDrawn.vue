<script setup>
/*
 * The options beside one another by money and by what can go wrong. The money is what was written for each: every line a month as a bar, what
 * comes in and what goes out in their own colours, all options on one scale for each currency; what it comes to in all is worked out by the board
 * and read there. What can go wrong stands on a small field for each option, the likelier the further along and the graver the higher; an option
 * of which nobody named a risk has an empty field that says so.
 */
import { computed } from 'vue';
import { amountOf } from '../../../lib/strategy/board.js';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ version: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.drawn.${key}`, values);
const STEPS = ['low', 'medium', 'high'];
const cells = [...STEPS].reverse().flatMap((effect) => STEPS.map((likelihood) => ({ key: `${effect}/${likelihood}`, effect, likelihood, weight: STEPS.indexOf(effect) + STEPS.indexOf(likelihood) })));

const linesOf = (one) => [
    ...(one.cost ? [{ key: 'cost', name: word('cost'), isIn: false, amount: one.cost.amount, currency: one.cost.currency, basis: one.cost.basis }] : []),
    ...(one.project?.lines ?? []).map((line) => ({ key: line.key, name: asWritten(line.name), isIn: ['revenue', 'residual'].includes(line.kind), amount: line.amount, currency: line.currency ?? one.project.currency, basis: line.basis, monthly: true })),
];
const known = ({ amount }) => amount !== null && amount !== undefined && amount !== '';
/** The largest of each currency: two currencies share no scale. */
const most = computed(() => {
    const all = {};
    for (const line of props.version.options.flatMap(linesOf).filter(known)) all[line.currency] = Math.max(all[line.currency] ?? 0, Math.abs(Number(line.amount)));

    return all;
});
const options = computed(() => props.version.options.filter((one) => !one.is_nothing).map((one) => ({
    key: one.key, name: asWritten(one.name), isChosen: one.key === props.version.chosen, risks: one.risks ?? [], isWithheld: one.money_withheld === true,
    lines: linesOf(one).map((line) => ({
        ...line, share: known(line) && most.value[line.currency] > 0 ? `${(Math.abs(Number(line.amount)) / most.value[line.currency]) * 100}%` : null,
        says: known(line) ? (line.monthly ? word('aMonth', { amount: amountOf(line.amount, line, locale.value) }) : amountOf(line.amount, line, locale.value)) : t('strategy.parts.notKnown'), basis: line.basis ? t(`strategy.parts.project.bases.${line.basis}`) : null,
    })),
    held: Object.fromEntries(cells.map(({ key, effect, likelihood }) => [key, (one.risks ?? []).filter((risk) => risk.effect === effect && risk.likelihood === likelihood).length])),
})));
</script>

<template>
  <div v-if="options.length > 0" class="drawn">
    <ul>
      <li v-for="one in options" :key="one.key">
        <h3><bdi>{{ one.name }}</bdi><small v-if="one.isChosen">{{ t('strategy.board.options.chosen') }}</small></h3>
        <p v-if="one.isWithheld">{{ t('strategy.board.notOpen') }}</p>
        <p v-else-if="one.lines.length === 0">{{ word('noMoney') }}</p>
        <dl v-else>
          <div v-for="line in one.lines" :key="line.key">
            <dt><bdi>{{ line.name }}</bdi><small>{{ word(line.isIn ? 'in' : 'out') }}<template v-if="line.basis">, {{ line.basis }}</template></small></dt>
            <dd><span aria-hidden="true"><i :class="{ 'is-in': line.isIn, 'is-unknown': line.share === null }" :style="{ 'inline-size': line.share ?? '100%' }" /></span><strong>{{ isolateFigures(line.says) }}</strong></dd>
          </div>
        </dl>
        <div class="risk">
          <div class="field" aria-hidden="true"><i v-for="cell in cells" :key="cell.key" :class="`is-${cell.weight}`"><b v-for="n in one.held[cell.key]" :key="n" /></i></div>
          <div><p v-if="one.risks.length === 0">{{ t('strategy.board.options.noRisks') }}</p><p v-for="risk in one.risks" :key="risk.text" class="risk__is"><bdi>{{ asWritten(risk.text) }}</bdi></p></div>
        </div>
      </li>
    </ul>
    <p>{{ word('axes') }}</p>
  </div>
</template>

<style scoped>
.drawn { display: grid; gap: var(--space-3); margin-block-end: var(--space-6); }
.drawn p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.drawn ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.drawn li { display: grid; gap: var(--space-4); align-content: start; min-width: 0; }
.drawn h3 { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); align-items: baseline; margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.drawn small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }
.drawn dl { display: grid; gap: var(--space-3); margin: 0; }
.drawn dt { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); align-items: baseline; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.drawn dd { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); margin: 0; }
.drawn dd span { block-size: 20px; border-radius: var(--corner-mark); background: var(--control); overflow: hidden; }
.drawn dd i { display: block; min-inline-size: 4px; block-size: 100%; border-radius: inherit; background: var(--coral-hue); }
.drawn dd i.is-in { background: var(--teal-hue); }
.drawn dd i.is-unknown { background: var(--hatch); }
.drawn dd strong { font-size: var(--type-2); font-weight: var(--weight-figure); }
.risk { display: grid; grid-template-columns: 9rem minmax(0, 1fr); align-items: center; gap: var(--space-4); }
.drawn .risk__is { font-size: var(--type-2); color: var(--text); overflow-wrap: anywhere; }
.field { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1); }
.field i { display: flex; align-items: center; justify-content: center; gap: var(--space-1); block-size: 28px; border-radius: var(--corner-mark); background: var(--control); }
.field i.is-3 { background: color-mix(in srgb, var(--amber-hue) 45%, var(--control)); }
.field i.is-4 { background: color-mix(in srgb, var(--coral-hue) 55%, var(--control)); }
.field b { inline-size: 12px; block-size: 12px; border-radius: 50%; background: var(--text); }
</style>
