<script setup>
/*
 * How an answer was reached: which policy spoke, over which record, what it asked for and what was
 * there, and why no other policy spoke instead.
 *
 * The same whether it is what would happen now or what was decided last month. Then it is read from
 * the decision and not from today's policies, so it goes on saying what was true.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../AlertBanner.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../FactList.vue';
import UiButton from '../../UiButton.vue';
import OutcomeChip from './OutcomeChip.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { recordPage } from '../../../lib/guardrails.js';
import { isolateFigures } from '../../figureText.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What the server said about one operation: the policy, the finding, and what was compared. */
    answer: { type: Object, required: true },
    entity: { type: Object, default: null },
    companies: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();
const { pick, word } = useGuardrailWords();
const router = useRouter();

const nameOf = (thing) => inLocale(thing, 'name', locale.value);
const titleOf = (policy) => inLocale(policy, 'title', locale.value);

const policy = computed(() => props.answer.policy);

const facts = computed(() => [
    { key: 'policy', label: t('legal.guardrail.policy'), value: titleOf(policy.value) ?? t('legal.guardrail.noPolicy'), note: word('because', props.answer.because) },
    { key: 'does', label: t('legal.guardrail.does'), value: policy.value ? word('posture', policy.value.posture) : null },
    { key: 'finding', label: t('legal.guardrail.found'), value: word('finding', props.answer.finding), note: word('detail', props.answer.detail) },
]);

/** Whose operation the policy is about, and whose this one was: names, which the client has. */
const whose = computed(() => {
    const companies = props.companies.map(nameOf);
    const mine = nameOf(props.entity);
    const asks = { global: word('scope_kind', 'global'), legal_entity: mine, company: formatList(companies, locale.value) }[policy.value?.scope_kind];

    return { wanted: asks, had: policy.value?.scope_kind === 'company' ? formatList(companies, locale.value) : mine ?? formatList(companies, locale.value) };
});

/** By its title. What was kept before a title could be found with it has its key. */
const ruleOf = (called, label) => pick(called) || label;

const questions = computed(() => props.answer.dimensions.map(({ key, state, wanted, had }) => {
    const asked = state !== 'not_asked';
    const own = { scope: whose.value, rule_version: { wanted: ruleOf(props.answer.rule_called, props.answer.rule_version), had: ruleOf(props.answer.rule_called, props.answer.rule_version) } }[key];

    return {
        id: key,
        question: word('dimension', key),
        wanted: asked ? own?.wanted ?? pick(wanted) : word('dimension_state', 'not_asked'),
        had: own ? own.had || t('legal.guardrail.nothingOnRecord') : pick(had) || t('legal.guardrail.nothingOnRecord'),
        any: !asked,
    };
}));

const columns = computed(() => [
    { key: 'question', label: t('legal.guardrail.question'), primary: true },
    { key: 'wanted', label: t('legal.guardrail.policyAsks'), prose: true },
    { key: 'had', label: t('legal.guardrail.thisOperation'), prose: true },
]);

const read = computed(() => props.answer.considered.map((one) => ({
    ...one,
    id: `${one.source}-${one.id}`,
    to: props.entity ? recordPage(one, props.entity.id, router) : null,
    name: word('violation_type', one.violation_type) || word('source', one.source),
    /** Where it is kept, the place it is about and the rule, a line each. */
    from: [word('source', one.source), nameOf(one.jurisdiction), ruleOf(one.rule_called, one.rule_version_label)].filter(Boolean),
    counted: word('finding', one.counted_as ?? one.kind),
    severityName: one.severity ? word('severity', one.severity) : null,
    sinceDay: one.since ? formatDate(one.since, locale.value) : null,
    lacks: formatList((one.missing ?? []).map((code) => word('missing', code)).filter(Boolean), locale.value),
})));

const recordColumns = computed(() => [
    { key: 'name', label: t('legal.guardrail.record'), primary: true, prose: true },
    { key: 'counted', label: t('legal.guardrail.countedAs'), prose: true },
    { key: 'severityName', label: t('legal.guardrail.severity') },
    { key: 'sinceDay', label: t('legal.guardrail.onRecordSince') },
]);

/** The most serious come first, and one policy can rest on every open record an entity has. */
const FEW = 4;
const all = ref(false);
const shown = computed(() => (all.value ? read.value : read.value.slice(0, FEW)));

const more = computed(() => (props.answer.considered_total ?? read.value.length) - read.value.length);
</script>

<template>
  <div class="how">
    <FactList :facts="facts" />
    <AlertBanner v-if="answer.softens_a_firmer_policy" tone="warning" :title="t('legal.guardrail.softens')" :body="t('legal.guardrail.softensBody')" />

    <section v-if="questions.length > 0">
      <h3>{{ t('legal.guardrail.compared') }}</h3>
      <DataTable :columns="columns" :rows="questions">
        <template #cell-wanted="{ row }"><span :class="{ how__any: row.any }">{{ isolateFigures(row.wanted) }}</span></template>
        <template #cell-had="{ row }"><bdi>{{ row.had }}</bdi></template>
      </DataTable>
    </section>

    <section v-if="answer.overruled.length > 0">
      <h3>{{ t('legal.guardrail.others') }}</h3>
      <ul class="how__list">
        <li v-for="other in answer.overruled" :key="other.policy_id">
          <span class="how__name"><bdi>{{ titleOf(other) }}</bdi></span>
          <OutcomeChip kind="posture" :code="other.posture" />
          <span class="how__says">{{ t('legal.guardrail.overruled', { why: word('closer_by', other.because) }) }}</span>
        </li>
      </ul>
    </section>

    <section v-if="read.length > 0">
      <h3>{{ t('legal.guardrail.recordsRead') }}</h3>
      <DataTable :columns="recordColumns" :rows="shown">
        <template #cell-name="{ row }">
          <router-link v-if="row.to" :to="row.to" class="how__link">{{ row.name }}</router-link>
          <span v-else class="how__name">{{ row.name }}</span>
          <span v-for="line in row.from" :key="line" class="how__under"><bdi>{{ line }}</bdi></span>
        </template>
        <template #cell-counted="{ row }">
          {{ row.counted }}
          <span v-if="row.lacks" class="how__under">{{ t('legal.guardrail.lacks', { what: row.lacks }) }}</span>
        </template>
        <template #cell-sinceDay="{ row }"><bdi v-if="row.sinceDay">{{ row.sinceDay }}</bdi></template>
      </DataTable>
      <div v-if="read.length > FEW" class="how__more">
        <UiButton size="sm" variant="ghost" @click="all = !all">{{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(read.length, { locale }) }) }}</UiButton>
      </div>
      <p v-if="more > 0 && shown.length === read.length" class="how__says">{{ tn('legal.guardrail.moreRecords', more) }}</p>
    </section>
  </div>
</template>

<style scoped>
.how__under { display: block; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.how { display: grid; gap: var(--space-4); min-width: 0; }
.how h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.how__any { color: var(--text-muted); }
.how__list { display: grid; gap: 0; margin: 0; padding: 0; list-style: none; }
.how__list li { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.how__list li:last-child { border-block-end: 0; }
.how__name, .how__link { font-size: var(--type-1); font-weight: 500; overflow-wrap: anywhere; }
.how__name { color: var(--text); }
.how__link { color: var(--brand-ink); text-decoration-line: underline; }
.how__link:hover { text-decoration: underline; }
.how__more { margin-block-start: var(--space-2); }
.how__says { flex-basis: 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
