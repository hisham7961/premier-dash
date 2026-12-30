<script setup>
/*
 * Whether the entity is resident in a country, owes tax there through its dealings, or pays a
 * supplier a treaty protects: what the approved rules indicate, and what an adviser concluded.
 *
 * A rule that indicates nothing has not said that nothing is owed, so only a conclusion is an answer. The questions stand drawn by
 * country, what a rule indicates hatched until an adviser has concluded it, and one at a time is read in full.
 */
import { computed } from 'vue';
import AnswerBlock from '../../components/legal/crossBorder/AnswerBlock.vue';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import Piece from '../../components/layout/Piece.vue';
import QuestionsAsked from '../../components/legal/tax/QuestionsAsked.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowLine from '../../components/layout/RowLine.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { taxRegister as api } from '../../api/endpoints.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResting } from '../../composables/useResting.js';
import { useStandingActs } from '../../components/legal/tax/useStandingActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { outcomeText } from '../../lib/crossBorder.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { onSignal } from '../../lib/signal.js';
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
const placeOf = (answer) => (answer.jurisdiction ? inLocale(answer.jurisdiction, 'name', locale.value) : t('legal.taxRegister.standing.nowhere'));
const named = (answer) => (ofASupplier(answer) ? answer.supplier?.name ? asWritten(answer.supplier.name) : t('legal.taxRegister.standing.supplier') : placeOf(answer));
const outcomeOf = (answer) => outcomeText(answer, { t, locale: locale.value }) ?? t('legal.crossBorder.answer.notSettled');
/** Everything asked of a country together, and the suppliers after the countries. */
const asked = computed(() => answers.value.map((answer) => ({
    ...answer,
    whose: named(answer),
    group: ofASupplier(answer) ? 'suppliers' : answer.jurisdiction?.id ?? 0,
    asks: t(`legal.crossBorder.answer.question.${answer.question}`),
    says: outcomeOf(answer),
    look: answer.conclusion ? 'concluded' : answer.outcome && !/^(no|not)_/u.test(answer.outcome) ? 'indicated' : 'open',
})).toSorted((a, b) => Number(ofASupplier(a)) - Number(ofASupplier(b)) || a.whose.localeCompare(b.whose, locale.value)));
const places = computed(() => [...Map.groupBy(asked.value, ({ group }) => group)].map(([key, all]) => ({ key, name: key === 'suppliers' ? t('legal.taxRegister.standing.suppliers') : all[0].whose, answers: all })));
const chosen = useInAddress('open');
/** The one the reader can take further, before one that waits for somebody else. */
const first = computed(() => asked.value.filter(({ conclusion }) => !conclusion).toSorted((a, b) => Number(a.approval?.status === 'pending') - Number(b.approval?.status === 'pending') || Number(b.look === 'indicated') - Number(a.look === 'indicated'))[0] ?? null);

const open = computed(() => answers.value.filter(({ conclusion }) => !conclusion).length);
const count = (n) => formatNumber(n, { locale: locale.value });
const standing = computed(() => {
    const why = inLocale(meta.value, 'standing_note', locale.value);

    if (answers.value.length === 0) return { word: t('legal.taxRegister.standing.none'), why: t('legal.taxRegister.standing.noneWhy') };
    if (open.value > 0) return { word: tn('legal.taxRegister.standing.open', open.value, { n: count(open.value) }), why };

    return { word: t('legal.taxRegister.standing.done'), why };
});
const facts = computed(() => [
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
      <LeadArea :form="first ? 'step' : null" :label="t('legal.taxRegister.standing.lead')" :period="formatDate(meta.as_of, locale)" :statement="standing.word" :finding="standing.why" :nothing="answers.length === 0">
        <QuestionsAsked v-if="places.length > 0" :places="places" @open="chosen = String($event)" />
        <template v-if="first" #beside="{ grips }">
          <Tile v-bind="onSignal(meta.may_conclude || mayAsk)" :title="first.whose" :grips="grips">
            <p class="asks">{{ first.says }}</p>
            <p class="says">{{ first.asks }}</p>
            <div class="act"><ApprovalStep leads :approval="first.approval" :may="meta.may_conclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(first)" @carry-out="acts.conclude(first)" /></div>
          </Tile>
        </template>
        <template v-if="first" #others>
          <Tile :title="t('legal.taxRegister.tabs.standing')" hue="sky">
            <dl class="counts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd class="num">{{ fact.value }}</dd></div></dl>
            <p v-if="presence" class="act"><router-link class="go" :to="presence">{{ t('legal.taxRegister.standing.presence') }}</router-link></p>
          </Tile>
        </template>
      </LeadArea>

      <ListAndReading v-if="asked.length > 0" v-model:chosen="chosen" :items="asked" :told="[first?.id]" :label="t('legal.taxRegister.standing.asked')" :name-of="(one) => `${one.asks} ${one.whose}`">
        <template #item="{ item: one }"><RowLine words :name="one.asks" :when="one.whose" :standing="[one.conclusion ? { word: t('legal.taxRegister.standing.concluded'), rests: true } : null]">{{ one.says }}</RowLine></template>
        <template #reading="{ item: one }">
          <RecordHead :level="3" :name="one.whose" :under="ofASupplier(one) ? t('legal.taxRegister.standing.suppliers') : formatDate(one.as_of, locale)" />
          <Piece class="reading">
            <AnswerBlock :question="one.question" :answer="one">
              <div v-if="!one.conclusion" class="decision"><ApprovalStep :approval="one.approval" :may="meta.may_conclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(one)" @carry-out="acts.conclude(one)" /></div>
            </AnswerBlock>
            <p v-if="ofASupplier(one)" class="onward"><OpenableLink class="go" :to="{ name: 'legal.withholding' }">{{ t('legal.taxRegister.standing.withholding') }}</OpenableLink></p>
            <p v-else-if="presence && one.question === 'permanent_establishment'" class="onward"><router-link class="go" :to="presence">{{ t('legal.taxRegister.standing.presence') }}</router-link></p>
          </Piece>
        </template>
      </ListAndReading>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.asks { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.act { margin: auto 0 0; padding-block-start: var(--space-3); }
.go { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-7); margin: 0; font-size: var(--type-1); }
.counts dd { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.reading { margin-block-start: var(--frame-gap); padding: var(--space-2); overflow: hidden; }
.reading :deep(.answer) { background: none; }
.decision { margin-block-start: var(--space-3); }
.onward { margin: 0; padding: 0 var(--space-4) var(--space-4); }
</style>
