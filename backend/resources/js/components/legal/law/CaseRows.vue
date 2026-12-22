<script setup>
/* The cases a rule has to come out right in: what each expects, what it gave, and why it differed. */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ name, name_ar, expects, answered, passed, why: [{ en, ar }] }]` */
    cases: { type: Array, required: true },
});

const { t, locale } = useI18n();
const rows = computed(() => props.cases.map((one, index) => ({
    key: index,
    name: inLocale(one, 'name', locale.value),
    about: one.passed ? [t(`legal.law.expects.${one.expects}`)] : one.why.map((why) => ({ text: said(why, locale.value), tone: 'danger' })),
    state: t(one.passed ? 'legal.law.passed' : 'legal.law.failed'),
    tone: one.passed ? 'positive' : 'danger',
})));
</script>

<template><RowList :rows="rows" /></template>
