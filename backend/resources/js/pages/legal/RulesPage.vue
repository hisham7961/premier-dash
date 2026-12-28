<script setup>
/*
 * The rules of every place: what somebody is preparing and what it waits for, and what is on
 * record, in force or not.
 */
import { computed, ref } from 'vue';
import BringPack from '../../components/legal/law/BringPack.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalPacks as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted, inOneLine, said } from '../../lib/legalDuty.js';
import { SUBJECT_TONES, versionLine } from '../../lib/legalLaw.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));
const words = computed(() => ({ t, locale: locale.value }));
const n = (value) => formatNumber(value, { locale: locale.value });

const { view, viewed } = useLegalView(['place']);
const asked = () => JSON.stringify(view.value);
/** What is being prepared is the business's own work, and an adviser is asked about a version by itself. */
const inHand = auth.isFromOutside ? null : useCompanyResource((signal) => api.inHand(view.value, signal), asked);
const packs = useCompanyResource((signal) => api.list({ ...view.value, begun: 1 }, signal), asked);

const placeOf = (row) => inLocale(row.place ?? row.jurisdiction, 'name', locale.value);

/* ── Being prepared ────────────────────────────────────────────────────────────────────── */

const hand = computed(() => (inHand?.data.value?.data ?? []).map((row) => ({ ...row, id: row.version.id })));
const left = computed(() => (inHand?.data.value?.meta.total ?? 0) - hand.value.length);
const handColumns = computed(() => [
    { key: 'pack', label: t('legal.law.pack'), primary: true, prose: true },
    { key: 'place', label: t('legal.source.place'), prose: true },
    { key: 'done', label: t('legal.law.ready') },
    { key: 'waits', label: t('legal.law.waitsFor'), prose: true },
]);
const handAddress = (row) => ({ name: 'legal.pack', params: { pack: row.pack.id }, query: { version: row.version.id } });
/** What the version itself waits for once every rule is ready, and until then what its rules do. */
const waitsFor = (row) => (row.waiting.length > 0
    ? row.waiting.map((one) => t('legal.law.waitsTimes', { what: said(one, locale.value), rules: tn('legal.law.rules', one.count) }))
    : [row.next ? said(row.next, locale.value) : t('legal.law.nothingWaits')]);

/* ── On record ─────────────────────────────────────────────────────────────────────────── */

const held = computed(() => packs.data.value?.data ?? []);
const heldColumns = computed(() => [
    { key: 'title', label: t('legal.law.pack'), primary: true, prose: true },
    { key: 'place', label: t('legal.source.place'), prose: true },
    { key: 'standing', label: t('legal.place.standing') },
    { key: 'version', label: t('legal.law.version'), prose: true },
]);
const heldAddress = (row) => ({ name: 'legal.pack', params: { pack: row.id } });

const bringing = ref(false);
</script>

<template>
  <LegalPage :title="t('legal.law.title')" :subtitle="t('legal.law.subtitle')" :follows="['place']">
    <template v-if="mayKeep" #actions><UiButton variant="secondary" @click="bringing = true">{{ t('legal.law.bringIn') }}</UiButton></template>

    <ResourceState v-if="inHand" :resource="inHand" :rows="5">
      <LeadFigure :label="t('legal.law.inHand')" :metric="counted(inHand.data.value.meta.total)" kind="count">
        <p class="scope">{{ t('legal.law.inHandMeans') }}</p>
      </LeadFigure>
      <PageSection v-if="hand.length > 0" :title="t('legal.law.whatWaits')" framed>
        <DataTable :columns="handColumns" :rows="hand" :row-to="handAddress">
          <template #cell-pack="{ row }">
            <OpenableName :to="handAddress(row)" class="name" @click.stop><bdi>{{ inLocale(row.pack, 'title', locale) }}</bdi></OpenableName>
            <span class="under">{{ inOneLine([asWritten(row.version.version_label), said(row.version.worded, locale)], locale) }}</span>
            <span v-if="row.pack.test_only" class="under">{{ t('legal.law.invented') }}</span>
          </template>
          <template #cell-place="{ row }"><bdi>{{ placeOf(row) }}</bdi></template>
          <!-- One part each: on a phone the lines of a cell stand under one another beside its label. -->
          <template #cell-done="{ row }"><div>
            {{ isolateFigures(row.rules > 0 ? t('legal.source.comparedOf', { n: n(row.rules_done), total: n(row.rules) }) : t('legal.place.noRules')) }}
            <span v-if="row.proposed_by_a_model > 0" class="under">{{ isolateFigures(tn('legal.place.byModel', row.proposed_by_a_model)) }}</span>
          </div></template>
          <template #cell-waits="{ row }"><div><span v-for="line in waitsFor(row)" :key="line" class="line">{{ isolateFigures(line) }}</span></div></template>
        </DataTable>
      </PageSection>
      <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : 'legal.law.nothingInHand')" />
      <ListNotes :notes="left > 0 ? [tn('legal.law.moreInHand', left)] : []" />
    </ResourceState>

    <PageSection :title="t('legal.law.onRecord')" :framed="held.length > 0">
      <ResourceState :resource="packs" :rows="4">
        <DataTable v-if="held.length > 0" :columns="heldColumns" :rows="held" :row-to="heldAddress">
          <template #cell-title="{ row }">
            <OpenableName :to="heldAddress(row)" class="name" @click.stop><bdi>{{ inLocale(row, 'title', locale) }}</bdi></OpenableName>
            <span v-if="row.test_only" class="under">{{ t('legal.law.invented') }}</span>
          </template>
          <template #cell-place="{ row }"><bdi>{{ placeOf(row) }}</bdi></template>
          <template #cell-standing="{ row }"><StatusChip :tone="SUBJECT_TONES[row.standing.code] ?? 'neutral'" :label="said(row.standing, locale)" /></template>
          <template #cell-version="{ row }">{{ row.version ? isolateFigures(versionLine(row.version, words)) : '' }}</template>
        </DataTable>
        <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : 'legal.law.nothingOnRecord')" />
      </ResourceState>
    </PageSection>

    <p v-if="!auth.isFromOutside" class="onward"><OpenableLink :to="{ name: 'legal.jurisdictions' }">{{ t('legal.law.toPlaces') }}</OpenableLink></p>
    <ReportLink report="legal_rules" />
    <ExplainNotes :title="t('legal.law.howTitle')" :notes="[t('legal.law.howShips'), t('legal.law.howApproved'), t('legal.law.howModel')]" />
    <BringPack :open="bringing" @close="bringing = false" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.line { display: block; }
.line + .line { margin-block-start: var(--space-1); }
.onward { margin: 0; font-size: var(--type-1); }
.onward a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
