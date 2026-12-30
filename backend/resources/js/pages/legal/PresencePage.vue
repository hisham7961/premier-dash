<script setup>
/*
 * People and premises in other countries, a country at a time: what the approved rules make of it, and beside that what is on record
 * there with what was counted of it. The question of an adviser is amber; one nobody asked is hatched.
 *
 * A rule can indicate exposure. Whether an establishment exists is a conclusion somebody qualified
 * writes and somebody else approves, and until then the page says that nobody has.
 */
import { computed } from 'vue';
import AnswerBlock from '../../components/legal/crossBorder/AnswerBlock.vue';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import DutyList from '../../components/legal/crossBorder/DutyList.vue';
import FigureText from '../../components/ui/FigureText.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PresenceRows from '../../components/legal/crossBorder/PresenceRows.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import StateBlock from '../../components/StateBlock.vue';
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

/* What was counted of one, a sentence each. What nobody counted is left out and never read as none. */
const factsOf = (row) => [
    row.personnel_count === null ? null : tn('legal.crossBorder.presence.people', row.personnel_count),
    row.days_present === null ? null : tn('legal.crossBorder.presence.daysThere', row.days_present),
    row.has_premises === null ? null : t(row.has_premises ? 'legal.crossBorder.presence.premises' : 'legal.crossBorder.presence.noPremises'),
    row.agent_concludes_contracts === null ? null : t(row.agent_concludes_contracts ? 'legal.crossBorder.presence.signs' : 'legal.crossBorder.presence.signsNot'),
].filter(Boolean);
const said = (row) => ({
    ...row,
    says: row.description ? `${t(`legal.crossBorder.presence.kind.${row.kind}`)}: ${row.description}` : t(`legal.crossBorder.presence.kind.${row.kind}`),
    facts: factsOf(row),
    note: [formatList(factsOf(row), locale.value), row.source_note].filter(Boolean).join('. '),
});
const hueOf = ({ answer }) => (answer && !answer.conclusion && answer.status === 'review_required' ? 'amber' : null);
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity :follows="['place', 'day']">
    <CrossBorderTabs />

    <ResourceState :resource="resource" :rows="5">
      <StateBlock v-if="countries.length === 0 && !viewed" state="empty" :body="`${t('legal.crossBorder.presence.none')} ${inLocale(meta, 'note', locale) ?? ''}`">
        <UiButton v-if="mayWrite" :loading="opening === 'presence'" @click="acts.record()">{{ t('legal.crossBorder.presence.record') }}</UiButton>
      </StateBlock>
      <Tile v-else rank="lead" :wide="12" :title="t('legal.crossBorder.presence.lead')">
        <div class="lead">
          <p class="count"><FigureText class="big" :metric="counted(meta.to_review)" kind="count" /></p>
          <div>
            <p v-if="countries.length === 0">{{ t(viewed ? 'legal.view.nothing' : 'legal.crossBorder.presence.none') }}</p>
            <p v-else>{{ isolateFigures(tn('legal.crossBorder.presence.outOf', meta.countries)) }}</p>
            <p v-if="meta.not_asked > 0">{{ isolateFigures(tn('legal.crossBorder.presence.notAsked', meta.not_asked)) }}</p>
            <p>{{ inLocale(meta, 'note', locale) }}</p>
          </div>
          <UiButton v-if="mayWrite" class="record" size="sm" :loading="opening === 'presence'" @click="acts.record()">{{ t('legal.crossBorder.presence.record') }}</UiButton>
        </div>
      </Tile>

      <section v-for="row in countries" :key="row.jurisdiction.id" class="country">
        <Gripping form="step" :wide="7">
          <template #lead="{ grips }">
            <Tile :hue="hueOf(row)" :title="inLocale(row.jurisdiction, 'name', locale)" :wide="12" :grips="grips">
              <AnswerBlock class="verdict" question="permanent_establishment" :answer="row.answer" bare>
                <div v-if="!row.answer.conclusion" class="step">
                  <ApprovalStep :approval="row.answer.approval ?? null" :may="mayConclude" :action="t('legal.crossBorder.presence.conclude')" @ask="acts.askConclusion(row.answer, inLocale(row.jurisdiction, 'name', locale))" @carry-out="acts.conclude(row.answer, inLocale(row.jurisdiction, 'name', locale))" />
                </div>
              </AnswerBlock>
              <p v-if="mayWrite" class="again">
                <UiButton size="sm" @click="acts.ask(row.jurisdiction.id, resource.load)">
                  {{ t(row.answer ? 'legal.crossBorder.answer.askAgain' : 'legal.crossBorder.answer.ask') }}
                </UiButton>
              </p>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile :title="t('legal.crossBorder.presence.recorded')" :wide="12" :grips="grips">
              <PresenceRows v-if="row.presences.length > 0" :records="row.presences.map(said)" :as-of="meta.as_of" :may-write="mayWrite" @confirm="acts.confirm" @correct="acts.record" @end="acts.end" />
              <p v-if="row.premises.length > 0" class="files">
                {{ t('legal.crossBorder.presence.premisesOnFile') }}: <bdi>{{ formatList(row.premises.map((one) => one.name), locale) }}</bdi>
              </p>
            </Tile>
          </template>
        </Gripping>
        <Tile v-if="row.obligations.length > 0" class="duties" :wide="12" :title="t('legal.crossBorder.presence.duties')"><DutyList :duties="row.obligations" placed /></Tile>
      </section>

      <Sheet v-if="meta.proposals.length > 0">
        <SheetPart :title="t('legal.crossBorder.supply.proposals')" :note="t('legal.crossBorder.supply.proposalsNote')">
          <DatedRecords :records="meta.proposals.map(said)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" />
        </SheetPart>
      </Sheet>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.lead { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.lead p { margin: 0; }
.lead .count { font-size: var(--type-7); line-height: var(--leading-tight); color: var(--text); }
.record { margin-inline-start: auto; }
.country { display: grid; gap: var(--space-3); }
.duties { --table-inset: 0px; --table-ground: transparent; }
.duties :deep(.findings) { margin-block: calc(-1 * var(--space-3)); }
.step { margin-block-start: var(--space-4); }
.again { margin: auto 0 0; padding-block-start: var(--space-5); }
.files { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
