<script setup>
/*
 * The continuous audit of the books a legal entity answers for, and the law of its past periods.
 *
 * Three questions, one at a time: what is open in the books now, what the same checks say about every
 * year before, and what each past period should have come to in tax, or had to be filed, renewed or
 * registered, under the rules in force then.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AuditBooks from '../../components/legal/audit/AuditBooks.vue';
import AuditPeriods from '../../components/legal/audit/AuditPeriods.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import { useNamedBooks } from '../../composables/useBooks.js';
import { useI18n } from '../../i18n/index.js';

const VIEWS = ['now', 'years', 'periods'];

const { t } = useI18n();
const route = useRoute();
const router = useRouter();

useNamedBooks();

const view = computed(() => (VIEWS.includes(route.query.view) ? route.query.view : 'now'));
const options = computed(() => VIEWS.map((value) => ({ value, label: t(`legal.audit.view.${value}`) })));

const show = (chosen) => router.replace({ query: { ...route.query, view: chosen === 'now' ? undefined : chosen } });
</script>

<template>
  <LegalPage :title="t('legal.audit.title')" :subtitle="t('legal.audit.subtitle')" entity>
    <div><SegmentedTabs :model-value="view" :options="options" :aria-label="t('legal.audit.show')" @update:model-value="show" /></div>

    <AuditPeriods v-if="view === 'periods'" />
    <AuditBooks v-else :view="view" />
  </LegalPage>
</template>
