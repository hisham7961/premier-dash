<script setup>
/*
 * The checks one result, or the work before it, went through. What does not hold or has something to say is in
 * sight with its reason; those that hold stand behind a line that counts them, and what did not apply is named last.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import StateMark from './StateMark.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { markOf, speaksUp } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, name_ar, how, how_ar, state, severity, why, saw }]` */
    checks: { type: Array, required: true },
    /** Keys of those a person set aside. */
    aside: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.checks.${key}`, values);
const open = computed(() => props.checks.filter(speaksUp).sort((one, other) => (one.state.code === other.state.code ? 0 : one.state.code === 'failed' ? -1 : 1)));
const holding = computed(() => props.checks.filter(({ state }) => state.code === 'passed'));
const without = computed(() => props.checks.filter(({ state }) => state.code === 'not_applicable'));
const says = (one) => [
    saidIn(one.why, locale.value) ?? inLocale(one, 'how', locale.value),
    one.saw?.compared > 0 ? word('compared', { n: one.saw.compared, same: one.saw.agreed }) : null,
    props.aside.includes(one.key) ? word('wasSetAside') : null,
].filter(Boolean).join(' ');
</script>

<template>
  <div class="checks">
    <p v-if="checks.length === 0" class="checks__none">{{ word('none') }}</p>
    <p v-else-if="open.length === 0" class="checks__all"><StateMark :told="{ tone: 'positive', icon: 'check', en: t('workforce.quality.checks.allHold'), ar: t('workforce.quality.checks.allHold') }" /></p>
    <ul v-if="open.length > 0">
      <li v-for="one in open" :key="one.key">
        <span class="checks__name">{{ inLocale(one, 'name', locale) }}</span><StateMark :told="markOf('check', one.state)" />
        <p>{{ isolateFigures(says(one)) }}</p>
      </li>
    </ul>
    <FoldedPart v-if="holding.length > 0" :label="tn('workforce.quality.checks.hold', holding.length)">
      <ul><li v-for="one in holding" :key="one.key"><span class="checks__name">{{ inLocale(one, 'name', locale) }}</span><p>{{ isolateFigures(says(one)) }}</p></li></ul>
    </FoldedPart>
    <FoldedPart v-if="without.length > 0" :label="tn('workforce.quality.checks.apart', without.length)">
      <ul><li v-for="one in without" :key="one.key"><span class="checks__name">{{ inLocale(one, 'name', locale) }}</span><p>{{ isolateFigures(says(one)) }}</p></li></ul>
    </FoldedPart>
  </div>
</template>

<style scoped>
.checks { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.checks ul { list-style: none; margin: 0; padding: 0; }
.checks li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-3); padding: var(--space-2) 0; border-block-end: 1px solid var(--border); }
.checks li:last-child { border-block-end: 0; }
.checks__name { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; }
.checks p { margin: 0; }
.checks li p { flex: 1 0 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.checks__none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
