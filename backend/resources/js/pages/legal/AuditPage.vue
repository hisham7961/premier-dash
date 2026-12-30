<script setup>
/*
 * The continuous audit of the books a legal entity answers for, and the law of its past periods.
 *
 * Three questions, one at a time: what is open in the books now, what the same checks say about every
 * year before, and what each past period should have come to in tax, or had to be filed, renewed or
 * registered, under the rules in force then. A company that is not on Odoo has its own books checked
 * over any days, so there the first is the second.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AuditBooks from '../../components/legal/audit/AuditBooks.vue';
import AuditPeriods from '../../components/legal/audit/AuditPeriods.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OwnChecks from '../../components/legal/audit/OwnChecks.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import { useNamedBooks } from '../../composables/useBooks.js';
import { useI18n } from '../../i18n/index.js';
import { isNotOnOdoo } from '../../lib/legalEntities.js';

const VIEWS = ['now', 'years', 'periods'];

const { t } = useI18n();
const route = useRoute();
const router = useRouter();

const { entity } = useNamedBooks();

const ofItsOwn = computed(() => isNotOnOdoo(entity.value));
const views = computed(() => (ofItsOwn.value ? VIEWS.filter((value) => value !== 'years') : VIEWS));
const view = computed(() => (views.value.includes(route.query.view) ? route.query.view : 'now'));
const options = computed(() => views.value.map((value) => ({ value, label: t(`legal.audit.view.${value}`) })));

const show = (chosen) => router.replace({ query: { ...route.query, view: chosen === 'now' ? undefined : chosen } });
</script>

<template>
  <LegalPage :title="t('legal.audit.title')" :subtitle="t('legal.audit.subtitle')" entity>
    <!-- What is looked at, and over which days: one row, so that the answer begins under it. -->
    <div class="top"><SegmentedTabs :model-value="view" :options="options" :aria-label="t('legal.audit.show')" @update:model-value="show" /><div id="audit-days" class="top__days" /></div>

    <AuditPeriods v-if="view === 'periods'" />
    <OwnChecks v-else-if="ofItsOwn" />
    <AuditBooks v-else :view="view" />
  </LegalPage>
</template>

<style scoped>
.top { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.top > * { min-width: 0; }
.top__days { flex: 0 1 23rem; }
.top__days:empty { display: none; }
@media (max-width: 899px) { .top__days { flex: 1 1 100%; } }
</style>
