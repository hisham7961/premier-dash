<script setup>
/*
 * Every tax registration of the entity, each for one tax in one place, and what does not agree with
 * what Odoo holds. A registration is recorded on the company's file; here it is read as the tax
 * pages read it. Over every company at once the registrations are read and not compared with Odoo,
 * because each company is compared with its own books.
 */
import { computed } from 'vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import EarlierRegistrations from '../../components/legal/tax/EarlierRegistrations.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import TablePager from '../../components/TablePager.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import { taxRegister as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { asWritten, inLocale, saidIn } from '../../lib/bilingual.js';
import { companyOf } from '../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const STANDS = { in_force: 'positive', not_yet: 'neutral', ended: 'neutral', not_active: 'warning' };

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const settings = opens({ name: 'legal.tax' });
const { entityId } = useLegalEntity();
const list = useLegalList((entity, params, signal) => api.all(entity, signal, params), [], ['place', 'day', 'form'], { several: true });
const { resource: register, viewed, every } = list;
/** One company's answer holds more than the registrations. Of several, a line each and nothing beside. */
const found = computed(() => (every.value ? { registrations: register.data.value.data, companies: [], findings: null } : register.data.value.data));
const meta = computed(() => register.data.value.meta);
const each = computed(() => [
    { key: 'standing', label: t('legal.taxRegister.stands.in_force') },
    { key: 'unverified', label: t('legal.taxRegister.uncheckedCount'), tone: 'warning' },
    { key: 'count', label: t('legal.taxRegister.list') },
]);
const file = computed(() => opens({ name: 'legal.entity', params: { entity: entityId.value, part: 'who' } }));

const day = (on) => formatDate(on, locale.value);
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));

/** Since when it holds, or between which days, as much of it as is recorded. */
function when({ stands, effective_from: from, registered_on: on, effective_to: until }) {
    const start = from ?? on;

    if (start && until) return t('legal.taxRegister.between', { from: day(start), until: day(until) });

    return start && t(stands === 'not_yet' ? 'legal.taxRegister.begins' : 'legal.taxRegister.since', { on: day(start) });
}

function numbered({ number, authority }) {
    if (!number) return t('legal.taxRegister.noNumber');

    return authority
        ? t('legal.taxRegister.numberWith', { number: asWritten(number), authority: asWritten(inLocale(authority, 'name', locale.value)) })
        : t('legal.taxRegister.number', { number: asWritten(number) });
}

const rowOf = (row) => ({
    key: row.id,
    name: [inLocale(row, 'label', locale.value), row.jurisdiction && inLocale(row.jurisdiction, 'name', locale.value)].filter(Boolean).join(comma.value),
    to: every.value ? opens({ name: 'legal.entity', params: { entity: row.legal_entity_id, part: 'who' } }) : file.value,
    about: [
        every.value && companyOf(row, locale.value),
        numbered(row),
        when(row),
        // A missing number is said already, and is not one that Odoo disagrees with.
        row.evidence.state !== 'no_number_recorded' && {
            text: t(`legal.taxRegister.evidence.${row.evidence.state}`),
            tone: row.evidence.state === 'another_number_is_held' ? 'danger' : null,
        },
        row.files_as_a_group && t('legal.taxRegister.asAGroup'),
        !row.verified && t('legal.taxRegister.unchecked'),
    ],
    state: t(`legal.taxRegister.stands.${row.stands}`),
    tone: STANDS[row.stands],
});
/* The ones in force and the ones that are not stand apart. What was recorded under either is kept. */
const isInactive = (row) => row.kind?.key === 'inactive_registration';
const rows = computed(() => found.value.registrations.filter((row) => !isInactive(row)).map(rowOf));
const inactive = computed(() => found.value.registrations.filter(isInactive).map(rowOf));
/** What the tax settings of each company said before what they say now. */
const before = computed(() => found.value.companies.flatMap((company) => (company.before ?? []).map((one, at) => ({
    ...one, key: `${company.company_id} ${at}`, company: company.company,
}))));

/* ── What does not agree ───────────────────────────────────────────────────────────────── */

const differences = computed(() => [
    ...(found.value.findings ?? []).map((finding, at) => ({
        key: `${finding.code} ${at}`, name: inLocale(finding, 'title', locale.value), about: [inLocale(finding, 'detail', locale.value)],
    })),
    // The reports ask the setting and not the register, so one nobody has answered is a gap of its own.
    ...found.value.companies.filter(({ state }) => state === 'unknown').map((company) => ({
        key: `unsaid ${company.company_id}`, name: t('legal.taxRegister.findings.unsaidName'), settings: true,
        about: [t('legal.taxRegister.findings.unsaid', { company: asWritten(company.company) })],
    })),
]);
const note = computed(() => [
    meta.value.findings_period && t('legal.taxRegister.findings.note', { from: day(meta.value.findings_period.from), to: day(meta.value.findings_period.to) }),
    !meta.value.reads_every_book && t('legal.taxRegister.findings.partial'),
].filter(Boolean).join(' '));

/* ── How it stands ─────────────────────────────────────────────────────────────────────── */

const inForce = computed(() => found.value.registrations.filter(({ stands }) => stands === 'in_force'));
const count = (n) => formatNumber(n, { locale: locale.value });
const standing = computed(() => (inForce.value.length > 0
    ? { word: tn('legal.taxRegister.some', inForce.value.length, { n: count(inForce.value.length) }), why: t('legal.taxRegister.someWhy'), tone: 'positive' }
    : { word: t('legal.taxRegister.none'), why: t(viewed.value ? 'legal.view.nothing' : 'legal.taxRegister.noneWhy'), tone: 'neutral' }));
const facts = computed(() => [
    { key: 'asOf', label: t('legal.shared.asOf'), value: day(meta.value.as_of) },
    { key: 'places', label: t('legal.taxRegister.places'), value: count(new Set(inForce.value.map((row) => row.jurisdiction?.id)).size) },
    { key: 'differences', label: t('legal.taxRegister.differences'), value: found.value.findings === null ? t('legal.taxRegister.notCompared') : count(found.value.findings.length) },
]);
</script>

<template>
  <LegalPage :title="t('legal.taxRegister.title')" :subtitle="t('legal.taxRegister.subtitle')" entity several :follows="['place', 'day', 'form']">
    <TaxRegisterTabs />
    <RegisterAtRest v-if="!every" register="taxRegistrations" />

    <ResourceState :resource="register" :rows="6">
      <EachCompany v-if="every" :meta="meta" :address="list.address" :figures="each" />
      <StandingLead v-else :label="t('legal.taxRegister.lead')" :standing="standing.word" :why="standing.why" :tone="standing.tone"><FactList :facts="facts" /></StandingLead>

      <PageSection :title="t('legal.taxRegister.list')">
        <template v-if="file && !every && found.registrations.length > 0" #actions><router-link class="go" :to="file">{{ t('legal.taxRegister.record') }}</router-link></template>
        <RowList v-if="rows.length > 0" :rows="rows" />
        <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : inactive.length > 0 ? 'legal.taxRegister.none' : 'legal.taxRegister.listNone')"><router-link v-if="file && !every && inactive.length === 0" class="go" :to="file">{{ t('legal.taxRegister.record') }}</router-link></NothingYet>
      </PageSection>

      <PageSection v-if="inactive.length > 0" :title="t('legal.taxRegister.inactive')" :subtitle="t('legal.taxRegister.inactiveNote')"><RowList :rows="inactive" /></PageSection>

      <PageSection v-if="before.length > 0" :title="t('legal.taxRegister.before.title')" :subtitle="t('legal.taxRegister.before.note')"><EarlierRegistrations :registrations="before" /></PageSection>

      <TablePager v-if="every && meta.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
      <p v-if="every" class="rest">{{ t('legal.taxRegister.findings.oneByOne') }}</p>
      <PageSection v-else :title="t('legal.taxRegister.findings.title')" :subtitle="found.findings === null ? null : note">
        <RowList v-if="differences.length > 0" :rows="differences">
          <template #acts="{ row }"><router-link v-if="row.settings && settings" class="go" :to="settings">{{ t('legal.taxRegister.findings.settings') }}</router-link></template>
        </RowList>
        <NothingYet v-if="found.findings === null" :text="saidIn(meta.recorded_withheld_because, locale) ?? t('legal.taxRegister.findings.withheld')" />
        <NothingYet v-else-if="differences.length === 0" :text="t(viewed ? 'legal.view.nothing' : 'legal.taxRegister.findings.none')" />
      </PageSection>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.go { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: 500; }
.rest { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
