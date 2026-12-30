<script setup>
/*
 * One piece of work read in full: how it stands as the name of the piece, what was said of it last, then who has it and when it is due, its
 * milestones, what it waits for and what waits for it. It is lit where it wants a hand and this reader may note how far it is; that is done on its plan.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ProjectFigures from '../ProjectFigures.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { amountOf, figureOf, planAt } from '../../../lib/strategy/plans.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lookOf, WHICH } from '../../../lib/strategy/work.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    line: { type: Object, required: true },
    plan: { type: Object, required: true },
    /** All the work of its plan and its themes, so that what it names is called by its name. */
    lines: { type: Array, required: true },
    themes: { type: Array, default: () => [] },
    /** Whether this reader may note how far it is. */
    isYours: Boolean,
    /** It stands under its row, which has said its name. */
    isUnder: Boolean,
    level: { type: Number, default: 2 },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const opens = useOpenable();
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const namesOf = (all) => formatList(all.map(({ name }) => asWritten(name)), locale.value);
const isOpen = computed(() => WHICH.open(props.line));
const title = computed(() => (lookOf(props.line) === 'late' ? word('lateNow') : sentenceOf(props.line.step.state.label, locale.value)));
const waits = computed(() => namesOf(props.lines.filter(({ key }) => (props.line.waits_for ?? []).includes(key))));
const holds = computed(() => (isOpen.value ? namesOf(props.lines.filter((one) => WHICH.open(one) && (one.waits_for ?? []).includes(props.line.key))) : null));
const stones = computed(() => props.line.milestones.map((stone) => {
    const state = stone.step?.state.value;

    return {
        key: stone.key, name: stone.name, on: formatDate(stone.on, locale.value), isDone: state === 'done',
        said: stone.is_late ? word('isLate') : state && state !== 'not_begun' ? sentenceOf(stone.step.state.label, locale.value) : null,
        even: stone.even_way ? word('evenWay', { amount: figureOf(stone.even_way.value, stone.even_way.value, locale.value), name: asWritten(stone.even_way.of) }) : null,
    };
}));
const cost = computed(() => {
    const { budget, money_is_withheld: isWithheld } = props.line;
    if (isWithheld) return { said: t('strategy.plans.frame.budgetWithheld') };
    if (!budget) return { said: word('notWritten') };

    return { said: amountOf(budget.amount, budget, locale.value), note: inOneLine([sentenceOf(budget.basis.label, locale.value), budget.source ? asWritten(budget.source) : null], locale.value) };
});
const facts = computed(() => {
    const { line } = props;
    const theme = props.themes.find(({ key }) => key === line.theme_key);

    return [
        { key: 'begins', said: line.starts_on ? formatDate(line.starts_on, locale.value) : null },
        { key: 'place', said: line.country ? countryName(line.country, locale.value) : null },
        { key: 'costs', ...cost.value },
        { key: 'forTheme', said: theme ? asWritten(theme.name) : null },
        { key: 'takes', said: line.means?.length ? formatList(line.means.map(asWritten), locale.value) : null },
        { key: 'saidOn', said: line.step.on ? inOneLine([formatDate(line.step.on, locale.value), line.step.by ? asWritten(line.step.by) : null], locale.value) : null },
    ].filter(({ said }) => said);
});
const way = computed(() => planAt(props.plan.id, { tab: 'work' }));
</script>

<template>
  <Tile v-bind="onSignal(isYours && isOpen)" class="full" :class="{ 'is-under': isUnder }" :title="title" :level="level" :wide="12" :grips="grips">
    <div class="full__of">
      <div>
        <p v-if="!isUnder" class="full__name"><bdi>{{ line.name }}</bdi></p>
        <p v-if="line.what" class="full__said"><bdi>{{ line.what }}</bdi></p>
        <p v-if="line.step.note" class="full__said"><bdi>{{ line.step.note }}</bdi></p>
        <dl class="full__first">
          <div><dt>{{ word('read.due') }}</dt><dd>{{ line.due_on ? isolateFigures(formatDate(line.due_on, locale)) : word('noDays') }}</dd></div>
          <div><dt>{{ word('read.by') }}</dt><dd>{{ line.person ? isolateFigures(asWritten(line.person.name)) : word('read.nobody') }}</dd></div>
        </dl>
        <ul v-if="stones.length > 0" class="full__stones" :aria-label="word('milestones')">
          <li v-for="stone in stones" :key="stone.key"><i :class="{ 'is-done': stone.isDone }" aria-hidden="true" /><span><bdi>{{ stone.name }}</bdi><small>{{ isolateFigures(stone.on) }}</small><small v-if="stone.even">{{ isolateFigures(stone.even) }}</small></span><strong v-if="stone.said">{{ stone.said }}</strong></li>
        </ul>
        <p v-if="waits" class="full__waits">{{ isolateFigures(word('waits', { names: waits })) }}</p>
        <p v-if="holds" class="full__waits">{{ isolateFigures(word('waitedFor', { names: holds })) }}</p>
        <p v-for="conflict in line.conflicts" :key="sentenceOf(conflict, locale)" class="full__waits">{{ isolateFigures(sentenceOf(conflict, locale)) }}</p>
      </div>
      <dl class="full__rest"><div v-for="fact in facts" :key="fact.key"><dt>{{ word(`read.${fact.key}`) }}</dt><dd>{{ isolateFigures(fact.said) }}<small v-if="fact.note">{{ isolateFigures(fact.note) }}</small></dd></div></dl>
    </div>
    <FoldedPart v-if="line.figures" :label="word('calculation')"><ProjectFigures :figures="line.figures" :name="line.name" /></FoldedPart>
    <div v-if="opens(way)" class="full__act"><UiButton :variant="isYours && isOpen ? 'primary' : 'secondary'" :to="way" :aria-label="t('strategy.plans.toPlanOf', { name: plan.name })">{{ t('strategy.plans.toPlan') }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.full { container-type: inline-size; }
.full p { margin: 0; }
.full .full__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.full .full__said { margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); }
.full dl { margin: 0; }
.full dt, .full small { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
.full small { display: block; }
.full dd { margin: 0; overflow-wrap: anywhere; }
.full__first { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3) var(--space-4); padding-block-start: var(--space-4); }
.full__first:first-child { padding-block-start: 0; }
.full__first dd { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.full__stones { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.full__stones li { display: grid; grid-template-columns: 14px minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.full__stones i { inline-size: 11px; block-size: 11px; rotate: 45deg; border: 2px solid currentcolor; }
.full__stones i.is-done { background: currentcolor; }
.full__stones strong { font-weight: var(--weight-name); }
.full .full__waits { margin-block-start: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.full__rest { display: grid; gap: var(--space-2); padding-block-start: var(--space-4); }
.full__rest div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); }
.full__rest dt { flex: none; }
.full__rest dd { font-size: var(--type-2); line-height: var(--leading-body); text-align: end; }
.full__act { display: flex; margin-block-start: auto; padding-block-start: var(--space-5); }
/* Under its row it has the whole width, and what is known of it stands beside what is said of it. */
@container (min-width: 40rem) {
    .is-under .full__of { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; gap: 0 var(--space-7); }
    .is-under .full__rest { padding-block-start: 0; }
}
</style>
