<script setup>
/*
 * Adding a company: how it comes in, and just enough to call it by. Everything else is filled in
 * part by part on the pages that follow, by whoever has the papers.
 *
 * A company that is not on Odoo gets no Odoo company, here or later.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import AlikeCompanies from '../../components/legal/entity/AlikeCompanies.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OnboardingList from '../../components/legal/entity/OnboardingList.vue';
import PageSection from '../../components/PageSection.vue';
import PlainForm from '../../components/legal/PlainForm.vue';
import ResourceState from '../../components/ResourceState.vue';
import { countryOptions } from '../../lib/countries.js';
import { entityRecord as api } from '../../api/endpoints.js';
import { nameOf, textOf } from '../../lib/entityWords.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';

const { t, locale } = useI18n();
const router = useRouter();
const directory = useLegalEntityStore();

const start = useCompanyResource((signal) => api.onboardings(signal));
const companies = computed(() => start.data.value.data.companies);
const ways = computed(() => start.data.value.meta.ways);

const chosen = ref(null);
const company = ref('');
/** On Odoo first where there is a company there that nobody has claimed yet. */
const way = computed(() => chosen.value ?? (companies.value.length > 0 ? 'in_odoo' : 'without_odoo'));
const claimed = computed(() => companies.value.find(({ id }) => String(id) === company.value) ?? null);

const fields = computed(() => [
    { key: 'name', type: 'text', label: t('legal.onboarding.nameEn'), hint: t('legal.onboarding.nameHint'), required: true, wide: true },
    { key: 'name_ar', type: 'text', label: t('legal.onboarding.nameAr'), wide: true },
    { key: 'country_code', type: 'choice', label: t(way.value === 'planned' ? 'legal.onboarding.countryPlanned' : 'legal.onboarding.country'), required: true, options: countryOptions(locale.value) },
]);
/** What Odoo says of the company is offered, and the person who enters it can write something else. */
const held = computed(() => (way.value === 'in_odoo' && claimed.value ? { name: claimed.value.legal_name ?? claimed.value.name, country_code: claimed.value.country_code } : {}));
const isReady = computed(() => way.value !== 'in_odoo' || claimed.value !== null);

/** Who the company might already be, for the name it was asked about. */
const alike = ref({ about: null, found: [] });
watch([chosen, company], () => { alike.value = { about: null, found: [] }; });

/** Before a company gets a record, whoever it might already be is shown once. */
async function send(sent) {
    const named = { name: sent.name, name_ar: sent.name_ar, country_code: sent.country_code };
    const about = JSON.stringify(named);

    if (alike.value.about !== about) {
        const { data } = await api.alike(named);
        const isTheOneChosen = ({ kind, id }) => kind === 'company' && way.value === 'in_odoo' && String(id) === company.value;
        alike.value = { about, found: data.candidates.filter((one) => !isTheOneChosen(one)) };

        if (alike.value.found.length > 0) return null;
    }

    return api.begin({ ...sent, way_in: way.value, ...(way.value === 'in_odoo' ? { company_id: Number(company.value) } : {}) });
}

function begun(answer) {
    if (answer === null) return;

    directory.load();
    router.push({ name: 'legal.onboarding.steps', params: { entity: answer.data.entity.id } });
}

function use(id) {
    chosen.value = 'in_odoo';
    company.value = String(id);
}
</script>

<template>
  <LegalPage :title="t('legal.onboarding.title')" :subtitle="t('legal.onboarding.subtitle')">
    <ResourceState :resource="start" :rows="6">
      <OnboardingList :answer="start.data.value" />

      <PageSection :title="t('legal.onboarding.how')">
        <div class="ways" role="radiogroup" :aria-label="t('legal.onboarding.how')">
          <label v-for="one in ways" :key="one.key" class="ways__one" :class="{ 'ways__one--on': one.key === way }">
            <input type="radio" name="way-in" :value="one.key" :checked="one.key === way" :disabled="one.key === 'in_odoo' && companies.length === 0" @change="chosen = one.key" />
            <span>
              <span class="ways__name">{{ nameOf(one, locale) }}</span>
              <span class="ways__text">{{ one.key === 'in_odoo' && companies.length === 0 ? t('legal.onboarding.noneLeft') : textOf(one, locale) }}</span>
            </span>
          </label>
        </div>
      </PageSection>

      <PageSection v-if="way === 'in_odoo'" :title="t('legal.onboarding.which')">
        <div class="ways" role="radiogroup" :aria-label="t('legal.onboarding.which')">
          <label v-for="one in companies" :key="one.id" class="ways__one" :class="{ 'ways__one--on': String(one.id) === company }">
            <input v-model="company" type="radio" name="odoo-company" :value="String(one.id)" />
            <span class="ways__name"><bdi>{{ one.name }}</bdi></span>
          </label>
        </div>
      </PageSection>

      <PageSection v-if="isReady" :title="t('legal.onboarding.who')">
        <PlainForm
          :action="t(alike.found.length > 0 ? 'legal.onboarding.alike.another' : 'legal.onboarding.begin')"
          :fields="fields"
          :held="held"
          :send="send"
          :about="way === 'in_odoo' ? company : 'new'"
          @done="begun"
        >
          <template v-if="alike.found.length > 0" #before-sending><AlikeCompanies :found="alike.found" @use="use" /></template>
        </PlainForm>
      </PageSection>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.ways { display: grid; background: var(--surface); border-radius: var(--radius-lg); }
.ways__one { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-1) var(--space-3); padding: var(--space-4) var(--space-4); cursor: pointer; }
.ways__one + .ways__one { border-block-start: 1px solid var(--border); }
.ways__one:hover .ways__name { color: var(--brand-ink); }
.ways__one:has(input:focus-visible) { outline: 2px solid var(--brand-ink); outline-offset: -2px; border-radius: var(--radius-lg); }
.ways__one:has(input:disabled) { cursor: default; }
.ways__one:has(input:disabled) .ways__name { color: var(--text-muted); }
.ways__one input { width: 18px; height: 18px; margin: var(--space-1) 0 0; accent-color: var(--brand-500); }
.ways__name { display: block; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.ways__text { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
