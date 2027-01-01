<script setup>
/*
 * Loans, shared costs, fees, royalties and dividends between related parties, and what each still
 * lacks to stand behind it.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import AgreementPlates from '../../components/legal/crossBorder/AgreementPlates.vue';
import LacksBars from '../../components/legal/crossBorder/LacksBars.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useAgreementActs } from '../../components/legal/crossBorder/useAgreementActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { underItsCompany } from '../../lib/everyCompany.js';
import { counted } from '../../lib/legalRisk.js';
import { formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { agreementName } from '../../lib/agreements.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

const { entity, entityId } = useLegalEntity();
const register = useLegalList((whose, params, signal) => api.agreements(whose, params, signal), [], ['form'], { several: true });
const { resource: list, rows, meta, every } = register;
const page = (row) => ({ path: `/legal/cross-border/agreements/${row.id}`, query: underItsCompany(row, every.value) });
const each = computed(() => [
    { key: 'to_review', label: t('legal.crossBorder.agreement.lead'), tone: 'warning' },
    { key: 'count', label: t('legal.crossBorder.agreement.list') },
]);

const dialog = useDialog(() => list.load());
const { opening } = dialog;
const acts = useAgreementActs(dialog, entityId);

const lacking = (row) => formatList(row.missing.map((purpose) => t(`legal.crossBorder.agreement.purpose.${purpose}`)), locale.value);
/** The one whose file lacks the most, which is where to begin. */
const worst = computed(() => rows.value.filter(({ missing }) => missing.length > 0).sort((a, b) => b.missing.length - a.missing.length)[0] ?? null);

const notes = computed(() => [
    meta.value.names_withheld ? t('legal.shared.namesWithheld') : null,
    meta.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
    inLocale(meta.value, 'note', locale.value),
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity several :follows="['form']">
    <template v-if="mayWrite && !every && rows.length > 0" #actions>
      <UiButton variant="primary" :loading="opening === 'record'" @click="acts.record(entity?.functional_currency)">{{ t('legal.crossBorder.agreement.record') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="5">
      <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />
      <Gripping v-else-if="rows.length > 0" form="step" :rows="[110, 130]">
        <template #lead="{ grips }">
          <AnswerLead :label="t('legal.crossBorder.agreement.lead')" :metric="counted(meta.to_review)" :why="tn('legal.crossBorder.agreement.outOf', meta.total ?? rows.length)" :grips="grips">
            <template #facts><LacksBars v-if="!(meta.last_page > 1)" :rows="rows" /></template>
          </AnswerLead>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="worst" rank="signal" :title="t('legal.folder.lacksMost')" :to="page(worst)" :wide="12" :grips="grips">
            <p class="worst"><OpenableName :to="page(worst)"><bdi>{{ agreementName(worst, t) }}</bdi></OpenableName></p>
            <p>{{ lacking(worst) }}</p>
          </Tile>
          <Tile v-else-if="meta.to_review === 0" hue="teal" :title="t('legal.folder.lacks')" :wide="12" :grips="grips"><p class="worst">{{ t('legal.folder.complete') }}</p></Tile>
        </template>
      </Gripping>

      <AgreementPlates v-if="rows.length > 0" :rows="rows" :page="page" :several="every" />
      <template v-else>
        <NothingYet :text="t('legal.crossBorder.agreement.none')">
          <UiButton v-if="mayWrite && !every" size="sm" :loading="opening === 'record'" @click="acts.record(entity?.functional_currency)">{{ t('legal.crossBorder.agreement.record') }}</UiButton>
        </NothingYet>
      </template>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      <ListNotes :notes="notes" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.worst { margin: 0 0 var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.worst :deep(a) { color: inherit; }
</style>
