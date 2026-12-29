<script setup>
/*
 * What the rules in force ask of the form this company has.
 *
 * It is what the law asks and not whether the company meets it: that is answered duty by duty. A form
 * no rule describes is said to be so, because the words for one are typed by hand and may be spelled
 * otherwise in the rules.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FactList from '../FactList.vue';
import ResourceState from '../../ResourceState.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { useAbout } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const resource = useAbout((entity, signal) => api.formOfCompany(entity, signal));
const answer = computed(() => resource.data.value?.data ?? null);
const names = (list, key) => formatList(list.map((one) => inLocale(one, key, locale.value)), locale.value);

const forms = computed(() => (answer.value?.asks ?? []).map((form) => ({
    key: form.rule.rule_version_id,
    title: inLocale(form.rule, 'title', locale.value),
    to: { name: 'legal.rule', params: { version: form.rule.rule_version_id } },
    onlySome: Boolean(form.only_where),
    facts: form.limits.map(({ field, label, value }) => ({ key: field, label: said(label, locale.value), value: said(value, locale.value) })),
    unsaid: form.not_said.map((one) => said(one, locale.value)),
})));
/** Why nothing is asked, where nothing is. */
const nothing = computed(() => {
    const { asks, offered, unsettled } = answer.value;
    if (asks.length > 0 || unsettled.length > 0) return null;

    return offered.length > 0
        ? t('legal.record.particulars.formUnknown', { forms: names(offered, 'name') })
        : t('legal.record.particulars.noForms');
});
</script>

<template>
  <div class="form">
    <h3 class="form__title">{{ t('legal.record.particulars.formAsks') }}</h3>
    <ResourceState :resource="resource" :rows="2">
      <div v-for="form in forms" :key="form.key">
        <FactList :facts="form.facts" />
        <p v-if="form.unsaid.length > 0" class="form__more">{{ t('legal.place.form.noneSays', { fields: formatList(form.unsaid, locale) }) }}</p>
        <p class="form__more">
          <template v-if="form.onlySome">{{ t('legal.place.form.onlySome') }}{{ ' ' }}</template>
          {{ t('legal.law.rule') }}: <OpenableName :to="form.to"><bdi>{{ form.title }}</bdi></OpenableName>
        </p>
      </div>
      <p v-if="nothing" class="form__more">{{ nothing }}</p>
      <p v-if="answer.unsettled.length > 0" class="form__more">{{ t('legal.expansion.notSettled', { rules: names(answer.unsettled, 'title') }) }}</p>
    </ResourceState>
  </div>
</template>

<style scoped>
.form { margin-block-start: var(--space-3); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border-strong); }
.form__title { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-word); color: var(--text); }
.form__more { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.form__more a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
