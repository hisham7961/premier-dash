<script setup>
/* How an employee looks in the office, chosen before the figure itself. Whoever arranges the office chooses it. */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import LookForm from '../../../components/workforce/arrange/LookForm.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.look.${key}`, values);
const id = Number(useRoute().params.deployment);
const office = useWorkforceApi();
const read = useWorkforceResource((ask) => ask(`/deployments/${id}`));
const one = ref(null);
watch(read.data, (answer) => { if (answer) one.value = answer.data; }, { immediate: true });
const name = computed(() => inLocale(one.value, 'name', locale.value));
const save = async (look) => { one.value = { ...one.value, ...(await office.put(`/deployments/${id}/look`, { lock_version: one.value.lock_version, look })).data }; };
</script>

<template>
  <WorkforcePage :title="one ? word('of', { name }) : t('workforce.arrange.pages.look')" :subtitle="one ? inLocale(one, 'title', locale) : null" :whose="name">
    <LookForm v-if="one" :look="one.look" :name="name" :note="word(one.kind === 'shared' ? 'shared' : 'employee')" :save="save" />
    <RecordState v-else :resource="read" :title="word('gone')" :body="word('goneBody')" />
  </WorkforcePage>
</template>
