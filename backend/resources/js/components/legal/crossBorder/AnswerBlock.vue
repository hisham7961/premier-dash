<script setup>
/*
 * What the approved rules made of one question: the answer, how far it is settled, why not where it
 * is not, whose it is to settle, and behind a disclosure the rules that were asked and what they
 * read.
 *
 * A question nobody has asked, a question with no answer and an answer that needs a person are three
 * different things and say so.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { answerTone, conclusionText, outcomeText, valueText } from '../../../lib/crossBorder.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    question: { type: String, required: true },
    answer: { type: Object, default: null },
    /** It stands in a window of its own: no ground, and the answer large. */
    bare: { type: Boolean, default: false },
    /** The piece it stands in is called after the question, and it is not said again. */
    unnamed: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const say = computed(() => ({ t, locale: locale.value }));

const outcome = computed(() => (props.answer ? outcomeText(props.answer, say.value) ?? t('legal.crossBorder.answer.notSettled') : null));
const read = computed(() => (props.answer?.facts_used ?? []).map((fact, index) => ({
    key: `${fact.field}-${index}`,
    field: t(`legal.crossBorder.field.${fact.field}`),
    value: fact.masked ? t('legal.shared.withheld') : valueText(fact.field, fact.value, say.value),
})));

const ruleLine = (rule) => [
    t('legal.crossBorder.answer.ruleIn', { place: inLocale(rule.jurisdiction, 'name', locale.value), v: asWritten(rule.version_label) }),
    t(`legal.crossBorder.answer.said.${rule.answer}`),
];
</script>

<template>
  <section class="answer" :class="{ 'answer--bare': bare, 'answer--unnamed': unnamed }">
    <header class="answer__head">
      <h3 v-if="!unnamed" class="answer__question">{{ t(`legal.crossBorder.answer.question.${question}`) }}</h3>
      <StatusChip v-if="answer" :tone="answerTone(answer)" :label="t(`legal.crossBorder.answer.status.${answer.status}`)" />
    </header>

    <p v-if="!answer" class="answer__none">{{ t('legal.crossBorder.answer.notAsked') }}</p>
    <template v-else>
      <p class="answer__outcome" :class="{ 'answer__outcome--open': answer.outcome === null }">{{ isolateFigures(outcome) }}</p>
      <ul v-if="answer.reasons.length > 0" class="answer__reasons">
        <li v-for="reason in answer.reasons" :key="reason.key">{{ isolateFigures(inLocale(reason, 'text', locale)) }}</li>
      </ul>
      <p v-if="answer.conclusion" class="answer__reasons">
        <strong>{{ t('legal.crossBorder.answer.concluded') }}</strong>
        {{ conclusionText(question, answer.conclusion.says, { t }) }}
        <span class="answer__why"><bdi>{{ answer.conclusion.why }}</bdi></span>
      </p>
      <p v-else-if="answer.reviewer" class="answer__whom">
        {{ t('legal.crossBorder.answer.forWhom', { permission: inLocale(answer.reviewer, 'label', locale) }) }}
      </p>
      <slot />

      <details class="answer__trace">
        <summary>{{ t('legal.crossBorder.answer.rules') }}</summary>
        <p v-if="answer.rules.length === 0">{{ t('legal.crossBorder.answer.noRules') }}</p>
        <ul class="trace">
          <li v-for="(rule, index) in answer.rules" :key="`${rule.rule_version_id}-${index}`">
            <bdi class="trace__name">{{ inLocale(rule, 'title', locale) }}</bdi>
            <span v-for="line in ruleLine(rule)" :key="line" class="trace__line">{{ isolateFigures(line) }}</span>
            <span v-if="rule.names" class="trace__line">{{ t('legal.crossBorder.answer.ruleNames', { names: asWritten(rule.names) }) }}</span>
            <span v-for="gap in rule.gaps" :key="gap.input" class="trace__line">{{ inLocale(gap, 'text', locale) }}</span>
          </li>
        </ul>
        <template v-if="read.length > 0">
          <h4>{{ t('legal.crossBorder.answer.read') }}</h4>
          <dl class="read">
            <div v-for="row in read" :key="row.key"><dt>{{ row.field }}</dt><dd><bdi>{{ isolateFigures(row.value ?? '') }}</bdi></dd></div>
          </dl>
        </template>
        <p class="trace__line">{{ isolateFigures(t('legal.crossBorder.answer.asOf', { on: formatDate(answer.as_of, locale) })) }}</p>
      </details>
    </template>
  </section>
</template>

<style scoped>
.answer { padding: var(--space-4) var(--space-4); background: var(--surface); }
.answer__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.answer__question { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.answer__outcome { margin: var(--space-1) 0 0; font-size: var(--type-3); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.answer__outcome--open { color: var(--text-muted); }
.answer__none { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer__reasons { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.answer__why { display: block; color: var(--text-muted); }
.answer__whom { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.answer__trace { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer__trace > summary { font-weight: 500; cursor: pointer; }
.answer__trace > summary:hover { color: var(--text); }
.answer__trace p { margin: var(--space-2) 0 0; }
.trace { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.trace__name { font-weight: 500; color: var(--text); }
.trace__line { display: block; }
h4 { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; }
.read { display: grid; gap: 0 var(--space-6); margin: 0; }
.read div { display: flex; justify-content: space-between; gap: var(--space-3); padding-block: var(--space-1); }
.read dd { margin: 0; color: var(--text); text-align: end; }
@media (min-width: 900px) { .read { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.answer--bare { padding: 0; background: none; }
.answer--bare .answer__outcome { margin-block-start: var(--space-3); font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); }
.answer--bare :is(.answer__reasons, .answer__whom, .answer__trace, .answer__why, .answer__none, .answer__question) { color: inherit; }
.answer--unnamed .answer__head { justify-content: flex-start; }
.answer--unnamed .answer__outcome { margin-block-start: var(--space-2); }
</style>
