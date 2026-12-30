<script setup>
/*
 * What passes from a provider through one account to the company: a thread for each kind of data that was chosen, from where it
 * comes to where it goes. What came whole runs through. What is late or misses days runs on in dots behind the account, what
 * broke off and what is not read ends before it, and what never came is an outline.
 *
 *     <WhatPasses :from="{ name, to }" to="…" :its="health.evidence" />
 */
import { computed, useId } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Passing from '../../marks/Passing.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ from: { type: Object, required: true }, to: { type: String, required: true }, /** `evidence` of `GET accounts/{account}/health`. */ its: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.account.passes.${key}`);
const heading = useId();
const LOOKS = [['well', 'teal', 'whole'], ['late', 'amber', 'late'], ['with_holes', 'amber', 'gaps'], ['broken', 'coral', 'cut'], ['halted', 'amber', 'cut'], ['never', 'graphite', 'never']];
const kinds = computed(() => {
    const its = props.its;
    const said = { ...its, never: Math.max(0, its.streams - its.well - its.late - its.with_holes - its.broken - its.halted) };
    return LOOKS.map(([key, hue, look]) => ({ key, hue, look, count: said[key] ?? 0 })).filter(({ count }) => count > 0);
});

const n = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <div class="passes">
    <p class="ends"><span><OpenableLink :to="from.to">{{ from.name }}</OpenableLink></span><span><bdi>{{ to }}</bdi></span></p>
    <Passing :kinds="kinds" />
    <h3 :id="heading" class="heard">{{ word('kinds') }}</h3>
    <ul v-if="kinds.length > 0" class="key" :aria-labelledby="heading">
      <li v-for="one in kinds" :key="one.key" :class="[`hue-${one.hue}`, `is-${one.key}`]"><i aria-hidden="true" /><span>{{ word(one.key) }}</span><b class="num">{{ n(one.count) }}</b></li>
    </ul>
  </div>
</template>

<style scoped>
.passes { display: grid; gap: var(--space-2); min-inline-size: 0; }
.ends { display: flex; justify-content: space-between; gap: var(--space-5); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.ends > :last-child { text-align: end; }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 18px; border-block-start: 3px solid var(--hue); border-radius: var(--corner-pill); }
/* As it is drawn. */
.key .is-late i, .key .is-with_holes i { border-block-start-style: dotted; }
.key .is-never i { border-block-start-style: dashed; }
.key b { font-size: var(--type-3); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
