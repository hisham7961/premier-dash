<script setup>
/*
 * What each thing the companies in view do brings them in each place, a line for an activity, a
 * company and a place.
 *
 * An activity no approved rule names keeps its line and has no counts, as a place without rules has
 * none: a nought would say that it brings nothing.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import StatusChip from '../../StatusChip.vue';
import { duties as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { formatNumber } from '../../../lib/format.js';
import { linesByActivity, OTHER_ANSWERS } from '../../../lib/whatApplies.js';

const props = defineProps({
    /** The place and the activity the page is narrowed to, as the parameters of a request. */
    view: { type: Object, required: true },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.byActivity(props.view, signal), () => JSON.stringify(props.view));

const lines = computed(() => (found.data.value ? linesByActivity(found.data.value, { t, locale: locale.value }) : []));
const isNarrowed = computed(() => Object.keys(props.view).length > 0);

const ANSWERS = ['yes', ...OTHER_ANSWERS];
const columns = computed(() => [
    { key: 'what', label: t('legal.applies.activity'), primary: true, prose: true },
    { key: 'companyName', label: t('legal.applies.company') },
    { key: 'where', label: t('legal.applies.place') },
    ...ANSWERS.map((key) => ({ key, label: t(`legal.applies.columns.${key}`), numeric: true })),
]);
</script>

<template>
  <PageSection :title="t('legal.applies.byActivity')" :subtitle="t('legal.applies.byActivityNote')" framed>
    <ResourceState :resource="found" :rows="4">
      <StateBlock
        v-if="lines.length === 0"
        state="empty"
        :title="isNarrowed ? null : t('legal.applies.noActivity')"
        :body="t(isNarrowed ? 'legal.view.nothing' : 'legal.applies.noActivityBody')"
        :retryable="false"
      />
      <DataTable v-else :columns="columns" :rows="lines">
        <template #cell-what="{ row }">
          <router-link :to="row.to" class="name"><bdi>{{ row.what }}</bdi></router-link>
          <span v-if="row.about" class="under">{{ row.about }}</span>
          <span v-if="!row.isKnown" class="under"><StatusChip tone="warning" :label="t(`legal.industries.reason.${row.research}`)" /></span>
        </template>
        <template v-for="key in ANSWERS" :key="key" #[`cell-${key}`]="{ row, value }">
          <span :class="{ quiet: !row.isKnown || value === 0 }">{{ row.isKnown ? formatNumber(value, { locale }) : '—' }}</span>
        </template>
      </DataTable>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.name { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.name:hover { text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
</style>
