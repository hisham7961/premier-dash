<script setup>
/* The reviews the executives made of one legal entity together, the latest first, and asking for one. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LegalRegister from '../../components/legal/LegalRegister.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NameCell from '../../components/legal/NameCell.vue';
import StatusChip from '../../components/StatusChip.vue';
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
import { useUsualState } from '../../composables/useUsualState.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const { entityId } = useLegalEntity();
const list = useLegalList(api.reviews, []);
const { rows, meta, resource } = list;
useFollowing(resource, () => rows.value.some((review) => !review.is_over));

/** A review that ended is what every row should be, so that is said once under them. */
const stateOf = (review) => ({ state: said(review.state, locale.value), tone: STATE_TONES[review.state.code] });
const { isSaid, usual } = useUsualState(() => rows.value.map(stateOf));

const words = (key, values) => t(`legal.workspace.reviews.${key}`, values);
const columns = computed(() => [
    { key: 'asked_at', label: words('when'), nowrap: true, primary: true },
    { key: 'conclusion', label: words('conclusion') },
    { key: 'period', label: words('period') },
    ...(rows.value.some((row) => isSaid(stateOf(row))) ? [{ key: 'state', label: words('state') }] : []),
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
    <WorkspaceTabs />
    <LegalRegister :list="list" :noun="words('title')" :notes="[words('body')]" :none="words('none')" :nothing="words('noneBody')">
      <template v-if="meta" #acts><UiButton variant="primary" @click="asking = true">{{ words('ask') }}</UiButton></template>
      <template #default>
        <DataTable :columns="columns" :rows="rows" :row-to="reviewPage">
          <template #cell-asked_at="{ row }">
            <NameCell :to="reviewPage(row)" :name="formatDateTime(row.asked_at, locale)" :under="[said(row.cause, locale), row.cause.code === 'asked' ? row.asked_by : null]" />
          </template>
          <template #cell-conclusion="{ row }">{{ row.conclusion ? said(row.conclusion, locale) : words('notYet') }}</template>
          <template #cell-period="{ row }">{{ isolateFigures(formatDateRange(row.period.from, row.period.to, locale)) }}</template>
          <template #cell-state="{ row }"><StatusChip v-if="isSaid(stateOf(row))" :tone="STATE_TONES[row.state.code]" :label="said(row.state, locale)" /><span v-else class="sr-only">{{ said(row.state, locale) }}</span></template>
        </DataTable>
        <ListNotes :notes="usual" />
      </template>
    </LegalRegister>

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
