<script setup>
/* How the reader is drawn in every office they are a colleague of. They choose it themselves, once for all of them. */
import { computed, ref, watch } from 'vue';
import LookForm from '../../../components/workforce/arrange/LookForm.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.look.${key}`, values);
const mine = useWorkforceApi('mine');
const read = useWorkforceResource((ask) => ask('/look'), { of: 'mine' });
const told = ref(null);
watch(read.data, (answer) => { if (answer) told.value = answer.data; }, { immediate: true });
const offices = computed(() => told.value?.offices ?? []);
const differs = computed(() => new Set(offices.value.map(({ look }) => JSON.stringify([look.cast, look.cloth, look.accent]))).size > 1);
const note = computed(() => [
    word('mine', { offices: formatList(offices.value.map(({ office }) => asWritten(inLocale(office, 'name', locale.value))), locale.value) }),
    offices.value.every(({ chosen }) => !chosen) && word('notChosen'), differs.value && word('differs'),
].filter(Boolean).join(' '));
const save = async (look) => { told.value = (await mine.put('/look', { look })).data; };
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.myLook')" :subtitle="word('mineSubtitle')">
    <WorkforceRegion :title="t('workforce.arrange.pages.myLook')" quiet :plain="offices.length > 0" :resource="read" :is-empty="() => offices.length === 0" :empty="word('nowhere')">
      <LookForm v-if="offices.length > 0" :look="offices[0].look" being="human" :name="inLocale(told.who, 'name', locale)" :note="note" :save="save" />
    </WorkforceRegion>
  </WorkforcePage>
</template>
