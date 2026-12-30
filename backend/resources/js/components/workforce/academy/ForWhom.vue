<script setup>
/* For whom something of the academy is, how it stands, and since when: the line under its name. */
import { computed } from 'vue';
import { forWhom } from '../../../lib/workforce/academy.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, says: { type: Array, default: () => [] } });
const { t, locale } = useI18n();
/** Facts are read as one sentence with the comma of the language; what is told in full words stands behind them. */
const lines = computed(() => [
    inOneLine([...props.says, forWhom(props.one.for, locale.value) ?? t('workforce.academy.everybody'), t('workforce.academy.version', { n: props.one.version })], locale.value),
    props.one.by_one_person ? t('workforce.academy.onePerson') : null, props.one.waits_for_another ? t('workforce.academy.anotherApproves') : null, props.one.ended_why === 'replaced' ? t('workforce.academy.replaced') : props.one.ended_why,
].filter(Boolean));
</script>

<template><p class="whom"><span v-for="line in lines" :key="line">{{ isolateFigures(line) }}</span></p></template>

<style scoped>
.whom { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
