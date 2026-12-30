<script setup>
/*
 * The cases a rule has to pass: facts somebody made up, with the answer the text gives for them.
 * They are written from the text and not from the rule, or they would only repeat its mistakes.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import NothingYet from '../NothingYet.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { evidenceFields, evidenceHeld, evidenceOf } from '../../../lib/legalEvidence.js';
import { inLocale } from '../../../lib/bilingual.js';
import { resultFields, resultHeld, resultOf } from '../../../lib/legalRuleForm.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    kind: { type: Object, required: true },
    /** What the rule reads, and what it gives as its boxes stand now. */
    reads: { type: Array, required: true },
    outcome: { type: Object, required: true },
});
const cases = defineModel({ type: Array, required: true });

const { t, locale } = useI18n();
const rows = computed(() => cases.value.map((one, at) => ({ key: at, name: inLocale(one, 'name', locale.value), about: [t(`legal.law.expects.${one.expects}`)], one })));

/** The place in the list of the one being changed, or -1 for a new one. */
const at = ref(null);
const fields = computed(() => [
    { key: 'name', type: 'both', label: t('legal.law.caseName'), hint: t('legal.law.caseNameHint'), required: 'english' },
    ...evidenceFields(props.reads, { t, locale: locale.value }),
    { key: 'expects', type: 'choice', label: t('legal.law.shouldSay'), options: ['yes', 'no', 'unknown'].map((value) => ({ value, label: t(`legal.law.expects.${value}`) })), required: true },
    ...resultFields(props.kind, props.outcome, { t }),
]);
const held = computed(() => {
    const one = cases.value[at.value];

    return one ? { name: one.name, name_ar: one.name_ar, expects: one.expects, ...evidenceHeld(one.evidence, props.reads), ...resultHeld(one.gives) } : {};
});

/** Kept with the rule and sent with it, so nothing is asked of the server here. */
async function keep(body) {
    const gives = resultOf(body);
    const one = {
        name: body.name,
        ...(body.name_ar ? { name_ar: body.name_ar } : {}),
        evidence: evidenceOf(body, props.reads),
        expects: body.expects,
        ...(Object.keys(gives).length > 0 ? { gives } : {}),
    };
    cases.value = at.value >= 0 ? cases.value.map((held_, index) => (index === at.value ? one : held_)) : [...cases.value, one];
}
</script>

<template>
  <RowList v-if="rows.length > 0" bare :rows="rows">
    <template #acts="{ row }">
      <UiButton variant="ghost" size="sm" :aria-label="t('legal.source.correctOf', { name: row.name })" @click="at = row.key">{{ t('legal.source.correct') }}</UiButton>
      <UiButton variant="ghost" size="sm" :aria-label="t('legal.place.removeOf', { name: row.name })" @click="cases = cases.filter((one) => one !== row.one)">{{ t('legal.place.remove') }}</UiButton>
    </template>
  </RowList>
  <NothingYet v-else :text="t('legal.law.noCases')" />
  <UiButton size="sm" class="add" @click="at = -1">{{ t('legal.law.addCase') }}</UiButton>
  <ActForm
    v-if="at !== null"
    open
    :title="t(at >= 0 ? 'legal.law.caseOf' : 'legal.law.addCase')"
    :action="t('legal.law.keepCase')"
    :body="t('legal.law.caseBody')"
    size="lg"
    :fields="fields"
    :held="held"
    :send="keep"
    @close="at = null"
  />
</template>

<style scoped>
.add { margin-block-start: var(--space-2); }
</style>
