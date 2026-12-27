<script setup>
/*
 * People and premises in other countries, a country at a time, and what the approved rules make of
 * them there.
 *
 * A rule can indicate exposure. Whether an establishment exists is a conclusion somebody qualified
 * writes and somebody else approves, and until then the page says that nobody has.
 */
import { computed } from 'vue';
import AnswerBlock from '../../components/legal/crossBorder/AnswerBlock.vue';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import DutyList from '../../components/legal/crossBorder/DutyList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { usePresenceActs } from '../../components/legal/crossBorder/usePresenceActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));
const mayConclude = computed(() => auth.can('legal.approve_actions'));

const { entityId } = useLegalEntity();
const { view, viewed } = useLegalView(['place', 'day']);
const resource = useEntityResource((entity, signal) => api.presences(entity, view.value, signal), () => JSON.stringify(view.value));
const countries = computed(() => resource.data.value?.data ?? []);
const meta = computed(() => resource.data.value?.meta ?? null);

const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = usePresenceActs(dialog, entityId);

/* What is known of one, in one line. What nobody counted is left out and never read as none. */
const said = (row) => ({
    ...row,
    says: row.description ? `${t(`legal.crossBorder.presence.kind.${row.kind}`)}: ${row.description}` : t(`legal.crossBorder.presence.kind.${row.kind}`),
    note: [
        formatList([
            row.personnel_count === null ? null : tn('legal.crossBorder.presence.people', row.personnel_count),
            row.days_present === null ? null : tn('legal.crossBorder.presence.daysThere', row.days_present),
        ].filter(Boolean), locale.value),
        row.has_premises === null ? null : t(row.has_premises ? 'legal.crossBorder.presence.premises' : 'legal.crossBorder.presence.noPremises'),
        row.agent_concludes_contracts === null ? null : t(row.agent_concludes_contracts ? 'legal.crossBorder.presence.signs' : 'legal.crossBorder.presence.signsNot'),
        row.source_note,
    ].filter(Boolean).join('. '),
});
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity :follows="['place', 'day']">
    <CrossBorderTabs />

    <ResourceState :resource="resource" :rows="5">
      <LeadFigure :label="t('legal.crossBorder.presence.lead')" :metric="counted(meta.to_review)" kind="count">
        <p class="scope">{{ isolateFigures(tn('legal.crossBorder.presence.outOf', meta.countries)) }}</p>
        <p v-if="meta.not_asked > 0" class="scope">{{ isolateFigures(tn('legal.crossBorder.presence.notAsked', meta.not_asked)) }}</p>
        <p class="scope">{{ inLocale(meta, 'note', locale) }}</p>
        <template #answer>
          <UiButton v-if="mayWrite && countries.length > 0" class="record" size="sm" :loading="opening === 'presence'" @click="acts.record()">{{ t('legal.crossBorder.presence.record') }}</UiButton>
        </template>
      </LeadFigure>

      <NothingYet v-if="countries.length === 0" :text="t(viewed ? 'legal.view.nothing' : 'legal.crossBorder.presence.none')">
        <UiButton v-if="mayWrite" size="sm" :loading="opening === 'presence'" @click="acts.record()">{{ t('legal.crossBorder.presence.record') }}</UiButton>
      </NothingYet>

      <PageSection v-for="row in countries" :key="row.jurisdiction.id" :title="inLocale(row.jurisdiction, 'name', locale)">
        <template #actions>
          <UiButton v-if="mayWrite" size="sm" @click="acts.ask(row.jurisdiction.id, resource.load)">
            {{ t(row.answer ? 'legal.crossBorder.answer.askAgain' : 'legal.crossBorder.answer.ask') }}
          </UiButton>
        </template>
        <div class="country">
          <div class="country__answer">
            <AnswerBlock question="permanent_establishment" :answer="row.answer">
              <div v-if="!row.answer.conclusion" class="step">
                <ApprovalStep :approval="row.answer.approval ?? null" :may="mayConclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(row.answer)" @carry-out="acts.conclude(row.answer)" />
              </div>
            </AnswerBlock>
          </div>
          <BoxedRegion>
            <h3>{{ t('legal.crossBorder.presence.recorded') }}</h3>
            <DatedRecords v-if="row.presences.length > 0" :records="row.presences.map(said)" :may-write="mayWrite" correctable @confirm="acts.confirm" @correct="acts.record" @end="acts.end" />
            <p v-if="row.premises.length > 0" class="files">
              {{ t('legal.crossBorder.presence.premisesOnFile') }}: <bdi>{{ formatList(row.premises.map((one) => one.name), locale) }}</bdi>
            </p>
          </BoxedRegion>
          <DutyList v-if="row.obligations.length > 0" :duties="row.obligations" />
        </div>
      </PageSection>

      <PageSection v-if="meta.proposals.length > 0" :title="t('legal.crossBorder.supply.proposals')" :subtitle="t('legal.crossBorder.supply.proposalsNote')">
        <BoxedRegion><DatedRecords :records="meta.proposals.map(said)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" /></BoxedRegion>
      </PageSection>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.record { margin-block-start: var(--space-3); }
.country { display: grid; gap: var(--space-3); }
.country__answer { overflow: hidden; border: 1px solid var(--border); border-radius: var(--radius-lg); }
.step { margin-block-start: var(--space-2); }
h3 { margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.files { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
