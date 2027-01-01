<script setup>
/*
 * One agreement between related parties: what stands behind it, what it came to over a period, and
 * what is withheld when it is paid.
 *
 * The figures are worked out from the terms and from what was recorded under them. None of them is
 * posted, and none of them is a figure from the books.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import EvidenceTable from '../../components/legal/crossBorder/EvidenceTable.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Desk from '../../components/legal/Desk.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Paper from '../../components/legal/Paper.vue';
import FactList from '../../components/legal/FactList.vue';
import LifeSpan from '../../components/legal/LifeSpan.vue';
import RecordLead from '../../components/legal/RecordLead.vue';
import RecordState from '../../components/legal/RecordState.vue';
import UiButton from '../../components/UiButton.vue';
import WithholdingAnswer from '../../components/legal/crossBorder/WithholdingAnswer.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useRecordResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useAgreementActs } from '../../components/legal/crossBorder/useAgreementActs.js';
import { isAvailable } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { PAID_UNDER, agreementName, percentText, termFacts } from '../../lib/agreements.js';
import { asFigure } from '../../lib/crossBorder.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { periodText } from '../../lib/records.js';

const route = useRoute();
const { t, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
/** What to hold back from a payment is a tax calculation, and kept as one. */
const mayWorkOut = computed(() => auth.can('tax.prepare_calculations'));
const word = (key, values) => t(`legal.crossBorder.agreement.${key}`, values);

const id = computed(() => Number(route.params.id));
const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const span = () => ({ from: period.value.from, to: period.value.to });
const resource = useRecordResource((entity, signal) => api.agreement(entity, id.value, span(), signal), () => `${id.value}-${period.value.key}`);
const one = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useAgreementActs(dialog, entityId);

const title = computed(() => (one.value ? asWritten(agreementName(one.value, t)) : t('legal.crossBorder.title')));
const partyName = (party) => party?.name ?? t('legal.crossBorder.party.withheld');

/** With whom, in the head. What kind of agreement it is stands over its name there. */
const under = computed(() => (one.value?.party ? partyName(one.value.party) : null));
const facts = computed(() => [
    { key: 'side', label: word('sideLabel'), value: word(`side.${one.value.our_side}`) },
    { key: 'covers', label: word('covers'), value: one.value.covers },
    { key: 'dates', label: t('legal.crossBorder.pricing.period'), value: periodText(one.value, { t, locale: locale.value }) },
    ...termFacts(one.value, { t, locale: locale.value }),
]);

const worked = computed(() => one.value.worked_out);
const figures = computed(() => [
    { key: 'total', label: word(`total.${one.value.kind}`), metric: worked.value.total },
    ...(worked.value.outstanding ? [{ key: 'outstanding', label: word('outstanding'), metric: worked.value.outstanding }] : []),
]);

/** What it came to leads as soon as it can be measured. Until then the page is led by where the agreement stands, and says why there is no figure. */
const cameTo = computed(() => figures.value.find(({ metric }) => isAvailable(metric)) ?? null);
const others = computed(() => figures.value.filter((figure) => figure !== cameTo.value));

const steps = computed(() => (worked.value.stretches.length > 0 ? {
    columns: [
        { key: 'when', label: word('stretch'), primary: true, nowrap: true },
        { key: 'days', label: word('days'), numeric: true },
        { key: 'balance', label: word('owed'), numeric: true, nowrap: true },
        { key: 'amount', label: word('interest'), numeric: true, nowrap: true },
    ],
    rows: worked.value.stretches.map((row) => ({ ...row, key: row.from, amount: row.interest })),
} : {
    columns: [
        { key: 'when', label: word('forPeriod'), primary: true, nowrap: true },
        { key: 'balance', label: word('base'), numeric: true, nowrap: true },
        { key: 'amount', label: word('charge'), numeric: true, nowrap: true },
    ],
    rows: worked.value.charges.map((row) => ({ ...row, key: row.entry_id, from: row.period_from ?? row.on, to: row.period_to ?? row.on, balance: row.base, amount: row.charge })),
}));

const entryColumns = computed(() => [
    { key: 'kind', label: word('entry'), primary: true },
    { key: 'on', label: t('legal.shared.date'), nowrap: true },
    ...(one.value.amounts_withheld ? [] : [{ key: 'amount', label: t('legal.crossBorder.supply.amount'), numeric: true, nowrap: true }]),
    ...(one.value.kind === 'shared_expense' ? [{ key: 'shares', label: word('shares') }] : []),
    ...(mayWrite.value ? [{ key: 'act', label: '' }] : []),
]);
const shareName = (share) => (share.party ? partyName(share.party) : word('oursShare'));

const notes = computed(() => [
    one.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
    inLocale(resource.data.value.meta, 'note', locale.value),
].filter(Boolean));
</script>

<template>
  <LegalPage parted :title="title" :record="one ? word(`kind.${one.kind}`) : word('name')" :under="under" entity period>
    <template v-if="one && mayWrite" #actions>
      <UiButton size="sm" :loading="opening === 'change'" @click="acts.change(one)">{{ word('change') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <RecordState :resource="resource" :title="word('missingTitle')" :body="word('missingBody')">
      <RecordLead
        :label="cameTo ? cameTo.label : word('standing')"
        :metric="cameTo?.metric"
        kind="money"
        :statement="cameTo ? null : word(`status.${one.status}`)"
        :standing-title="t('legal.folder.lacksOne')"
        :stands-in="one.missing.length === 0 ? null : mayWrite ? 'lime' : 'amber'"
      >
        <template #answer>
          <p v-if="cameTo" class="stands__of">{{ word('standing') }}</p>
          <p v-if="cameTo" class="stands">{{ word(`status.${one.status}`) }}</p>
          <!-- What it lacks is told once, in the corner with the act that mends it. -->
          <template v-if="one.missing.length === 0"><p v-for="reason in one.reasons" :key="reason.text">{{ isolateFigures(inLocale(reason, 'text', locale)) }}</p></template>
        </template>
        <template #facts>
          <dl v-if="others.length > 0" class="worth"><div v-for="figure in others" :key="figure.key"><dt>{{ figure.label }}</dt><dd><FigureText :metric="figure.metric" kind="money" reason /></dd></div></dl>
          <p v-if="worked.total.basis && steps.rows.length === 0">{{ isolateFigures(inLocale(worked.total, 'basis', locale)) }}</p>
        </template>
        <template v-if="one.effective_to" #default><LifeSpan :from="one.effective_from" :to="one.effective_to" :first-name="t('legal.room.from')" :last-name="t('legal.room.until')" /></template>
        <template #standing>
          <p v-if="one.missing.length === 0" class="lacks">{{ t('legal.folder.complete') }}</p>
          <template v-else>
            <ul class="lacks"><li v-for="reason in one.reasons" :key="reason.text">{{ isolateFigures(inLocale(reason, 'text', locale)) }}</li></ul>
            <div v-if="mayWrite" class="acts"><UiButton variant="primary" :loading="opening === 'attach'" @click="acts.attach(one, period)">{{ word('attach') }}</UiButton></div>
          </template>
        </template>
      </RecordLead>

      <Desk>
        <Paper v-if="steps.rows.length > 0" :title="word('workedOut')" :subtitle="worked.total.basis ? isolateFigures(inLocale(worked.total, 'basis', locale)) : null">
            <div class="framed">
              <DataTable :columns="steps.columns" :rows="steps.rows" row-key="key">
                <template #cell-when="{ row }">{{ row.from === row.to ? formatDate(row.from, locale) : formatDateRange(row.from, row.to, locale) }}</template>
                <template #cell-days="{ row }">{{ formatNumber(row.days, { locale }) }}</template>
                <template #cell-balance="{ row }"><MoneyText v-if="row.balance" :metric="asFigure(row.balance)" /><span v-else /></template>
                <template #cell-amount="{ row }"><MoneyText :metric="asFigure(row.amount)" /></template>
              </DataTable>
            </div>
        </Paper>
        <Paper v-if="one.may_enter.length > 0" :title="word('entries')" :framed="one.entries.length > 0">
          <template #actions>
            <UiButton v-if="mayWrite && one.entries.length > 0" size="sm" :loading="opening === 'enter'" @click="acts.enter(one)">{{ word('enter') }}</UiButton>
          </template>
          <DataTable v-if="one.entries.length > 0" :columns="entryColumns" :rows="one.entries">
            <template #cell-kind="{ row }">
              {{ t(`legal.crossBorder.flow.${row.kind}`) }}
              <span v-if="row.period_from" class="under">{{ isolateFigures(formatDateRange(row.period_from, row.period_to, locale)) }}</span>
              <span v-if="row.note" class="under"><bdi>{{ row.note }}</bdi></span>
            </template>
            <template #cell-on="{ row }">{{ formatDate(row.on, locale) }}</template>
            <template #cell-amount="{ row }">
              <MoneyText v-if="row.amount" :metric="asFigure(row.amount)" />
            </template>
            <template #cell-shares="{ row }">
              <ul class="shares">
                <li v-for="share in row.shares" :key="share.share_id">
                  <span><bdi>{{ shareName(share) }}</bdi> <span class="under">{{ isolateFigures(percentText(share.percent)) }}</span></span>
                  <MoneyText v-if="share.amount" :metric="asFigure(share.amount)" />
                </li>
              </ul>
            </template>
            <template #cell-act="{ row }">
              <UiButton size="sm" variant="ghost" @click="acts.strike(one, row)">{{ word('remove') }}</UiButton>
            </template>
          </DataTable>
          <NothingYet v-else :text="word('noEntries')">
            <UiButton v-if="mayWrite" size="sm" :loading="opening === 'enter'" @click="acts.enter(one)">{{ word('enter') }}</UiButton>
          </NothingYet>
        </Paper>
        <Paper :title="word('evidence')" :subtitle="word('evidenceNote')" framed>
          <template #actions>
            <UiButton v-if="mayWrite" size="sm" :loading="opening === 'attach'" @click="acts.attach(one, period)">{{ word('attach') }}</UiButton>
          </template>
          <EvidenceTable :evidence="one.evidence" :missing="one.missing" :may-write="mayWrite" @detach="(paper) => acts.detach(one, paper)" />
        </Paper>
        <template #side>
          <Paper :title="t('legal.crossBorder.agreement.about')"><FactList :facts="facts" /></Paper>
          <Paper v-if="PAID_UNDER.includes(one.kind)" :title="t('legal.crossBorder.withhold.title')">
            <template #actions>
              <UiButton v-if="mayWorkOut && one.withholding" size="sm" @click="acts.withhold(one, period)">{{ t('legal.crossBorder.withhold.workAgain') }}</UiButton>
            </template>
            <WithholdingAnswer v-if="one.withholding" :answer="one.withholding" />
            <NothingYet v-else :text="t('legal.crossBorder.withhold.never')">
              <UiButton v-if="mayWorkOut" size="sm" @click="acts.withhold(one, period)">{{ t('legal.crossBorder.withhold.work') }}</UiButton>
            </NothingYet>
          </Paper>
          <Paper v-if="one.kind !== 'dividend'" :title="word('workpaper')">
            <p class="file">
              <router-link v-if="one.workpaper" :to="`/legal/cross-border/transfer-pricing/${one.workpaper.id}`">
                {{ isolateFigures(t('legal.crossBorder.pricing.version', { n: one.workpaper.version })) }}
              </router-link>
              <template v-if="one.workpaper">{{ t(`legal.crossBorder.pricing.state.${one.workpaper.state}`) }}</template>
              <template v-else>{{ word('noWorkpaper') }} <router-link to="/legal/cross-border/transfer-pricing">{{ t('legal.crossBorder.tabs.pricing') }}</router-link></template>
            </p>
          </Paper>
        </template>
      </Desk>
      <ListNotes :notes="notes" />
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.lacks { margin: 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.lacks li + li { margin-block-start: var(--space-1); }
.acts { margin-block-start: var(--space-3); }
p { margin: 0; }
.stands__of { color: var(--text-2); }
.stands { font-size: var(--type-2); font-weight: var(--weight-name); }
.worth { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.worth dt { font-size: var(--type-1); line-height: var(--leading-body); }
.worth dd { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.shares { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.shares li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.file { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.file a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
