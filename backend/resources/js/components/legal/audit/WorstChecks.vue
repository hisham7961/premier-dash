<script setup>
/* The few checks to open first, each with how many it found, one press from its page. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ checks: { type: Array, required: true }, of: { type: Function, required: true }, to: { type: Function, required: true }, most: { type: Number, default: 3 } });
const { locale } = useI18n();
const shown = computed(() => [...props.checks].sort((a, b) => props.of(b) - props.of(a)).slice(0, props.most));
</script>

<template>
  <ul class="worst">
    <li v-for="check in shown" :key="check.check"><router-link :to="to(check)"><b>{{ isolateFigures(formatNumber(of(check), { locale })) }}</b><span>{{ inLanguage(locale, check.title, check.title_ar) }}</span></router-link></li>
  </ul>
</template>

<style scoped>
.worst { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.worst a { display: grid; grid-template-columns: minmax(1.6em, auto) minmax(0, 1fr); align-items: baseline; gap: var(--space-3); min-block-size: var(--reach); color: inherit; text-decoration: none; }
.worst a:hover span { text-decoration: underline; text-underline-offset: 4px; }
.worst b { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.worst span { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
</style>
