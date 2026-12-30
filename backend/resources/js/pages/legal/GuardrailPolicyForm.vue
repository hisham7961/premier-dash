<script setup>
/*
 * A policy being written: a new one, or the next words of one there is. Beside the form stands the gate as these words would have
 * it, and it changes with every choice; what is written about is asked in the order one thinks of it, and the rest is folded.
 *
 * Nothing here takes effect. What is sent is a proposal that somebody else agrees to, so the page
 * lets the writer see what the words would have done before they propose them.
 */
import { computed, reactive, ref, watch } from 'vue';
import ChoiceList from '../../components/legal/guardrails/ChoiceList.vue';
import FactList from '../../components/legal/FactList.vue';
import GateLine from '../../components/legal/guardrails/GateLine.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import TryPolicy from '../../components/legal/guardrails/TryPolicy.vue';
import TwoLanguages from '../../components/legal/TwoLanguages.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { EFFECT_OF, POSTURES, SITUATIONS, proposalOf, stops, wordsOf } from '../../lib/guardrails.js';
import { guardrails as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { policyIsAbout } from '../../components/legal/guardrails/policyIsAbout.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useGuardrailWords } from '../../composables/useGuardrailWords.js';
import { useI18n } from '../../i18n/index.js';
import { useRoute, useRouter } from 'vue-router';
import { useUiStore } from '../../stores/ui.js';

const route = useRoute();
const router = useRouter();
const { t, tn, locale } = useI18n();
const vocabulary = useGuardrailWords();
const { behaviours, operation, operations, options, pick, withWords, word } = vocabulary;
const ui = useUiStore();

/** `new`, or the policy whose next words these are. Kept while the page is being left. */
const id = computed((before) => route.params.policy ?? before);
const existing = computed(() => id.value !== 'new');

const resource = useCompanyResource(async (signal) => {
    const [form, policy] = await Promise.all([withWords(api.policyForm(signal)), existing.value ? api.policy(id.value, signal) : null]);

    return { ...form.data, policy: policy?.data ?? null };
}, () => id.value);

const form = computed(() => resource.data.value);
const policy = computed(() => form.value?.policy ?? null);

/* ── The words ─────────────────────────────────────────────────────────────────────────── */

const words = reactive(wordsOf());
const filledFor = ref(null);

// Once for each policy. Choosing other companies asks again, and what was typed stays.
watch(form, (answer) => {
    if (answer === null || filledFor.value === id.value) return;
    filledFor.value = id.value;
    Object.assign(words, wordsOf(policy.value === null ? null : policy.value.proposed ?? policy.value.in_force ?? policy.value.versions[0]));
});

const nameOf = (thing) => inLocale(thing, 'name', locale.value);
const any = (label) => ({ value: '', label });

const whose = computed(() => [
    ...(form.value.group ? [{ value: 'global', label: word('scope_kind', 'global') }] : []),
    ...form.value.entities.map((entity) => ({ value: `legal_entity:${entity.id}`, label: t('legal.guardrail.entityChoice', { name: nameOf(entity) }) })),
    ...form.value.companies.map((company) => ({ value: `company:${company.id}`, label: t('legal.guardrail.companyChoice', { name: nameOf(company) }) })),
]);

/** What an existing policy is about, which its next words cannot change. Empty until it is here. */
const about = computed(() => policy.value?.about ?? {});
const covers = computed(() => policyIsAbout(about.value, { t, ...vocabulary, locale }));
const operationChosen = computed(() => (existing.value ? about.value.operation : words.operation) ?? '');

/** What the gate says it is about, as soon as it is chosen. */
const aboutNow = computed(() => (existing.value ? covers.value.filter(({ value }) => value) : [
    { key: 'whose', label: t('legal.guardrail.whose'), value: whose.value.find(({ value }) => value === words.whose)?.label },
    { key: 'operation', label: t('legal.guardrail.operation'), value: words.operation ? operation(words.operation) : t('legal.guardrail.everyOperation') },
].filter(({ value }) => value)));

/** Stopping an operation is a decision about that operation, so it has to be named first. */
const postures = computed(() => Object.keys(POSTURES).map((posture) => {
    const needs = stops(posture) && operationChosen.value === '' ? 'namesOperation'
        : posture === 'block' && existing.value && !about.value.rule_version ? 'namesRule' : null;

    return {
        value: posture,
        label: word('posture', posture),
        body: t(needs ? `legal.guardrail.needs.${needs}` : `legal.guardrail.doesWhat.${posture}`),
        disabled: needs !== null,
    };
}));

watch(operationChosen, (operation) => { if (operation === '' && stops(words.posture)) words.posture = 'warn'; });

/** A refusal needs something found. Whatever happens every time is not a finding. */
const mayLookAtNothing = computed(() => words.posture !== 'block' && !['violation_type', 'severity', 'rule_version'].some((key) => about.value[key]));
watch(mayLookAtNothing, (may) => { if (!may) words.trigger = 'on_finding'; });

const rules = computed(() => form.value.rule_versions.map((rule) => ({
    value: String(rule.id),
    label: t('legal.guardrail.ruleChoice', { title: inLocale(rule, 'title', locale.value), label: asWritten(rule.label) }),
    disabled: words.posture === 'block' && !rule.may_refuse,
})));
/** Why some rules cannot be chosen, once for each reason and not beside each rule. */
const rulesLeftOut = computed(() => [...new Set(form.value.rule_versions.filter((rule) => !rule.may_refuse).flatMap((rule) => rule.why_not.map(pick)))]);

/** What each situation may lead to follows from what the policy does, and a choice too firm falls back. */
const mode = computed(() => POSTURES[words.posture].mode);
const situations = computed(() => Object.entries(SITUATIONS).map(([column, situation]) => ({
    column,
    label: word('situation', situation),
    options: options('behaviour', behaviours(mode.value, situation)),
})));
watch(situations, (all) => all.forEach(({ column, options: allowed }) => {
    if (!allowed.some(({ value }) => value === words[column])) words[column] = 'proceed';
}));

const HOURS = [4, 8, 24, 48, 72, 168];
const lengths = computed(() => [
    any(t('legal.guardrail.never')),
    ...[...new Set([...HOURS, Number(words.escalate_after_hours) || HOURS[0]])].sort((a, b) => a - b)
        .map((hours) => ({ value: String(hours), label: tn('legal.guardrail.afterHours', hours) })),
]);

/* ── Trying it, and proposing it ───────────────────────────────────────────────────────── */

const proposal = computed(() => proposalOf(words, { existing: existing.value }));
/** What the words are called changes nothing about what they do. */
const tried = computed(() => JSON.stringify({ ...proposal.value, title: null, title_ar: null, rationale: null }));
const complete = computed(() => (existing.value || words.whose !== '')
    && (words.posture !== 'block' || existing.value || words.legal_rule_version_id !== ''));

const attempt = (days, signal) => api.tryWords({ ...proposal.value, days, ...(existing.value ? { policy_id: Number(id.value) } : {}) }, signal);

const { busy, refusals, run } = useAct();

async function propose() {
    let saved = null;
    const send = existing.value ? () => api.revise(id.value, proposal.value) : () => api.write(proposal.value);
    if (!await run(async () => { saved = await send(); })) return;

    ui.toast(t('legal.guardrail.proposed'), 'success');
    router.push({ name: 'legal.guardrail-policy', params: { policy: saved.data.id } });
}

const title = computed(() => (existing.value && policy.value
    ? t('legal.guardrail.changing', { policy: asWritten(inLocale(policy.value.in_force ?? policy.value.proposed ?? policy.value.versions[0], 'title', locale.value)) })
    : t('legal.guardrail.write')));
</script>

<template>
  <LegalPage :title="title" :subtitle="t('legal.guardrail.writeBody')">
    <template #actions>
      <router-link :to="existing ? { name: 'legal.guardrail-policy', params: { policy: id } } : { name: 'legal.guardrails' }" class="link">{{ t('app.cancel') }}</router-link>
    </template>

    <StateBlock v-if="resource.error.value?.status === 404" state="empty" :title="t('legal.guardrail.notHere')" :body="t('legal.guardrail.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="resource" :rows="8">
      <div class="write">
      <Tile rank="lead" class="write__gate" :title="t('legal.guardrail.whatItDoes')" :wide="12">
        <p class="does" aria-live="polite">{{ word('posture', words.posture) }}</p>
        <GateLine :key="words.posture" :effect="EFFECT_OF[words.posture]" big :solid="false" />
        <dl class="now"><div v-for="fact in aboutNow" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div></dl>
      </Tile>

      <Sheet class="write__form">
        <SheetPart :title="t('legal.guardrail.about')">
          <FactList v-if="existing" :facts="covers" />
          <div v-else class="pair">
            <UiField :label="t('legal.guardrail.whose')" for-id="policy-whose" required>
              <UiSelect id="policy-whose" v-model="words.whose" :options="whose" :placeholder="t('legal.guardrail.choose')" />
            </UiField>
            <UiField :label="t('legal.guardrail.operation')" for-id="policy-operation">
              <UiSelect id="policy-operation" v-model="words.operation" :options="[any(t('legal.guardrail.everyOperation')), ...operations()]" />
            </UiField>
          </div>
        </SheetPart>

        <SheetPart>
          <ChoiceList v-model="words.posture" :legend="t('legal.guardrail.whatItDoes')" :options="postures" />
          <UiField v-if="!existing && words.posture === 'block'" :label="t('legal.guardrail.ruleItRestsOn')" for-id="policy-rule" required :hint="rulesLeftOut.length > 0 ? t('legal.guardrail.rulesLeftOut', { why: rulesLeftOut.join(' ') }) : null">
            <UiSelect id="policy-rule" v-model="words.legal_rule_version_id" :options="rules" :placeholder="t('legal.guardrail.choose')" />
          </UiField>
          <UiField v-if="mayLookAtNothing" :label="t('legal.guardrail.whenItSpeaks')" for-id="policy-trigger">
            <UiSelect id="policy-trigger" v-model="words.trigger" :options="options('trigger', ['on_finding', 'every_time'])" />
          </UiField>
          <UiField v-if="stops(words.posture)" :label="t('legal.guardrail.says.escalates')" for-id="policy-escalates">
            <UiSelect id="policy-escalates" v-model="words.escalate_after_hours" :options="lengths" />
          </UiField>

          <details v-if="!existing" class="more">
            <summary>{{ t('legal.guardrail.narrower') }}</summary>
            <div class="pair">
              <template v-if="words.trigger !== 'every_time'">
                <UiField :label="t('legal.guardrail.breachKind')" for-id="policy-type">
                  <UiSelect id="policy-type" v-model="words.violation_type" :options="[any(t('legal.guardrail.anyKind')), ...options('violation_type')]" />
                </UiField>
                <UiField :label="t('legal.guardrail.breachSeverity')" for-id="policy-severity">
                  <UiSelect id="policy-severity" v-model="words.severity" :options="[any(t('legal.guardrail.anySeverity')), ...options('severity_threshold')]" />
                </UiField>
                <UiField v-if="words.posture !== 'block'" :label="t('legal.guardrail.rule')" for-id="policy-rule-only">
                  <UiSelect id="policy-rule-only" v-model="words.legal_rule_version_id" :options="[any(t('legal.guardrail.anyRule')), ...rules]" />
                </UiField>
              </template>
              <UiField :label="t('legal.guardrail.place')" for-id="policy-place">
                <UiSelect id="policy-place" v-model="words.jurisdiction_id" :options="[any(t('legal.guardrail.anyPlace')), ...form.places.map((place) => ({ value: String(place.id), label: nameOf(place) }))]" />
              </UiField>
              <UiField v-if="form.activities.length > 0" :label="t('legal.guardrail.activity')" for-id="policy-activity">
                <UiSelect id="policy-activity" v-model="words.activity_code" :options="[any(t('legal.guardrail.anyActivity')), ...form.activities.map(({ code, label }) => ({ value: code, label: label || code }))]" />
              </UiField>
            </div>
          </details>
          <details class="more">
            <summary>{{ t('legal.guardrail.situations') }}</summary>
            <p class="hint">{{ t('legal.guardrail.situationsBody') }}</p>
            <div class="pair">
              <UiField v-for="one in situations" :key="one.column" :label="one.label" :for-id="`policy-${one.column}`">
                <UiSelect :id="`policy-${one.column}`" v-model="words[one.column]" :options="one.options" />
              </UiField>
            </div>
          </details>
        </SheetPart>

        <SheetPart :title="t('legal.guardrail.namedAndWhy')">
          <TwoLanguages v-model:english="words.title" v-model:arabic="words.title_ar" :label="t('legal.guardrail.says.title')" />
          <UiField :label="t('legal.guardrail.says.rationale')" for-id="policy-rationale" required :hint="t('legal.guardrail.rationaleHint')">
            <UiTextArea id="policy-rationale" v-model="words.rationale" />
          </UiField>
        </SheetPart>
        <SheetPart v-if="complete" :title="t('legal.guardrail.tryTitle')" :note="t('legal.guardrail.tryTyped')">
          <TryPolicy :ask="attempt" :about="tried" />
        </SheetPart>
      </Sheet>

      <Tile rank="signal" class="write__send" :title="t('legal.guardrail.propose')" :wide="12">
        <p class="then">{{ isolateFigures(t(words.posture === 'block' ? 'legal.guardrail.thenOwner' : 'legal.guardrail.thenSomebody')) }}</p>
        <RefusalNote :reasons="refusals" />
        <div class="send"><UiButton variant="primary" :loading="busy" :disabled="!complete" @click="propose">{{ t('legal.guardrail.propose') }}</UiButton></div>
      </Tile>
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
:deep(.tile__body > .gate) { flex: 1 1 auto; }
.link { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
/* The gate and the last step stay in sight at the end while the form runs past them; on a phone they stand before and after it. */
.write { display: grid; gap: var(--space-2); min-width: 0; }
.does { margin: 0; font-size: var(--type-6); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.now { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.now dt { color: var(--text-2); }
.now dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.write__form :deep(.part__body) { display: grid; gap: var(--space-4); }
.pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); align-items: end; gap: var(--space-3); }
.more summary { width: fit-content; min-height: 44px; padding-block: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); cursor: pointer; }
.more summary:hover { color: var(--text); }
.hint { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.then { margin: 0; max-width: 44ch; font-size: var(--type-2); line-height: var(--leading-body); }
.send { padding-block-start: var(--space-3); }
@media (min-width: 1080px) {
    .write { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); grid-template-rows: auto 1fr; align-items: start; }
    .write__form { grid-column: 1; grid-row: 1 / 3; }
    .write__gate { grid-column: 2; grid-row: 1; min-block-size: 380px; }
    .write__send { position: sticky; inset-block-start: var(--space-4); grid-column: 2; grid-row: 2; }
}
</style>
