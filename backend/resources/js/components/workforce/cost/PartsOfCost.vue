<script setup>
/* An amount in its three parts, which are never told as one: what was charged, what is estimated, what is held. */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import { digitsFor, inDollars } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `spent` of the server. */
    spent: { type: Object, required: true },
});
const { t } = useI18n();
const PARTS = ['charged', 'estimated', 'held'];
const digits = computed(() => digitsFor(PARTS.map((key) => props.spent[key])));
const figures = computed(() => PARTS.map((key) => ({ key, label: t(`workforce.cost.parts.${key}`), metric: inDollars(props.spent[key], digits.value) })));
</script>

<template><FigureStrip :figures="figures" /></template>
