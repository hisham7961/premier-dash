<script setup>
/*
 * One related party: what each side recorded about the other, why the two disagree, and what is known
 * about the party that a tax question turns on.
 *
 * The other side is on the page only while an approved link is in force and the reader may open both
 * entities. Otherwise the page says so once, and shows this entity's own entries. Where a side cannot
 * be read, nothing was compared: that is said in place of a count, and what stands alone on the other
 * side is not said to agree.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LedgerTable from '../../components/legal/crossBorder/LedgerTable.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PairRows from '../../components/legal/crossBorder/PairRows.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePartyActs } from '../../components/legal/crossBorder/usePartyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { ofItsBooks, partyFactText, withoutBooks } from '../../lib/crossBorder.js';

const route = useRoute();
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));
const mayPair = computed(() => auth.can('legal.manage_obligations'));

const id = computed(() => Number(route.params.id));
const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const span = () => ({ from: period.value.from, to: period.value.to });

const ledgers = useEntityResource((entity, signal) => api.ledgers(entity, id.value, span(), signal), () => `${id.value}-${period.value.key}`);
const register = useEntityResource((entity, signal) => api.parties(entity, span(), signal), () => period.value.key);
const party = computed(() => register.data.value?.data.find((one) => one.id === id.value) ?? null);

const dialog = useDialog(() => Promise.all([ledgers.load(), register.load()]));
const { opening } = dialog;
const acts = usePartyActs(dialog, entityId);

const compared = computed(() => ledgers.data.value?.data ?? null);
const open = computed(() => compared.value.other_side.is_open);
const flows = computed(() => compared.value.flows.filter((flow) => flow.total > 0));
const entries = computed(() => flows.value.flatMap((flow) => flow.rows.map((row) => ({ ...row, flow: flow.flow }))));
const wrong = computed(() => entries.value.filter((row) => row.why.length > 0));
const right = computed(() => entries.value.filter((row) => row.why.length === 0 && (!open.value || (row.ours && row.theirs))));
const alone = computed(() => entries.value.filter((row) => row.why.length === 0 && !right.value.includes(row)));
const total = (key) => compared.value.flows.reduce((sum, flow) => sum + (flow[key] ?? 0), 0);
const agreeing = computed(() => total('agree'));

/* The side that cannot be read, where that left nothing to compare. */
const unread = computed(() => (open.value && total('to_look_at') + agreeing.value === 0 ? compared.value.not_known.find((gap) => gap.is_silent) ?? null : null));
const bookless = computed(() => withoutBooks(ledgers.data.value.meta));
const lead = computed(() => {
    if (open.value) return unread.value ? { state: 'unavailable', value: null, detail: unread.value.text, detail_ar: unread.value.text_ar } : counted(total('to_look_at'));

    return bookless.value ?? counted(total('total'));
});
const gaps = computed(() => compared.value.not_known.filter((gap) => gap !== unread.value));

const title = computed(() => (party.value?.name
    ? t('legal.crossBorder.party.titled', { name: asWritten(party.value.name) })
    : t('legal.crossBorder.party.withheld')));

const declaration = computed(() => [{
    ...party.value,
    says: t(`legal.crossBorder.party.basis.${party.value.basis}`),
    note: party.value.basis_note ?? party.value.source_note,
}]);
const facts = computed(() => party.value.facts.map((fact) => ({
    ...fact,
    says: fact.withheld ? t(`legal.crossBorder.party.factKind.${fact.kind}`) : partyFactText(fact, { t, locale: locale.value }),
    note: fact.withheld ? t('legal.shared.withheld') : fact.source_note,
})));
const notes = computed(() => [
    ...flows.value.filter((flow) => flow.total > flow.rows.length).map((flow) => t('legal.crossBorder.ledger.shown', {
        kind: t(`legal.crossBorder.ledger.flow.${flow.flow}`), n: formatNumber(flow.rows.length, { locale: locale.value }), total: formatNumber(flow.total, { locale: locale.value }),
    })),
    // Of a company that has none of these books the page says so where the count would be.
    bookless.value ? null : ofItsBooks(ledgers.data.value.meta, { t, locale: locale.value }),
    ledgers.data.value.meta.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="title" :subtitle="t('legal.crossBorder.party.oneSubtitle')" entity period>
    <CrossBorderTabs />

    <RecordState :resource="ledgers" :title="t('legal.crossBorder.party.missingTitle')" :body="t('legal.crossBorder.party.missingBody')">
      <LeadFigure
        :label="t(open ? 'legal.crossBorder.ledger.lead' : 'legal.crossBorder.ledger.leadClosed')"
        :metric="lead"
        kind="count"
      >
        <p v-if="open && agreeing > 0" class="scope">{{ isolateFigures(tn('legal.crossBorder.ledger.agree', agreeing)) }}</p>
        <p v-if="open && compared.other_side.purpose" class="scope">{{ t('legal.crossBorder.ledger.linkedFor', { purpose: asWritten(compared.other_side.purpose) }) }}</p>
        <p v-for="gap in gaps" :key="`${gap.side}-${gap.key}`" class="scope">{{ inLocale(gap, 'text', locale) }}</p>
        <p class="scope">{{ inLocale(ledgers.data.value.meta, 'note', locale) }}</p>
      </LeadFigure>

      <NothingYet v-if="flows.length === 0 && lead.state === 'ok'" :text="t(open ? 'legal.crossBorder.ledger.nobody' : 'legal.crossBorder.ledger.nobodyHere')" />
      <PageSection v-if="flows.length > 0" :title="t(open ? 'legal.crossBorder.ledger.sideBySide' : 'legal.crossBorder.ledger.oneSide')" framed>
        <LedgerTable :flows="flows" :open="open" :withheld="ledgers.data.value.meta.amounts_withheld" />
      </PageSection>
      <ListNotes :notes="notes" />

      <PageSection v-if="wrong.length > 0" :title="t('legal.crossBorder.ledger.toLookAt')">
        <PairRows :rows="wrong" :open="open" :may-pair="mayPair" :among="entries" @pair="(row, ends) => acts.pair({ id }, row, ends)" @unpair="(row) => acts.unpair({ id }, row)" />
      </PageSection>
      <details v-if="right.length > 0" class="agree">
        <summary>{{ isolateFigures(tn(open ? 'legal.crossBorder.ledger.matched' : 'legal.crossBorder.ledger.is', right.length)) }}</summary>
        <PairRows :rows="right" :open="open" :may-pair="mayPair" @unpair="(row) => acts.unpair({ id }, row)" />
      </details>
      <details v-if="alone.length > 0" class="agree">
        <summary>{{ isolateFigures(tn('legal.crossBorder.ledger.notCompared', alone.length)) }}</summary>
        <PairRows :rows="alone" :open="open" />
      </details>
    </RecordState>

    <ResourceState v-if="ledgers.error.value?.status !== 404" :resource="register" :rows="3">
      <template v-if="party">
        <PageSection :title="t('legal.crossBorder.party.facts')" :subtitle="t('legal.crossBorder.party.factsNote')">
          <template #actions>
            <UiButton v-if="mayWrite && facts.length > 0" size="sm" @click="acts.learn(party)">{{ t('legal.crossBorder.party.addFact') }}</UiButton>
          </template>
          <BoxedRegion v-if="facts.length > 0">
            <DatedRecords :records="facts" :may-write="mayWrite" @confirm="(fact) => acts.confirmFact(party, fact)" @end="(fact) => acts.endFact(party, fact)" />
          </BoxedRegion>
          <NothingYet v-else :text="t('legal.crossBorder.party.noFacts')">
            <UiButton v-if="mayWrite" size="sm" @click="acts.learn(party)">{{ t('legal.crossBorder.party.addFact') }}</UiButton>
          </NothingYet>
        </PageSection>

        <PageSection :title="t('legal.crossBorder.party.declaration')">
          <template #actions>
            <UiButton v-if="mayWrite" size="sm" :loading="opening === 'party'" @click="acts.declare(party)">{{ t('legal.crossBorder.party.correct') }}</UiButton>
          </template>
          <BoxedRegion><DatedRecords :records="declaration" :may-write="mayWrite" @confirm="acts.confirm" @end="acts.end" /></BoxedRegion>
        </PageSection>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.agree > summary { padding-block: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
.agree > summary:hover { color: var(--text); }
</style>
