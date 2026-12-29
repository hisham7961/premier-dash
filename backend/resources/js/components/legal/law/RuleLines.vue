<script setup>
/*
 * Rules as clauses, one under the other: the name of the rule and what kind it is, what it says set large enough to be read first where it
 * is one short thing, and since when. Days all of them share are said once beneath.
 */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Versions of rules as `rules/in-force` sends them. */
    rules: { type: Array, required: true },
});
const { t, locale } = useI18n();

/** The first few of what it says. The rest is on its own page. */
const SAID = 3;
/** So short a value is a figure. */
const SHORT = 12;
const lines = computed(() => props.rules.map((one) => {
    const [first, ...rest] = one.gives.slice(0, SAID).map(({ label, value }) => ({ label: said(label, locale.value), value: asWritten(said(value, locale.value)) }));
    const isShort = first !== undefined && rest.length === 0 && first.value.length <= SHORT;

    return {
        key: one.version_id,
        to: { name: 'legal.rule', params: { version: one.version_id } },
        name: inLocale(one.rule, 'title', locale.value),
        kind: said(one.kind_name, locale.value),
        large: isShort ? first : null,
        says: isShort ? null : first === undefined ? t('legal.law.givesOnly') : inOneLine([first, ...rest].map((pair) => t('legal.law.pair', pair)), locale.value),
        days: daysCovered(one.effective_from, one.effective_to, { t, locale: locale.value }),
    };
}));
const usual = computed(() => theUsual(lines.value.map(({ days }) => days)));
</script>

<template>
  <ul class="rules">
    <li v-for="one in lines" :key="one.key" class="rule">
      <div class="rule__is">
        <OpenableName class="rule__name" :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName>
        <span class="rule__kind">{{ one.kind }}</span>
      </div>
      <p v-if="one.large" class="rule__large"><span>{{ one.large.label }}</span> <b class="num">{{ isolateFigures(one.large.value) }}</b></p>
      <p v-else class="rule__says">{{ isolateFigures(one.says) }}</p>
      <p v-if="one.days !== usual" class="rule__days">{{ isolateFigures(one.days) }}</p>
    </li>
  </ul>
  <ListNotes v-if="usual" :notes="[t(lines.every(({ days }) => days === usual) ? 'legal.frame.sameForAll' : 'legal.frame.sameForMost', { name: t('legal.source.applies'), value: usual })]" />
</template>

<style scoped>
.rules { margin: 0; padding: 0; list-style: none; }
.rule { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); align-items: baseline; gap: var(--space-1) var(--space-5); padding-block: var(--space-3); }
.rule + .rule { border-block-start: 1px solid var(--line); }
.rule__is { display: grid; gap: var(--space-1); }
.rule__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.rule__kind, .rule__days, .rule__large span { font-size: var(--type-1); color: var(--text-2); }
.rule p { margin: 0; }
.rule__says { font-size: var(--type-1); line-height: var(--leading-body); }
.rule__large b { font-size: var(--type-4); font-weight: var(--weight-figure); }
.rule__days { grid-column: 2; }
@media (max-width: 720px) { .rule { grid-template-columns: minmax(0, 1fr); } .rule__days { grid-column: auto; } }
</style>
