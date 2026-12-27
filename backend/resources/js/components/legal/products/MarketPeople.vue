<script setup>
/* Who makes, brings in and answers for a product in one market, and the certificates of its site that reach it. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate } from '../../../lib/format.js';
import { endingSoon, holdsFor } from '../../../lib/legalProducts.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    opening: { type: String, default: null },
});
const { t, locale } = useI18n();

const site = computed(() => props.file.site_certification);
const date = (value) => formatDate(value, locale.value);

/** What of these somebody can be asked to renew, by its number, each with its day. */
const endsAmong = (what) => (props.acts.mayAssign ? endingSoon(props.file, what) : new Map());
const partyEnds = computed(() => endsAmong('party'));
const certificateEnds = computed(() => endsAmong('site_certificate'));

const partyColumns = computed(() => [
    { key: 'role', label: t('legal.products.roleLabel'), primary: true },
    { key: 'party', label: t('legal.products.file.party') },
    { key: 'site', label: t('legal.products.file.site') },
    { key: 'since', label: t('legal.products.file.holds'), nowrap: true },
    ...(props.acts.mayWrite || partyEnds.value.size > 0 ? [{ key: 'act', label: '', align: 'end' }] : []),
]);
const certificateColumns = computed(() => [
    { key: 'kind', label: t('legal.products.file.certificate'), primary: true },
    { key: 'in_force', label: t('legal.shared.status') },
    { key: 'expires_on', label: t('legal.products.file.expiresOn'), nowrap: true },
    { key: 'note', label: t('legal.products.file.whatWasRead'), prose: true },
    ...(certificateEnds.value.size > 0 ? [{ key: 'act', label: '', align: 'end' }] : []),
]);
const held = (row) => holdsFor(row, { t, locale: locale.value });
</script>

<template>
  <PageSection :title="t('legal.products.file.people')" :subtitle="file.parties_withheld ? t('legal.shared.namesWithheld') : null" :framed="file.parties.length > 0">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" @click="acts.addParty()">{{ t('legal.products.file.addParty') }}</UiButton>
    </template>
    <NothingYet v-if="file.parties.length === 0" :text="t('legal.products.file.peopleNone')" />
    <DataTable v-else :columns="partyColumns" :rows="file.parties">
      <template #cell-role="{ value }">{{ t(`legal.products.role.${value}`) }}</template>
      <template #cell-party="{ row }">
        <div>
          <bdi v-if="!row.party.withheld">{{ row.party.name }}</bdi>
          <span v-if="row.party.country_code" :class="{ under: !row.party.withheld }">{{ countryName(row.party.country_code, locale) }}</span>
          <span v-else-if="row.party.withheld" class="quiet">{{ t('legal.shared.withheld') }}</span>
        </div>
      </template>
      <template #cell-site="{ row }">
        <bdi v-if="row.site" :class="{ quiet: row.site.withheld }">{{ row.site.withheld ? t('legal.shared.withheld') : row.site.name }}</bdi>
        <span v-else class="quiet">{{ t('legal.shared.notRecorded') }}</span>
      </template>
      <template #cell-since="{ row }">
        <span :class="{ quiet: !row.in_force }">{{ isolateFigures(held(row)) }}</span>
      </template>
      <template #cell-act="{ row }">
        <UiButton v-if="acts.mayWrite && row.in_force && !row.effective_to" size="sm" variant="ghost" @click="acts.endRole(row)">{{ t('legal.products.file.endRole') }}</UiButton>
        <UiButton v-else-if="partyEnds.has(row.id)" size="sm" variant="ghost" :loading="opening === `renew-party-${row.id}`" @click="acts.renew(partyEnds.get(row.id))">{{ t('legal.products.file.assignRenewal') }}</UiButton>
        <span v-else />
      </template>
    </DataTable>
  </PageSection>

  <PageSection v-if="site.certificates.length > 0 || file.parties.some((row) => row.site)" :title="t('legal.products.file.siteCertificates')" :framed="site.certificates.length > 0">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" :loading="opening === 'cover'" @click="acts.cover()">{{ t('legal.products.file.coverCertificate') }}</UiButton>
    </template>
    <NothingYet v-if="site.certificates.length === 0" :text="inLocale(site, 'finding_text', locale)" />
    <DataTable v-else :columns="certificateColumns" :rows="site.certificates">
      <template #cell-kind="{ row }">
        <bdi>{{ row.standard_reference ?? t(`legal.products.parties.kind.${row.kind}`) }}</bdi>
        <span v-if="row.number" class="under"><bdi>{{ row.number }}</bdi></span>
      </template>
      <template #cell-in_force="{ value }"><StatusChip :tone="value ? 'positive' : 'danger'" :label="t(`legal.products.parties.${value ? 'inForce' : 'notInForce'}`)" /></template>
      <template #cell-expires_on="{ value }">{{ value ? date(value) : t('legal.products.file.noExpiry') }}</template>
      <template #cell-note="{ value }"><bdi class="quiet">{{ value ?? t('legal.shared.notRecorded') }}</bdi></template>
      <template #cell-act="{ row }">
        <UiButton v-if="certificateEnds.has(row.id)" size="sm" variant="ghost" :loading="opening === `renew-site_certificate-${row.id}`" @click="acts.renew(certificateEnds.get(row.id), row.number)">{{ t('legal.products.file.assignRenewal') }}</UiButton>
        <span v-else />
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
</style>
