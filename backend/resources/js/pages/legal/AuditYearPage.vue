<script setup>
/* What every check said about one past year of a company's books. */
import { computed } from 'vue';
import AuditOutcomes from '../../components/legal/audit/AuditOutcomes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RunProgress from '../../components/legal/audit/RunProgress.vue';
import StateBlock from '../../components/StateBlock.vue';
import WhoseRecord from '../../components/legal/WhoseRecord.vue';
import { isolateFigures } from '../../components/figureText.js';
import { useBooksOf, useHistoryRun } from '../../composables/useBooks.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { madeCount, stretchLabel } from '../../lib/legalAudit.js';

const { t, locale } = useI18n();
const year = useRecordId('year');
const { companyId, address } = useBooksOf();
const history = useHistoryRun(() => companyId.value);

const run = computed(() => history.data.value?.run ?? null);
const stretch = computed(() => run.value?.stretches.find(({ from }) => from.startsWith(year.value)) ?? null);

const subtitle = computed(() => (stretch.value === null ? null : isolateFigures(t('legal.audit.years.madeIn', {
    done: formatNumber(madeCount(stretch.value.checks), { locale: locale.value }),
    total: formatNumber(stretch.value.checks.length, { locale: locale.value }),
    company: run.value.company.name,
}))));

const title = computed(() => {
    const label = stretch.value === null ? year.value : stretchLabel(stretch.value, locale.value);

    return label === year.value ? t('legal.audit.years.one', { year: label }) : label;
});

const checkPage = (check) => ({ name: 'legal.audit.check', params: { check: check.check }, query: { ...address.value, company: run.value.company.id, year: year.value } });
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle">
    <WhoseRecord list="legal.audit" :label="t('legal.audit.years.back')" :query="{ ...address, view: 'years' }" />

    <RecordState :resource="history" :title="t('legal.audit.years.notHere')" :body="t('legal.audit.years.notHereBody')">
      <StateBlock
        v-if="stretch === null"
        state="empty"
        :title="t('legal.audit.years.notHere')"
        :body="t('legal.audit.years.notHereBody')"
        :retryable="false"
      />
      <template v-else>
        <RunProgress v-if="run.state === 'open'" :run="run" />
        <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>
        <AuditOutcomes
          :title="t('legal.audit.found')"
          :checks="stretch.checks"
          :withheld="run.withheld"
          counts="run"
          :to="checkPage"
          :company-id="run.company.id"
          :may-classify="history.data.value.may.classify"
        />
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.standing { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
