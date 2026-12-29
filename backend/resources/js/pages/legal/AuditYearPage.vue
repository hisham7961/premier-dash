<script setup>
/* What every check said about one past year of a company's books. */
import { computed } from 'vue';
import AuditOutcomes from '../../components/legal/audit/AuditOutcomes.vue';
import ChecksSkyline from '../../components/legal/audit/ChecksSkyline.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RunProgress from '../../components/legal/audit/RunProgress.vue';
import Tile from '../../components/layout/Tile.vue';
import WorstChecks from '../../components/legal/audit/WorstChecks.vue';
import StateBlock from '../../components/StateBlock.vue';
import { isolateFigures } from '../../components/figureText.js';
import { useBooksOf, useHistoryRun } from '../../composables/useBooks.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { madeCount, outcomesOf, stretchLabel } from '../../lib/legalAudit.js';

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
const outcomes = computed(() => outcomesOf(stretch.value.checks));
/** Those of the most pressing kind that found anything. */
const worst = computed(() => ['urgent', 'notable', 'informational'].map((kind) => outcomes.value.found.filter(({ severity }) => severity === kind)).find((checks) => checks.length > 0) ?? []);
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle" whose :within="{ label: t('legal.audit.years.back'), query: address }">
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
        <Gripping form="step" :wide="8" :reach="120" :rows="[230, 160]">
          <template #lead="{ grips }">
            <Tile rank="lead" :wide="worst.length > 0 ? 8 : 12" :grips="worst.length > 0 ? grips : {}" :title="t('legal.audit.col.found')">
              <p class="lead big">{{ formatNumber(outcomes.found.length, { locale }) }}</p>
              <ChecksSkyline class="push" :checks="stretch.checks" :of="(check) => check.affected" :to="checkPage" />
            </Tile>
          </template>
          <template v-if="worst.length > 0" #beside="{ grips }">
            <!-- The most pressing of them. -->
            <Tile :hue="worst[0].severity === 'urgent' ? 'coral' : 'amber'" :grips="grips" :title="t(`legal.audit.severity.${worst[0].severity}`)">
              <WorstChecks class="push" :checks="worst" :of="(check) => check.affected" :to="checkPage" :most="5" />
            </Tile>
          </template>
        </Gripping>
        <AuditOutcomes
          :title="t('legal.audit.found')"
          :checks="stretch.checks"
          :withheld="run.withheld"
          counts="run"
          :to="checkPage"
          :company-id="run.company.id"
          :may-classify="history.data.value.may.classify"
        />
        <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.lead { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.push { margin-block-start: auto; padding-block-start: var(--space-4); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
