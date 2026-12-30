<script setup>
/* What an opportunity rests on: the signs with their days and method, what else speaks for and against it, and the law of the place. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceList from '../EvidenceList.vue';
import LawCard from '../LawCard.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { daysOf, sentencesOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf, STRENGTH_TONES } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['ask']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.basis.${key}`, values);
const signs = computed(() => props.one.signs.map((sign) => ({
    key: sign.id, name: inLocale(sign, 'title', locale.value), to: sign.link, state: labelOf(sign.strength, locale.value), tone: STRENGTH_TONES[sign.strength.value],
    about: [
        inLocale(sign, 'body', locale.value), inLocale(sign, 'method', locale.value),
        [sign.days ? word('days', { days: daysOf({ start: sign.days[0], end: sign.days[1] }, locale.value) }) : null, sign.data_as_of ? word('asOf', { when: formatDateTime(sign.data_as_of, locale.value) }) : word('seen', { day: formatDate(sign.seen_on, locale.value) })].filter(Boolean).join(' '),
        ...sentencesOf(sign.limitations, locale.value),
    ],
})));
</script>

<template>
  <CenterRegion :title="word('signs')" :subtitle="word('signsNote')">
    <RowList v-if="signs.length > 0" :rows="signs" />
    <NothingYet v-else :text="word('noSigns')" />
  </CenterRegion>
  <CenterRegion framed :title="word('evidence')">
    <template v-if="one.may.prepare" #actions><UiButton size="sm" @click="emit('ask', 'evidence')">{{ t('strategy.chances.form.evidence') }}</UiButton></template>
    <EvidenceList class="inside" :evidence="one.evidence" />
  </CenterRegion>
  <CenterRegion :title="word('law')" :subtitle="word('lawNote')"><LawCard :standing="one.law" :title="one.law.country ? word('lawOf', { country: countryName(one.law.country, locale) }) : null" /></CenterRegion>
</template>

<style scoped>
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: var(--space-1) var(--space-4) var(--space-2); } }
</style>
