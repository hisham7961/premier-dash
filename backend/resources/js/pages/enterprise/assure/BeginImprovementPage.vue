<script setup>
/* What could be better, said by a person. It comes filled in where the center saw it, and nothing begins until it is sent. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import ResourceState from '../../../components/ResourceState.vue';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';
import { useWorth } from '../../../components/enterprise/assure/useWorth.js';

const { t } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const { query } = useRoute();
const router = useRouter();
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const worth = useWorth();
const read = useEnterpriseResource((ask) => ask('/improvements/choices'));
const offered = computed(() => read.data.value?.data ?? null);
const pick = (keys, from) => keys.map((value) => ({ value, label: word(`${from}.${value}`) }));
const isEstimated = ({ has_estimate: has }) => has === 'yes';
const fields = computed(() => [
    { key: 'title', type: 'text', label: word('title'), required: true, wide: true }, { key: 'kind', type: 'choice', label: word('kind'), required: true, options: pick(offered.value.kinds, 'kinds') }, { key: 'cause', type: 'choice', label: word('cause'), required: true, options: pick(offered.value.causes, 'causes') },
    { key: 'about', type: 'text', label: word('about'), hint: word('aboutHint'), required: true }, { key: 'area', type: 'choice', label: word('area'), required: true, options: pick(offered.value.areas, 'areas') },
    { key: 'from_day', type: 'date', label: word('fromDay'), required: true }, { key: 'until_day', type: 'date', label: word('untilDay'), required: true },
    { key: 'has_estimate', type: 'yes_no', label: word('hasEstimate'), wide: true }, ...worth.fields(isEstimated),
]);
const known = (value, some) => (some.includes(value) ? value : '');
const held = computed(() => ({
    title: String(query.title ?? ''), about: String(query.about ?? ''), kind: 'saving', cause: known(query.cause, offered.value.causes), area: known(query.area, offered.value.areas), ...worth.held(null, offered.value.currency),
}));

const form = ref(null);
const isKept = ref(false);
useUnsaved(() => !isKept.value && form.value?.changed() === true);
const send = ({ has_estimate: _, ...body }) => api.post('/improvements', worth.sent(body));
const done = ({ data }) => {
    isKept.value = true;
    router.push(`/enterprise/excellence/improvements/${data.id}?entity=${scope.value.id}`);
};
</script>

<template>
  <EnterprisePage :title="t('enterprise.assure.pages.begin')" :subtitle="word('beginSays')">
    <ResourceState :resource="read" :rows="8">
      <PlainForm v-if="offered" ref="form" :action="word('beginDo')" :fields="fields" :held="held" :send="send" :said="word('begun')" @done="done" />
    </ResourceState>
  </EnterprisePage>
</template>
