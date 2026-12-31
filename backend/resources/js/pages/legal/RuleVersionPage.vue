<script setup>
/*
 * One rule in one of its versions, read as a clause: on whom it falls and what it lays down lead, with the next step of
 * its way to force beside them. Under them one sheet: the way station by station, the text it rests on, the cases it has
 * to pass, what differs from the version in force and a bench to try it on; what it reads and its other versions are the margin.
 *
 * A rule that a model wrote says so in the first window, and stays a proposal until a person answers for it.
 */
import { computed, ref } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import CaseRows from '../../components/legal/law/CaseRows.vue';
import Differences from '../../components/legal/law/Differences.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Tile from '../../components/layout/Tile.vue';
import RuleLead from '../../components/legal/law/RuleLead.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Stations from '../../components/marks/Stations.vue';
import StateBlock from '../../components/StateBlock.vue';
import TextsBehind from '../../components/legal/law/TextsBehind.vue';
import TryRule from '../../components/legal/law/TryRule.vue';
import UiButton from '../../components/UiButton.vue';
import { legalRules as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { formatDateTime } from '../../lib/format.js';
import { daysCovered } from '../../lib/legalSources.js';
import { markForm, VERSION_TONES } from '../../lib/legalLaw.js';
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

const isLive = computed(() => sheet.value.live_version_id === version.value.id);
const reads = computed(() => sheet.value.reads.map((input) => ({ ...input, id: input.name })));

/** The way to force, station by station: who took each step and when, and what the next one asks. */
const stations = computed(() => sheet.value.path.steps.map((step) => ({
    key: step.step,
    name: said(step.name, locale.value),
    state: { done: 'done', now: 'now' }[step.state] ?? 'ahead',
    when: step.state === 'done' ? inOneLine([step.by && asWritten(step.by), step.at && formatDateTime(step.at, locale.value)], locale.value) || null : null,
    stateName: step.state === 'now' ? t('legal.law.now') : t(step.state === 'done' ? 'legal.frame.done' : 'legal.frame.notDone'),
    note: step.state === 'now' && sheet.value.path.next ? said(sheet.value.path.next, locale.value) : step.state === 'open' ? said(step.note, locale.value) : null,
})));

/** While a step is left the way leads the sheet. Once all of them are taken it is what was: folded at the foot, and gone where the version is in force. */
const isWalked = computed(() => !sheet.value.path.next && sheet.value.path.steps.every(({ state }) => state === 'done'));
const isOnItsWay = computed(() => (isLive.value ? Boolean(sheet.value.path.next) : !isWalked.value));

const versions = computed(() => sheet.value.versions.map((one) => ({
    key: one.id,
    name: asWritten(one.version_label),
    ...(one.is_this ? {} : { to: { name: 'legal.rule', params: { version: one.id } } }),
    about: [inOneLine([one.pack_version && t('legal.law.inPackVersion', { name: asWritten(one.pack_version.version_label) }), one.effective_from && daysCovered(one.effective_from, one.effective_to, words.value)], locale.value)],
    state: said(one.worded, locale.value),
    tone: VERSION_TONES[one.status] ?? 'neutral',
})));

/** One that is over is read for what came in its place: all of them stand under the one in force then, and else in the margin. */
const isPast = computed(() => !isLive.value && !sheet.value.path.next && versions.value.length > 1);
const versionsBeside = computed(() => versions.value.length > 1 && !isPast.value);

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
    <StateBlock v-if="record.error.value?.status === 404" state="empty" :title="t('legal.law.ruleNotHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="8">
      <template #coming="{ state, told }"><PageComing :state="state" :told="told" @retry="record.load()" /></template>
      <RuleLead :sheet="sheet" :acts="acts" :busy="busy" :refusals="refusals" @act="act">
        <template v-if="mayKeep" #acts><UiButton size="sm" variant="secondary" :to="writing">{{ t('legal.source.correct') }}</UiButton></template>
        <template v-if="isPast" #under><Tile :title="tn('legal.law.versionsOf', versions.length)" :wide="12"><RowList :rows="versions" bare /></Tile></template>
      </RuleLead>

      <Sheet>
        <SheetPart v-if="isOnItsWay" :title="t('legal.law.path')" beside>
          <template v-if="mayKeep" #acts><UiButton variant="ghost" size="sm" @click="doing = 'mark'">{{ t('legal.law.mark') }}</UiButton></template>
          <Stations :items="stations" :label="t('legal.law.path')" hue="sky" />
        </SheetPart>

        <TextsBehind ref="texts" :sheet="sheet" :may-keep="mayKeep" @changed="record.load()" />

        <SheetPart :title="t('legal.law.itsCases')" :note="t('legal.law.itsCasesNote')" beside>
          <CaseRows v-if="sheet.tried?.cases.length > 0" :cases="sheet.tried.cases" bare />
          <NothingYet v-else :text="t('legal.law.noCases')" />
        </SheetPart>

        <SheetPart v-if="sheet.changes" :title="t('legal.law.against', { name: asWritten(sheet.changes.from.version_label) })" beside>
          <p v-if="!sheet.changes.is_replaced_by_it" class="warn">{{ t('legal.law.doesNotReplace') }}</p>
          <Differences v-if="sheet.changes.differs.length > 0" :differs="sheet.changes.differs" />
          <NothingYet v-else :text="t('legal.law.saysTheSame')" />
        </SheetPart>

        <TryRule v-if="!auth.isFromOutside" :sheet="sheet" />

        <FoldedPart v-if="isWalked && !isLive" :label="t('legal.law.wayTaken')" :says="t('legal.law.stepsDone', { n: stations.length, all: stations.length })">
          <Stations :items="stations" :label="t('legal.law.wayTaken')" hue="sky" />
        </FoldedPart>

        <template v-if="reads.length > 0 || versionsBeside" #margin>
          <section v-if="reads.length > 0" class="aside">
            <h3>{{ t('legal.law.reads') }}</h3>
            <dl class="reads">
              <div v-for="row in reads" :key="row.id">
                <dt>{{ said(row.label, locale) }}</dt>
                <dd>{{ inOneLine([said(row.type, locale), row.unit_name && said(row.unit_name, locale), row.reads.code !== 'one' && said(row.reads, locale)], locale) }}</dd>
                <dd>{{ said(row.source, locale) }}</dd>
                <dd v-if="row.is_protected">{{ t('legal.law.protected') }}</dd>
              </div>
            </dl>
          </section>
          <section v-if="versionsBeside" class="aside">
            <h3>{{ tn('legal.law.versionsOf', versions.length) }}</h3>
            <RowList :rows="versions" bare />
          </section>
        </template>
      </Sheet>
    </ResourceState>

    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="record.load()" />
  </LegalPage>
</template>

<style scoped>
.warn { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.aside + .aside { margin-block-start: var(--space-5); }
.aside h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.reads { display: grid; gap: var(--space-3); margin: 0; }
.reads dt { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.reads dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
