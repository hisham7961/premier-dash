<script setup>
/* Why an opportunity could be ours: what somebody said for it, what the profile says, the offers it is about, and who found it when. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceSide from './ChanceSide.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** The side "why it fits", once somebody wrote it. */
    fit: { type: Object, default: null },
});
defineEmits(['judge']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.says.${key}`, values);
/** Named here only where no reason names them. */
const offers = computed(() => (props.one.why_us.some(({ key }) => key === 'strategy_chances.why_us.offer') ? null : formatList(props.one.offers.map((offer) => asWritten(inLocale(offer, 'name', locale.value))), locale.value)));
const found = computed(() => `${t('strategy.chances.standing.found')}: ${t(`strategy.chances.standing.foundBy.${props.one.found_by}`, { day: formatDate(props.one.found_on, locale.value) })}`);
</script>

<template>
  <CenterRegion :title="word('why')">
    <ChanceSide v-if="fit" class="fit" :side="fit" :may-judge="one.may.prepare && fit.its.state !== 'withheld'" @judge="$emit('judge', $event)" />
    <SaidLines v-if="one.why_us.length > 0" :said="one.why_us" />
    <p v-else class="note">{{ word('noWhy') }}</p>
    <p v-if="offers" class="note">{{ word('offers', { names: offers }) }}</p>
    <p class="note">{{ isolateFigures(found) }}</p>
  </CenterRegion>
</template>

<style scoped>
.fit { margin-block-end: var(--space-4); }
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
