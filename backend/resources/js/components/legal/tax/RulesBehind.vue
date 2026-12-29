<script setup>
/* The versions of the rules a working rests on, for the margin of the paper: each pack once, with the rules that were read from it. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rules: { type: Array, required: true } });

const { t, locale } = useI18n();
const packs = computed(() => props.rules.map((pack) => ({
    key: pack.version_id,
    name: t('legal.taxWork.working.rule', { pack: asWritten(inLocale(pack, 'title', locale.value)), version: asWritten(pack.version) }),
    rules: pack.rules.map((rule) => asWritten(inLocale(rule, 'title', locale.value))),
})));
</script>

<template>
  <h3>{{ t('legal.taxWork.working.rules') }}</h3>
  <section v-for="pack in packs" :key="pack.key">
    <p class="pack">{{ isolateFigures(pack.name) }}</p>
    <p v-for="rule in pack.rules" :key="rule">{{ isolateFigures(rule) }}</p>
  </section>
</template>

<style scoped>
h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
section { margin-block-end: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
p { margin: 0; }
.pack { font-weight: var(--weight-name); color: var(--text); }
</style>
