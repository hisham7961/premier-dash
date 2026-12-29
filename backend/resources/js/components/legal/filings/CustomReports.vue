<script setup>
/* The reports people here put together for an authority that asks for its own layout. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CustomReportForm from './CustomReportForm.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { customReports as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useReportForm } from '../../../composables/useReportForm.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { madeOf, periodWords } from '../../../lib/customReports.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const page = (id) => ({ name: 'legal.filing.report', params: { report: id } });

const list = useCompanyResource((signal) => api.list(signal));
const { dialog, opening, ask } = useReportForm((answer) => router.push(page(answer.data.id)));

const rows = computed(() => (list.data.value?.data ?? []).map((report) => {
    const words = { t, locale: locale.value };

    return {
        key: report.id,
        name: report.name,
        to: page(report.id),
        about: [
            report.description && asWritten(report.description),
            t('legal.filing.reports.shows', { what: madeOf(report, words), period: periodWords(report, words) }),
            report.mine ? t(report.shared ? 'legal.filing.reports.shared' : 'legal.filing.reports.onlyYou') : t('legal.filing.reports.sharedBy', { name: asWritten(report.author) }),
            ...report.problems.map((one) => ({ text: inLocale(one, 'message', locale.value), tone: 'danger' })),
        ],
        state: report.may_be_run ? null : t('legal.filing.reports.stopped'),
        tone: 'warning',
    };
}));
</script>

<template>
  <Sheet :title="t('legal.filing.reports.own')" :notes="[t('legal.filing.reports.ownNote')]">
    <template v-if="rows.length > 0" #acts>
      <UiButton size="sm" :loading="opening !== null" @click="ask()">{{ t('legal.filing.reports.make') }}</UiButton>
    </template>
    <SheetPart><ResourceState :resource="list" :rows="2">
      <RowList bare v-if="rows.length > 0" :rows="rows" />
      <NothingYet v-else :text="t('legal.filing.reports.ownNone')">
        <UiButton size="sm" :loading="opening !== null" @click="ask()">{{ t('legal.filing.reports.make') }}</UiButton>
      </NothingYet>
    </ResourceState></SheetPart>

    <CustomReportForm :dialog="dialog" />
  </Sheet>
</template>
