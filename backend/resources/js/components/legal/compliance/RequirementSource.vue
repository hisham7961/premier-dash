<script setup>
/*
 * Where a requirement is written: which law and version, whose contract, which document of which
 * platform, or who approved the policy. Each kind of source has facts of its own, and none of them
 * borrows another's.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import { useI18n } from '../../../i18n/index.js';
import { recordPlace, said, together, wordFor } from '../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    requirement: { type: Object, required: true },
    words: { type: Object, required: true },
    workspace: { type: String, required: true },
    entity: { type: Number, required: true },
});

const { t, locale } = useI18n();

const word = (key) => t(`legal.compliance.requirement.${key}`);
const day = (date) => date && formatDate(date, locale.value);

/** A paper on file, with the version that was read. */
const paper = (document, version) => document && together([
    document.withheld ? t('legal.compliance.evidence.titleWithheld') : said(document, locale.value, 'title') || said(document, locale.value),
    t('legal.compliance.evidence.version', { n: formatNumber(version ?? document.version, { locale: locale.value }) }),
], locale.value);

/** `[key, value, sentence?]`: a value keeps its own direction unless this page put it together. */
const OF = {
    statute: (source) => [
        ['ruleVersion', source.rule_version],
        ['inForceFrom', day(source.effective_from)],
    ],
    contract: (source) => [
        ['counterparty', source.counterparty_withheld ? t('legal.compliance.nameWithheld') : source.counterparty],
        ['agreement', paper(source.document, source.document_version), true],
        ['clause', source.clause],
    ],
    platform_rule: (source) => [
        ['platform', wordFor(props.words.platforms, source.platform, locale.value)],
        ['documentTitle', source.document_title],
        ['documentReference', source.document_reference],
        ['documentVersion', source.document_version],
        ['documentDatedOn', day(source.document_dated_on)],
        ['documentRetrievedOn', day(source.document_retrieved_on)],
    ],
    internal_policy: (source) => [
        ['approvedBy', source.approved_by_name],
        ['approvedOn', day(source.approved_on)],
    ],
    guidance: (source) => [['issuer', source.issuer]],
};

const facts = computed(() => [
    ...OF[props.requirement.source_class](props.requirement.source).map(([key, value, sentence]) => ({ key, label: word(key), value, sentence })),
    { key: 'country', label: t('legal.compliance.form.country'), value: props.requirement.jurisdiction && said(props.requirement.jurisdiction, locale.value, 'name') },
]);

const cited = computed(() => props.requirement.source.citations ?? []);
const passage = (one) => together([
    said(one, locale.value, 'source'), one.version && t('legal.compliance.knowledge.version', { version: one.version }), one.article,
], locale.value);
</script>

<template>
  <div class="source">
    <FactList :facts="facts" />
    <p v-if="requirement.source.policy" class="quiet">
      {{ word('policyOnFile') }}
      <router-link :to="recordPlace(workspace, requirement.source.policy.module, requirement.source.policy.id, entity)" class="link">{{ paper(requirement.source.policy) }}</router-link>
    </p>
    <template v-if="requirement.source_class === 'statute'">
      <ul v-if="cited.length > 0" class="cited"><li v-for="one in cited" :key="passage(one)">{{ passage(one) }}</li></ul>
      <p v-else class="none">{{ word('noCitation') }}</p>
    </template>
  </div>
</template>

<style scoped>
.source { display: grid; gap: var(--space-2); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.cited { margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.link { color: var(--brand-ink); text-decoration-line: underline; }
</style>
