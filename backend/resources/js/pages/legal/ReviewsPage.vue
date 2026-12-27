<script setup>
/* The reviews the executives made of one legal entity together, the latest first, and asking for one. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import WorkspaceTabs from '../../components/legal/workspace/WorkspaceTabs.vue';
import { legalWorkspace as api } from '../../api/endpoints.js';
import { reviewPage, STATE_TONES } from '../../lib/executiveReviews.js';
import { formatDateRange, formatDateTime, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { said } from '../../lib/legalDuty.js';
import { useFollowing } from '../../composables/useBooks.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const { entityId } = useLegalEntity();
const list = useLegalList(api.reviews, []);
const { rows, meta, resource } = list;
useFollowing(resource, () => rows.value.some((review) => !review.is_over));

const words = (key, values) => t(`legal.workspace.reviews.${key}`, values);
const columns = computed(() => [
    { key: 'asked_at', label: words('when'), nowrap: true, primary: true },
    { key: 'conclusion', label: words('conclusion') },
    { key: 'cause', label: words('cause') },
    { key: 'period', label: words('period') },
    { key: 'state', label: words('state') },
]);

const asking = ref(false);
const fields = computed(() => {
    const { usual, least, most } = meta.value.days_ahead;
    const number = (days) => formatNumber(days, { locale: locale.value });

    return [
        { key: 'from', type: 'date', label: words('from'), hint: words('periodHint') },
        { key: 'to', type: 'date', label: words('to') },
        { key: 'days_ahead', type: 'number', label: words('days'), hint: words('daysHint', { least: number(least), most: number(most) }), start: String(usual) },
        ...(meta.value.may_have_words ? [{ key: 'with_words', type: 'yes_no', label: words('words'), hint: words('wordsHint'), start: 'no' }] : []),
    ];
});
const send = (body) => api.askForReview(entityId.value, body);
const open = ({ data }) => router.push(reviewPage(data));
</script>

<template>
  <LegalPage :title="t('legal.workspace.title')" :subtitle="t('legal.workspace.subtitle')" entity>
    <template #actions>
      <UiButton v-if="meta" @click="asking = true">{{ words('ask') }}</UiButton>
    </template>

    <WorkspaceTabs />
    <PageSection :title="words('title')" :subtitle="words('body')" framed>
      <ResourceState :resource="resource" :rows="5">
        <StateBlock v-if="rows.length === 0" state="empty" :title="words('none')" :body="words('noneBody')" :retryable="false" />
        <template v-else>
          <DataTable :columns="columns" :rows="rows" :row-to="reviewPage">
            <template #cell-asked_at="{ row }">
              <router-link :to="reviewPage(row)" class="when" @click.stop><bdi>{{ formatDateTime(row.asked_at, locale) }}</bdi></router-link>
            </template>
            <template #cell-conclusion="{ row }">{{ row.conclusion ? said(row.conclusion, locale) : words('notYet') }}</template>
            <template #cell-cause="{ row }">
              {{ said(row.cause, locale) }}
              <bdi v-if="row.cause.code === 'asked' && row.asked_by" class="quiet">{{ row.asked_by }}</bdi>
            </template>
            <template #cell-period="{ row }">{{ isolateFigures(formatDateRange(row.period.from, row.period.to, locale)) }}</template>
            <template #cell-state="{ row }"><StatusChip :tone="STATE_TONES[row.state.code]" :label="said(row.state, locale)" /></template>
          </DataTable>
          <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
        </template>
      </ResourceState>
    </PageSection>

    <ActForm
      v-if="meta"
      :open="asking"
      :title="words('askTitle')"
      :body="words('askBody')"
      :action="words('ask')"
      :fields="fields"
      :send="send"
      :said="words('asked')"
      @close="asking = false"
      @done="open"
    />
  </LegalPage>
</template>

<style scoped>
.when { font-weight: 500; color: var(--text); text-decoration: none; }
.when:hover { color: var(--brand-ink); text-decoration: underline; }
.quiet { display: block; font-size: var(--type-1); color: var(--text-muted); }
</style>
