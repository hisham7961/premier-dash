<script setup>
/*
 * A source that was given to this company out of an account another one holds: what is read of it. Whose account it is,
 * is not said.
 *
 * Three boxes of the same size stood under each other, so nothing on the page was first. What is read of it is the
 * question the page is opened with, and it now stands in the one sheet, with the runs and the rows that were refused
 * as its later parts rather than as sheets of their own.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import RefusedList from '../../../components/enterprise/connect/RefusedList.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RunList from '../../../components/enterprise/connect/RunList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import { inLanguage } from '../../../lib/legalWords.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.${key}`);
const route = useRoute();
const told = useEnterpriseResource((ask) => ask(`/sources/${route.params.source}`), { also: () => route.params.source });
const source = computed(() => told.data.value?.data ?? null);
const facts = computed(() => [
    { key: 'kind', label: word('stops.what'), value: inLanguage(locale.value, source.value.kind_label, source.value.kind_label_ar), sentence: true },
    { key: 'key', label: word('source.key'), value: source.value.key, mono: true }, { key: 'currency', label: word('steps.currency'), value: source.value.currency }, { key: 'zone', label: word('steps.zone'), value: source.value.zone },
    { key: 'held', label: word('account.heldBack'), value: inLanguage(locale.value, source.value.held_back_why, source.value.held_back_why_ar), sentence: true },
]);
</script>

<template>
  <ResourceState :resource="told" :rows="6" page>
    <EnterprisePage :title="source.name" :subtitle="source.account === null ? word('source.subtitle') : null">
      <FactList :facts="facts" class="facts" />
      <Sheet :title="word('account.parts.reading')">
        <SheetPart><StreamList :source="source" /></SheetPart>
        <SheetPart :title="word('account.parts.runs')"><RunList :of="{ source: source.id }" /></SheetPart>
        <SheetPart :title="word('account.parts.refused')"><RefusedList :of="{ source: source.id }" /></SheetPart>
      </Sheet>
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.facts { max-width: 40rem; }
</style>
