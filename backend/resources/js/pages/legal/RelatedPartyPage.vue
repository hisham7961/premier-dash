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
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import LedgerTable from '../../components/legal/crossBorder/LedgerTable.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PairRows from '../../components/legal/crossBorder/PairRows.vue';
import Paper from '../../components/legal/Paper.vue';
import RecordState from '../../components/legal/RecordState.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePartyActs } from '../../components/legal/crossBorder/usePartyActs.js';
import { periodText, provenanceOf } from '../../lib/records.js';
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
/** What reads the figure: how many agree, what the two were linked for, and what is not known. */
const said = computed(() => [
    open.value && agreeing.value > 0 && tn('legal.crossBorder.ledger.agree', agreeing.value),
    open.value && compared.value.other_side.purpose && t('legal.crossBorder.ledger.linkedFor', { purpose: asWritten(compared.value.other_side.purpose) }),
    ...gaps.value.map((gap) => inLocale(gap, 'text', locale.value)),
    inLocale(ledgers.data.value.meta, 'note', locale.value),
].filter(Boolean));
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
      <Gripping form="step" :rows="[130, 130]">
        <template #lead="{ grips }">
          <AnswerLead :label="t(open ? 'legal.crossBorder.ledger.lead' : 'legal.crossBorder.ledger.leadClosed')" :metric="lead" :notes="said" :grips="grips">
            <template v-if="flows.length > 0" #default>
              <h2 class="sr-only">{{ t(open ? 'legal.crossBorder.ledger.sideBySide' : 'legal.crossBorder.ledger.oneSide') }}</h2>
              <LedgerTable class="ledger" :flows="flows" :open="open" :withheld="ledgers.data.value.meta.amounts_withheld" />
            </template>
          </AnswerLead>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="party && !party.is_confirmed ? 'signal' : null" :hue="party && !party.is_confirmed ? null : 'orchid'" :title="t('legal.crossBorder.party.declaration')" :loading="!party && !register.isReady.value" :wide="12" :grips="grips">
            <template v-if="party && mayWrite" #acts><UiButton size="sm" variant="ghost" :loading="opening === 'party'" @click="acts.declare(party)">{{ t('legal.crossBorder.party.correct') }}</UiButton></template>
            <template v-if="party">
              <p class="basis">{{ t(`legal.crossBorder.party.basis.${party.basis}`) }}</p>
              <p v-if="party.basis_note ?? party.source_note"><bdi>{{ party.basis_note ?? party.source_note }}</bdi></p>
              <p>{{ isolateFigures(periodText(party, { t, locale })) }}</p>
              <p>{{ t(`legal.shared.${provenanceOf(party)}`) }}</p>
              <div v-if="mayWrite" class="acts">
                <UiButton v-if="!party.is_confirmed" size="sm" variant="primary" @click="acts.confirm(declaration[0])">{{ t('legal.shared.confirm') }}</UiButton>
                <UiButton v-if="party.effective_to === null" size="sm" variant="ghost" @click="acts.end(declaration[0])">{{ t('legal.shared.end') }}</UiButton>
              </div>
            </template>
          </Tile>
        </template>
        <Tile v-if="party" :title="t('legal.crossBorder.party.facts')" :wide="12">
          <template v-if="mayWrite" #acts><UiButton size="sm" variant="ghost" @click="acts.learn(party)">{{ t('legal.crossBorder.party.addFact') }}</UiButton></template>
          <DatedRecords v-if="facts.length > 0" :records="facts" :may-write="mayWrite" @confirm="(fact) => acts.confirmFact(party, fact)" @end="(fact) => acts.endFact(party, fact)" />
          <p v-else class="quiet">{{ t('legal.crossBorder.party.noFacts') }}</p>
          <p class="quiet">{{ t('legal.crossBorder.party.factsNote') }}</p>
        </Tile>
      </Gripping>

      <NothingYet v-if="flows.length === 0 && lead.state === 'ok'" :text="t(open ? 'legal.crossBorder.ledger.nobody' : 'legal.crossBorder.ledger.nobodyHere')" />
      <ListNotes :notes="notes" />

      <Paper v-if="wrong.length > 0" :title="t('legal.crossBorder.ledger.toLookAt')">
        <PairRows :rows="wrong" :open="open" :may-pair="mayPair" :among="entries" @pair="(row, ends) => acts.pair({ id }, row, ends)" @unpair="(row) => acts.unpair({ id }, row)" />
      </Paper>
      <details v-if="right.length > 0" class="agree">
        <summary>{{ isolateFigures(tn(open ? 'legal.crossBorder.ledger.matched' : 'legal.crossBorder.ledger.is', right.length)) }}</summary>
        <PairRows :rows="right" :open="open" :may-pair="mayPair" @unpair="(row) => acts.unpair({ id }, row)" />
      </details>
      <details v-if="alone.length > 0" class="agree">
        <summary>{{ isolateFigures(tn('legal.crossBorder.ledger.notCompared', alone.length)) }}</summary>
        <PairRows :rows="alone" :open="open" />
      </details>
    </RecordState>

    <ResourceState v-if="register.error.value && !ledgers.error.value" :resource="register" :rows="3" />

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.basis { margin: 0 0 var(--space-1); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ledger { --table-ground: transparent; --surface: transparent; --table-inset: 0; }
.agree > summary { padding-block: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-muted); cursor: pointer; }
.agree > summary:hover { color: var(--text); }
</style>
