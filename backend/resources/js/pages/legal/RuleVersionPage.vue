<script setup>
/*
 * One rule in one of its versions: what it asks and of what, what it gives where it applies, the
 * text it rests on, the cases it has to pass and the way it still has to go.
 *
 * A rule that a model wrote says so at the top, and stays a proposal until a person answers for it.
 */
import { computed, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import CaseRows from '../../components/legal/law/CaseRows.vue';
import ConditionTree from '../../components/legal/law/ConditionTree.vue';
import DataTable from '../../components/DataTable.vue';
import Differences from '../../components/legal/law/Differences.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PathSteps from '../../components/legal/law/PathSteps.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TextsBehind from '../../components/legal/law/TextsBehind.vue';
import TryRule from '../../components/legal/law/TryRule.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalRules as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { markForm, sureness, versionLine, VERSION_TONES } from '../../lib/legalLaw.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const id = useRecordId('version');
const words = computed(() => ({ t, locale: locale.value }));

const record = useCompanyResource((signal) => api.sheet(id.value, signal), () => id.value);
const sheet = computed(() => record.data.value?.data ?? null);
const version = computed(() => sheet.value.version);
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions') && version.value.may_still_change);
const title = computed(() => (sheet.value ? inLocale(sheet.value.rule, 'title', locale.value) : t('legal.trail.rule')));
const of = computed(() => [sheet.value.pack.id, sheet.value.rule.id, version.value.id]);

const isProposal = computed(() => version.value.provenance === 'ai_proposed');
const gives = computed(() => sheet.value.gives.map(({ field, label, value, rule, note }) => ({
    key: field,
    label: said(label, locale.value),
    value: said(value, locale.value),
    note: rule ? inLocale(rule, 'title', locale.value) : note && said(note, locale.value),
})));

const reads = computed(() => sheet.value.reads.map((input) => ({ ...input, id: input.name })));
const columns = computed(() => [
    { key: 'label', label: t('legal.law.what'), primary: true, prose: true },
    { key: 'type', label: t('legal.law.kindOfAnswer'), prose: true },
    { key: 'source', label: t('legal.law.takenFrom'), prose: true },
]);

const versions = computed(() => sheet.value.versions.map((one) => ({
    key: one.id,
    name: asWritten(one.version_label),
    ...(one.is_this ? {} : { to: { name: 'legal.rule', params: { version: one.id } } }),
    about: [inOneLine([one.pack_version && t('legal.law.inPackVersion', { name: asWritten(one.pack_version.version_label) }), one.effective_from && versionLine(one, words.value)], locale.value)],
    state: said(one.worded, locale.value),
    tone: VERSION_TONES[one.status] ?? 'neutral',
})));

/* ── The way to force ──────────────────────────────────────────────────────────────────── */

const { busy, refusals, run } = useAct();
const texts = ref(null);
const doing = ref(null);

/** Where the first text nobody has compared is held beside the original: the page of its source. */
const uncompared = computed(() => sheet.value.trust.sources.find(({ verification_state: checked }) => checked !== 'human_verified') ?? null);

const writing = computed(() => ({ name: 'legal.rule.write', params: { pack: sheet.value.pack.id }, query: { rule: sheet.value.rule.id, correct: version.value.id } }));
const acts = computed(() => ({
    claimed: { label: t('legal.law.answerFor') },
    cited: { label: t('legal.law.cite') },
    ...(uncompared.value ? { compared: { label: t('legal.source.openSource'), to: { name: 'legal.source', params: { source: uncompared.value.id } } } } : {}),
    dated: { label: t('legal.law.setDays'), to: writing.value },
    tested: { label: t('legal.law.putRight'), to: writing.value },
    reviewed: { label: t('legal.law.markChecked') },
    asked: { label: t('legal.shared.askApproval') },
    approved: { label: t('legal.shared.openApprovals'), to: '/legal/approvals' },
    in_force: { label: t('legal.law.putInForce') },
    published: { label: t('legal.law.openPack'), to: { name: 'legal.pack', params: { pack: sheet.value.pack.id }, query: { version: sheet.value.pack_version.id } } },
}));

async function act(step) {
    if (step === 'cited') { texts.value.cite(); return; }
    if (step === 'claimed') { doing.value = 'claim'; return; }

    const done = await run(() => ({
        reviewed: () => api.mark(...of.value, { status: 'reviewed' }),
        asked: () => api.askToActivate(...of.value),
        in_force: () => api.activate(...of.value, sheet.value.path.approval.id),
    }[step]()));
    if (done) record.load();
}

const form = computed(() => doing.value && {
    claim: () => ({
        title: t('legal.law.answerFor'),
        action: t('legal.law.answerFor'),
        body: t('legal.law.answerForBody'),
        fields: [{ key: 'note', type: 'long', label: t('legal.law.whatYouRead'), required: true }],
        send: (body) => api.answerFor(...of.value, body),
    }),
    mark: () => ({ ...markForm(version.value, sheet.value.marks, words.value), send: (body) => api.mark(...of.value, body) }),
}[doing.value]());
</script>

<template>
  <LegalPage :title="title" :whose="sheet && inLocale(sheet.place, 'name', locale)">
    <template v-if="sheet && mayKeep" #actions>
      <OpenableLink :to="writing" class="write">{{ t('legal.source.correct') }}</OpenableLink>
    </template>

    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.law.ruleNotHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="8">
      <LeadFigure :label="said(sheet.rule.kind, locale)" :statement="said(version.worded.status, locale)">
        <p class="scope">
          <OpenableName :to="{ name: 'legal.pack', params: { pack: sheet.pack.id }, query: { version: sheet.pack_version.id } }"><bdi>{{ inLocale(sheet.pack, 'title', locale) }}</bdi></OpenableName>,
          <OpenableName :to="{ name: 'legal.jurisdiction', params: { place: sheet.place.id } }"><bdi>{{ inLocale(sheet.place, 'name', locale) }}</bdi></OpenableName>
        </p>
        <p class="scope">{{ isolateFigures(versionLine(version, words)) }}</p>
        <p v-if="version.status_note" class="scope"><bdi>{{ version.status_note }}</bdi></p>
        <template v-if="sheet.pack.test_only || isProposal" #answer>
          <template v-if="sheet.pack.test_only">
            <StatusChip tone="info" :label="t('legal.law.invented')" />
            <p class="means">{{ t('legal.law.inventedMeans') }}</p>
          </template>
          <template v-if="isProposal">
            <StatusChip tone="warning" :label="t('legal.law.byModel', { sure: sureness(version.confidence, locale) })" />
            <p class="means">{{ t('legal.law.byModelMeans') }}</p>
          </template>
        </template>
      </LeadFigure>

      <PageSection v-if="sheet.live_version_id !== version.id || sheet.path.next" :title="t('legal.law.path')">
        <template v-if="mayKeep" #actions>
          <UiButton variant="ghost" size="sm" @click="doing = 'mark'">{{ t('legal.law.mark') }}</UiButton>
        </template>
        <PathSteps :path="sheet.path" :acts="acts" :busy="busy" :refusals="refusals" @act="act" />
      </PageSection>

      <PageSection :title="t('legal.law.asks')">
        <div class="boxed"><ConditionTree :node="sheet.asks" /></div>
      </PageSection>

      <PageSection :title="t('legal.law.gives')">
        <div v-if="gives.length > 0" class="boxed"><FactList :facts="gives" /></div>
        <NothingYet v-else :text="t('legal.law.givesOnly')" />
      </PageSection>

      <PageSection v-if="reads.length > 0" :title="t('legal.law.reads')" framed>
        <DataTable :columns="columns" :rows="reads">
          <template #cell-label="{ row }">
            {{ said(row.label, locale) }}
            <span v-if="row.is_protected" class="under">{{ t('legal.law.protected') }}</span>
          </template>
          <template #cell-type="{ row }">{{ inOneLine([said(row.type, locale), row.unit_name && said(row.unit_name, locale), row.reads.code !== 'one' && said(row.reads, locale)], locale) }}</template>
          <template #cell-source="{ row }">{{ said(row.source, locale) }}</template>
        </DataTable>
      </PageSection>

      <TextsBehind ref="texts" :sheet="sheet" :may-keep="mayKeep" @changed="record.load()" />

      <PageSection :title="t('legal.law.itsCases')" :subtitle="t('legal.law.itsCasesNote')">
        <CaseRows v-if="sheet.tried?.cases.length > 0" :cases="sheet.tried.cases" />
        <NothingYet v-else :text="t('legal.law.noCases')" />
      </PageSection>

      <PageSection v-if="sheet.changes" :title="t('legal.law.against', { name: asWritten(sheet.changes.from.version_label) })">
        <p v-if="!sheet.changes.is_replaced_by_it" class="warn">{{ t('legal.law.doesNotReplace') }}</p>
        <div v-if="sheet.changes.differs.length > 0" class="boxed"><Differences :differs="sheet.changes.differs" /></div>
        <NothingYet v-else :text="t('legal.law.saysTheSame')" />
      </PageSection>

      <TryRule v-if="!auth.isFromOutside" :sheet="sheet" />

      <PageSection v-if="versions.length > 1" :title="tn('legal.law.versionsOf', versions.length)">
        <RowList :rows="versions" />
      </PageSection>
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="record.load()" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.scope a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.means { margin: var(--space-2) 0 var(--space-3); max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.boxed { padding: var(--space-3) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.warn { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.write { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
