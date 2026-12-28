<script setup>
/*
 * What is withheld from one payment, how it was reached, and what a treaty changed about it. Of a
 * payment this entity receives, also what its own country gives back.
 *
 * A rate is never quoted without the rule it came from, and a payment with no approved rule has no
 * figures at all.
 */
import { computed } from 'vue';
import AnswerBlock from './AnswerBlock.vue';
import FactList from '../FactList.vue';
import ReliefHere from './ReliefHere.vue';
import { isolateFigures } from '../../figureText.js';
import { amountText, percentText } from '../../../lib/agreements.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ answer: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`legal.crossBorder.withhold.${key}`, values);

const figures = computed(() => {
    const { answer } = props;
    if (answer.gross === null) return [];

    const rate = (value) => (value === null ? null : word('rate', { rate: percentText(value) }));
    const hasRelief = answer.relief && Number(answer.relief.amount) !== 0;

    return [
        ['gross', null],
        ...(hasRelief ? [['withholding', rate(answer.domestic_rate)], ['relief', null]] : []),
        ['withheld', rate(answer.applied_rate)],
        ['net', null],
    ].filter(([key]) => answer[key]).map(([key, note]) => ({ key, label: word(`figure.${key}`), value: amountText(answer[key], locale.value), note: note && isolateFigures(note) }));
});

const treaty = computed(() => {
    const { treaty: one } = props.answer;
    if (!one?.standing) return [];

    return [
        one.standing === 'applied'
            ? word('treaty.applied', { title: asWritten(inLocale(one, 'title', locale.value)), v: asWritten(one.version_label), article: asWritten(one.article) })
            : word(`treaty.${one.standing}`),
        one.residence_relief?.method && word(`relief.${one.residence_relief.method}`, { article: asWritten(one.residence_relief.article) }),
    ].filter(Boolean);
});
const here = computed(() => props.answer.treaty?.residence_relief?.at_home ?? null);
</script>

<template>
  <AnswerBlock class="boxed" question="withholding" :answer="answer">
    <FactList v-if="figures.length > 0" class="figures" :facts="figures" />
    <p v-if="answer.figures_withheld" class="line">{{ t('legal.shared.estimatesWithheld') }}</p>
    <p v-for="line in treaty" :key="line" class="line">{{ isolateFigures(line) }}</p>
    <p class="line">{{ isolateFigures(word('asOf', { on: formatDate(answer.as_of, locale) })) }}</p>
    <ReliefHere v-if="here" :relief="here" />
  </AnswerBlock>
</template>

<style scoped>
/* It stands alone in a box that has its own padding. */
.boxed { padding-inline: 0; }
.figures { max-width: 40rem; margin-block-start: var(--space-2); }
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
