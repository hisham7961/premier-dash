<script setup>
/*
 * Whether the entity is resident in a country, owes tax there through its dealings, or pays a
 * supplier a treaty protects: what the approved rules indicate, and what an adviser concluded.
 *
 * A rule that indicates nothing has not said that nothing is owed, so only a conclusion is an answer.
 */
import { computed } from 'vue';
import AnswerBlock from '../../components/legal/crossBorder/AnswerBlock.vue';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import UiButton from '../../components/UiButton.vue';
import { taxRegister as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResting } from '../../composables/useResting.js';
import { useStandingActs } from '../../components/legal/tax/useStandingActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const presence = useOpenable()({ name: 'legal.presence' });
const { entityId } = useLegalEntity();
const register = useEntityResource((entity, signal) => api.all(entity, signal));
const answers = computed(() => register.data.value.data.determinations);
const meta = computed(() => register.data.value.meta);

const dialog = useDialog(() => register.load());
const acts = useStandingActs(dialog, entityId);
// Turned off, the register is read and takes no new question.
const rests = useResting('taxRegistrations');
const mayAsk = computed(() => !rests.value && register.data.value?.meta.may_ask === true);

const ofASupplier = ({ question }) => question === 'treaty_entitlement';
/** One heading for each country with every question asked of it, and then the suppliers. */
const places = computed(() => {
    const all = new Map();
    for (const answer of answers.value.filter((one) => !ofASupplier(one))) {
        const key = answer.jurisdiction?.id ?? 0;
        if (!all.has(key)) all.set(key, { key, name: answer.jurisdiction ? inLocale(answer.jurisdiction, 'name', locale.value) : t('legal.taxRegister.standing.nowhere'), answers: [] });
        all.get(key).answers.push(answer);
    }

    return [...all.values()];
});
const suppliers = computed(() => answers.value.filter(ofASupplier));
const named = ({ supplier }) => (supplier?.name ? asWritten(supplier.name) : t('legal.taxRegister.standing.supplier'));
const hasPresence = ({ answers: asked }) => asked.some(({ question }) => question === 'permanent_establishment');

const open = computed(() => answers.value.filter(({ conclusion }) => !conclusion).length);
const count = (n) => formatNumber(n, { locale: locale.value });
const standing = computed(() => {
    const why = inLocale(meta.value, 'standing_note', locale.value);

    if (answers.value.length === 0) return { word: t('legal.taxRegister.standing.none'), why: t('legal.taxRegister.standing.noneWhy'), tone: 'neutral' };
    if (open.value > 0) return { word: tn('legal.taxRegister.standing.open', open.value, { n: count(open.value) }), why, tone: 'warning' };

    return { word: t('legal.taxRegister.standing.done'), why, tone: 'positive' };
});
const facts = computed(() => [
    { key: 'asOf', label: t('legal.shared.asOf'), value: formatDate(meta.value.as_of, locale.value) },
    { key: 'asked', label: t('legal.taxRegister.standing.asked'), value: count(answers.value.length) },
    { key: 'concluded', label: t('legal.taxRegister.standing.concluded'), value: count(answers.value.length - open.value) },
]);
</script>

<template>
  <LegalPage :title="t('legal.taxRegister.title')" :subtitle="t('legal.taxRegister.subtitle')" entity>
    <template v-if="mayAsk" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'ask'" @click="acts.ask()">{{ t('legal.taxRegister.standing.ask') }}</UiButton>
    </template>
    <TaxRegisterTabs />
    <RegisterAtRest register="taxRegistrations" />

    <ResourceState :resource="register" :rows="6">
      <StandingLead :label="t('legal.taxRegister.standing.lead')" :standing="standing.word" :why="standing.why" :tone="standing.tone"><FactList :facts="facts" /></StandingLead>

      <PageSection v-for="place in places" :key="place.key" :title="place.name">
        <template v-if="presence && hasPresence(place)" #actions><router-link class="go" :to="presence">{{ t('legal.taxRegister.standing.presence') }}</router-link></template>
        <div class="answers">
          <AnswerBlock v-for="answer in place.answers" :key="answer.id" :question="answer.question" :answer="answer">
            <div v-if="!answer.conclusion" class="step">
              <ApprovalStep :approval="answer.approval" :may="meta.may_conclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(answer)" @carry-out="acts.conclude(answer)" />
            </div>
          </AnswerBlock>
        </div>
      </PageSection>

      <PageSection v-if="suppliers.length > 0" :title="t('legal.taxRegister.standing.suppliers')">
        <template #actions><OpenableLink class="go" :to="{ name: 'legal.withholding' }">{{ t('legal.taxRegister.standing.withholding') }}</OpenableLink></template>
        <div class="answers">
          <div v-for="answer in suppliers" :key="answer.id">
            <h3 class="supplier"><bdi>{{ named(answer) }}</bdi></h3>
            <AnswerBlock :question="answer.question" :answer="answer">
              <div v-if="!answer.conclusion" class="step">
                <ApprovalStep :approval="answer.approval" :may="meta.may_conclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(answer)" @carry-out="acts.conclude(answer)" />
              </div>
            </AnswerBlock>
          </div>
        </div>
      </PageSection>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.answers { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.answers > * + * { border-block-start: 1px solid var(--border); }
.supplier { margin: 0; padding: var(--space-4) var(--space-4) 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.step { margin-block-start: var(--space-2); }
.go { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: 500; }
</style>
