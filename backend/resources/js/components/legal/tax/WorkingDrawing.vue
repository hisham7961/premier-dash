<script setup>
/*
 * What a tax was made of, as the way to its last total: the totals it adds and takes off, or the lines where there is one total
 * alone. One line taken at one rate is drawn as what it is: so many of every hundred. Too many steps to be read have no drawing, and
 * the lines beneath show their sizes.
 */
import { computed } from 'vue';
import RateOfBase from './RateOfBase.vue';
import Waterfall from '../../charts/Waterfall.vue';
import { wayOf } from '../../../lib/taxWorking.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ working: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`legal.taxWork.working.${key}`);
const way = computed(() => wayOf(props.working, locale.value));
</script>

<template>
  <Waterfall v-if="way.steps.length > 0" :steps="way.steps" :label="word('lead')" :currency="way.currency" :decimals="way.decimals" :height="240" />
  <RateOfBase v-else-if="way.only" :rate="way.only.percent" :name="way.only.name" :base="way.only.base" />
</template>
