<script setup>
/*
 * Every tax matter there is to keep an eye on, and what the approved rules say of each: covered, not
 * covered, or waiting for a record nobody keeps. Not covered is not "nothing is required", and the
 * page says so before it counts.
 */
import { computed } from 'vue';
import FactList from '../../components/legal/FactList.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import { taxRegister as api } from '../../api/endpoints.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { oftenText } from '../../lib/measuredOver.js';
import { pageOfMatter } from '../../lib/taxMatters.js';
import { useI18n } from '../../i18n/index.js';

const GROUPS = ['taxes', 'levels', 'reliefs', 'standing', 'afterwards'];
const TONES = { rule_in_force: 'positive', on_record: 'positive', no_source: 'warning', not_covered: 'neutral', nothing_recorded: 'neutral' };
const APPLIES = { yes: 'info', no: 'neutral', unknown: 'warning' };

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const { entityId } = useLegalEntity();
const { view, viewed } = useLegalView(['day']);
const register = useEntityResource((id, signal) => api.all(id, signal, view.value), () => JSON.stringify(view.value));
const found = computed(() => register.data.value.data);
const meta = computed(() => register.data.value.meta);

const word = (key, params) => t(`legal.taxRegister.matters.${key}`, params);
const count = (n) => formatNumber(n, { locale: locale.value });
const covered = computed(() => found.value.domains.filter(({ state }) => state === 'rule_in_force').length);

/* Two countries may have a rule of one name, so each says where it is from. */
const ruleLine = (rule) => [
    word('rule', { title: asWritten(inLocale(rule, 'title', locale.value)), place: inLocale(rule, 'place', locale.value) }),
    rule.contested && word('contested'),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

const groups = computed(() => GROUPS.map((key) => ({
    key,
    title: word(`group.${key}`),
    rows: found.value.domains.filter(({ group }) => group === key).map((matter) => ({
        key: matter.domain,
        name: inLocale(matter, 'label', locale.value),
        to: opens(pageOfMatter(matter.domain)),
        about: [inLocale(matter, 'why', locale.value)],
        rules: matter.rules.map(ruleLine),
        state: word(`state.${matter.state}`),
        tone: TONES[matter.state],
    })),
})).filter(({ rows }) => rows.length > 0));

const forms = computed(() => found.value.forms.map((form) => ({
    key: `${form.form} ${form.rule_version_id}`,
    name: inLocale(form, 'title', locale.value),
    about: [
        word('form', { form: asWritten(form.form), place: inLocale(form, 'place', locale.value), frequency: oftenText(form.frequency, { t, tn }) }),
        form.needs.length > 0 && { text: word('waitsFor', { what: formatList(form.needs.map((gap) => inLocale(gap, 'label', locale.value)), locale.value) }), tone: 'danger' },
    ],
    state: word(`applies.${form.applies}`),
    tone: APPLIES[form.applies],
})));

const us = computed(() => {
    const said = found.value.us_classification;

    return said === null
        ? { key: 'us', name: t('legal.shared.notRecorded'), about: [viewed.value ? t('legal.view.nothing') : word('usNone')] }
        : { key: 'us', name: inLocale(said, 'label', locale.value), about: [word('usSince', { on: formatDate(said.since, locale.value) }), !said.verified && word('usUnchecked')], quote: said.basis };
});
const file = computed(() => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'money' } }));
const facts = computed(() => [
    { key: 'asOf', label: t('legal.shared.asOf'), value: formatDate(meta.value.as_of, locale.value) },
    ...['not_covered', 'no_source'].map((state) => ({ key: state, label: word(`state.${state}`), value: count(found.value.domains.filter((matter) => matter.state === state).length) })),
]);
</script>

<template>
  <LegalPage :title="t('legal.taxRegister.title')" :subtitle="t('legal.taxRegister.subtitle')" entity :follows="['day']">
    <TaxRegisterTabs />
    <RegisterAtRest register="taxRegistrations" />

    <ResourceState :resource="register" :rows="8">
      <StandingLead :label="word('lead')" :standing="word('some', { n: count(covered), all: count(found.domains.length) })" :why="inLocale(meta, 'coverage_note', locale)"><FactList :facts="facts" /></StandingLead>

      <PageSection v-if="meta.asks_us_classification" :title="word('us')">
        <RowList :rows="[us]"><template #acts><OpenableLink class="go" :to="file">{{ t('legal.taxRegister.record') }}</OpenableLink></template></RowList>
      </PageSection>

      <PageSection v-for="group in groups" :key="group.key" :title="group.title">
        <RowList :rows="group.rows">
          <template #within="{ row }">
            <details v-if="row.rules.length > 0" class="rules">
              <summary>{{ tn('legal.taxRegister.matters.rules', row.rules.length, { n: count(row.rules.length) }) }}</summary>
              <ul><li v-for="(rule, at) in row.rules" :key="at">{{ rule }}</li></ul>
            </details>
          </template>
        </RowList>
      </PageSection>

      <PageSection :title="word('forms')">
        <RowList v-if="forms.length > 0" :rows="forms" />
        <NothingYet v-else :text="viewed ? t('legal.view.nothing') : word('formsNone')" />
      </PageSection>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.rules { margin-block-start: var(--space-1); font-size: var(--type-1); color: var(--text-muted); }
.rules summary { width: fit-content; cursor: pointer; font-weight: 500; }
.rules ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); }
.go { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; }
</style>
