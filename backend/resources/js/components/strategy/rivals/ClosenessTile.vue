<script setup>
/* How near one of them is to us and what that is made of. */
import { computed } from 'vue';
import ScoreRose from '../ScoreRose.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({ rival: { type: Object, required: true }, grips: { type: Object, default: null } });
const { t, locale } = useI18n();
const isPhone = useNarrow('row');
const word = (key) => t(`strategy.rivals.overview.${key}`);
const nameOf = (key) => sentenceOf(props.rival.fit.parts.find((part) => part.key === key)?.label, locale.value) ?? key;
const notes = computed(() => [word('fitNote'), sentenceOf(props.rival.fit?.out_of_date, locale.value)].filter(Boolean));
</script>

<template><ScoreRose :title="word('fit')" :score="rival.fit" :none="word('noFit')" :name-of="nameOf" :confidence="rival.confidence" :notes="notes" :grips="grips" :size="isPhone ? 248 : 312" /></template>
