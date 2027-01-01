<script setup>
/*
 * Every tax registration of the entity, each for one tax in one place, and what does not agree with
 * what Odoo holds. A registration is recorded on the company's file; here it is read as the tax
 * pages read it. Over every company at once the registrations are read and not compared with Odoo,
 * because each company is compared with its own books.
 *
 * Each stands as the plate it is known by, with its number large. What differs from Odoo stands on the signal.
 */
import { computed } from 'vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import EarlierRegistrations from '../../components/legal/tax/EarlierRegistrations.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NeedsYou from '../../components/layout/NeedsYou.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import RegistrationPlates from '../../components/legal/tax/RegistrationPlates.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxRegister as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { asWritten, inLocale, saidIn } from '../../lib/bilingual.js';
import { companyOf } from '../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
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

const rowOf = (row) => ({
    key: row.id,
    name: [inLocale(row, 'label', locale.value), row.jurisdiction && inLocale(row.jurisdiction, 'name', locale.value)].filter(Boolean).join(comma.value),
    to: every.value ? opens({ name: 'legal.entity', params: { entity: row.legal_entity_id, part: 'who' } }) : file.value,
    whose: every.value ? companyOf(row, locale.value) : null,
    number: row.number || null,
    with: row.number && row.authority ? asWritten(inLocale(row.authority, 'name', locale.value)) : null,
    about: [
        when(row),
        // A missing number is said already, and is not one that Odoo disagrees with.
        row.evidence.state !== 'no_number_recorded' && {
            text: t(`legal.taxRegister.evidence.${row.evidence.state}`),
            tone: row.evidence.state === 'another_number_is_held' ? 'danger' : null,
        },
        row.files_as_a_group && t('legal.taxRegister.asAGroup'),
        !row.verified && t('legal.taxRegister.unchecked'),
    ],
    // One in force has no word for it.
    state: row.stands === 'in_force' ? null : t(`legal.taxRegister.stands.${row.stands}`),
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
        key: `${finding.code} ${at}`, title: inLocale(finding, 'title', locale.value), note: isolateFigures(inLocale(finding, 'detail', locale.value) ?? ''),
    })),
    // The reports ask the setting and not the register, so one nobody has answered is a gap of its own.
    ...found.value.companies.filter(({ state }) => state === 'unknown').map((company) => ({
        key: `unsaid ${company.company_id}`, title: t('legal.taxRegister.findings.unsaidName'), to: settings, settings: true,
        note: isolateFigures(t('legal.taxRegister.findings.unsaid', { company: asWritten(company.company) })),
    })),
]);
const note = computed(() => [
    meta.value.findings_period && t('legal.taxRegister.findings.note', { from: day(meta.value.findings_period.from), to: day(meta.value.findings_period.to) }),
    !meta.value.reads_every_book && t('legal.taxRegister.findings.partial'),
].filter(Boolean));
/** Nobody set the register beside Odoo: that is no good news, and its reason stands with the counts. */
const uncompared = computed(() => (found.value.findings === null ? saidIn(meta.value.recorded_withheld_because, locale.value) ?? t('legal.taxRegister.findings.withheld') : null));
const nothing = computed(() => t(viewed.value ? 'legal.view.nothing' : 'legal.taxRegister.findings.none'));
/** After the first, which says why in full on the signal: the others with their reasons, a line each. */
const others = computed(() => differences.value.slice(1));

/* ── How it stands ─────────────────────────────────────────────────────────────────────── */

const inForce = computed(() => found.value.registrations.filter(({ stands }) => stands === 'in_force'));
/** Nothing is recorded and nothing could be compared: that is one thing to say, with the act that begins the record, and no piece of noughts. */
const isBare = computed(() => uncompared.value !== null && rows.value.length === 0 && inactive.value.length === 0 && before.value.length === 0);
const count = (n) => formatNumber(n, { locale: locale.value });
const standing = computed(() => (inForce.value.length > 0
    ? { word: tn('legal.taxRegister.some', inForce.value.length, { n: count(inForce.value.length) }), why: t('legal.taxRegister.someWhy') }
    : { word: t('legal.taxRegister.none'), why: t(viewed.value ? 'legal.view.nothing' : 'legal.taxRegister.noneWhy') }));
const facts = computed(() => [
    { key: 'places', label: t('legal.taxRegister.places'), value: count(new Set(inForce.value.map((row) => row.jurisdiction?.id)).size) },
    { key: 'differences', label: t('legal.taxRegister.differences'), value: found.value.findings === null ? t('legal.taxRegister.notCompared') : count(found.value.findings.length) },
]);
</script>

<template>
  <LegalPage :title="t('legal.taxRegister.title')" :subtitle="t('legal.taxRegister.subtitle')" entity several :follows="['place', 'day', 'form']">
    <TaxRegisterTabs />
    <RegisterAtRest v-if="!every" register="taxRegistrations" />

    <ResourceState :resource="register" :rows="6">
      <template v-if="every">
        <EachCompany :meta="meta" :address="list.address" :figures="each" />
        <Sheet :title="t('legal.taxRegister.list')" :notes="[t('legal.taxRegister.findings.oneByOne')]">
          <SheetPart v-if="rows.length > 0"><RegistrationPlates :rows="rows" /></SheetPart>
          <SheetPart v-if="inactive.length > 0" :title="t('legal.taxRegister.inactive')" :note="t('legal.taxRegister.inactiveNote')"><RegistrationPlates :rows="inactive" /></SheetPart>
          <NothingYet v-if="rows.length === 0 && inactive.length === 0" :text="t(viewed ? 'legal.view.nothing' : 'legal.taxRegister.listNone')" />
          <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" /></template>
        </Sheet>
      </template>
      <template v-else>
        <LeadArea form="step" :nothing="isBare" :label="t('legal.taxRegister.lead')" :period="day(meta.as_of)" :statement="standing.word" :finding="isBare ? isolateFigures(`${standing.why} ${uncompared}`) : standing.why">
          <template #begin><UiButton v-if="file" variant="primary" :to="file">{{ t('legal.taxRegister.record') }}</UiButton></template>
          <RegistrationPlates v-if="rows.length > 0" :rows="rows" />
          <p v-if="file" class="act"><OpenableLink class="go" :to="file">{{ t('legal.taxRegister.record') }}</OpenableLink></p>
          <template #beside="{ grips }">
            <Tile v-if="uncompared" :title="t('legal.taxRegister.list')" hue="sky" :grips="grips">
              <dl class="counts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd class="num">{{ fact.value }}</dd></div></dl>
              <p class="why">{{ isolateFigures(uncompared) }}</p>
            </Tile>
            <NeedsYou v-else :hue="auth.can('tax.manage_registrations') ? 'lime' : 'graphite'" :title="t('legal.taxRegister.findings.title')" :items="differences.slice(0, 1)" :nothing="nothing" :grips="grips">
              <template #acts="{ item }"><router-link v-if="item.settings && settings" class="go" :to="settings">{{ t('legal.taxRegister.findings.settings') }}</router-link></template>
            </NeedsYou>
          </template>
          <template v-if="!uncompared" #others>
            <Tile :title="t('legal.taxRegister.list')" hue="sky">
              <dl class="counts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd class="num">{{ fact.value }}</dd></div></dl>
              <ul v-if="others.length > 0" class="others">
                <li v-for="one in others" :key="one.key"><b>{{ one.title }}</b> <span>{{ one.note }}</span> <router-link v-if="one.settings && settings" class="go" :to="settings">{{ t('legal.taxRegister.findings.settings') }}</router-link></li>
              </ul>
            </Tile>
          </template>
        </LeadArea>
        <NoteLine marked :notes="found.findings === null ? [] : note" />
        <Sheet v-if="inactive.length > 0" :title="t('legal.taxRegister.inactive')" :notes="[t('legal.taxRegister.inactiveNote')]"><SheetPart><RegistrationPlates :rows="inactive" /></SheetPart></Sheet>
        <Sheet v-if="before.length > 0" :title="t('legal.taxRegister.before.title')" :notes="[t('legal.taxRegister.before.note')]"><SheetPart flush><EarlierRegistrations :registrations="before" /></SheetPart></Sheet>
      </template>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.go { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.act { margin: auto 0 0; padding-block-start: var(--space-4); }
.others { display: grid; gap: var(--space-3); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.others b { display: block; font-weight: var(--weight-name); }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-7); margin: 0; font-size: var(--type-1); }
.why { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.counts dd { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); }
</style>
