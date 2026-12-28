<script setup>
/*
 * One finding: the record it is about, what the books say about it, what to do in the source system,
 * and what has been done.
 *
 * Nothing here says the record is wrong. Somebody who knows it can say why it is right, or ask for
 * it to be put right where it was written.
 */
import { computed, ref } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import AskDialog from '../../components/legal/audit/AskDialog.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactValue from '../../components/legal/audit/FactValue.vue';
import FinishRequest from '../../components/legal/audit/FinishRequest.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import PageSection from '../../components/PageSection.vue';
import RecordLink from '../../components/legal/audit/RecordLink.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RequestList from '../../components/legal/audit/RequestList.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useNamedBooks } from '../../composables/useBooks.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { inLanguage, monthsLabel, SEVERITY_TONES } from '../../lib/legalAudit.js';
import { useUiStore } from '../../stores/ui.js';

const { t, locale } = useI18n();
const { entityId } = useNamedBooks();
const ui = useUiStore();
const id = useRecordId('finding');

const resource = useEntityResource((entity, signal) => api.finding(entity, id.value, signal), () => id.value);
const finding = computed(() => resource.data.value?.data ?? null);
const meta = computed(() => resource.data.value?.meta ?? {});
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const date = (value) => formatDate(value, locale.value);

const values = computed(() => (finding.value?.evidence.values ?? []).map((value, index) => ({
    ...value, key: index, said: inLanguage(locale.value, value.value, value.value_ar ?? null),
})));

const STATE_TONES = { open: 'info', explained: 'neutral', gone: 'neutral' };

/* ── What can be done about it ─────────────────────────────────────────────────────────── */

const dialog = ref(null);
const explanation = ref('');
const act = useAct();

function open(which) {
    act.forget();
    explanation.value = '';
    dialog.value = which;
}

async function settle(work, said) {
    if (await act.run(work)) {
        dialog.value = null;
        ui.toast(t(said), 'success');
        resource.load();
    }
}

const explain = () => settle(() => api.explain(entityId.value, id.value, explanation.value), 'legal.audit.finding.explained');
const takeBack = () => settle(() => api.takeBackExplanation(entityId.value, id.value), 'legal.audit.finding.takenBack');

function asked() {
    dialog.value = null;
    resource.load();
}

/** The work of one request that is being finished. */
const finishing = ref(null);

function finished() {
    finishing.value = null;
    resource.load();
}
</script>

<template>
  <LegalPage :title="finding ? words(finding, 'title') : t('legal.audit.title')" whose :within="{ query: { company: finding?.company.id } }">
    <template v-if="finding" #actions>
      <router-link :to="{ name: 'legal.audit.check', params: { check: finding.check }, query: { entity: entityId, company: finding.company.id } }" class="others">{{ t('legal.audit.finding.others') }}</router-link>
    </template>

    <RecordState :resource="resource" :title="t('legal.audit.finding.notHere')" :body="t('legal.audit.finding.notHereBody')">
      <section class="lead">
        <p class="lead__chips">
          <StatusChip :tone="SEVERITY_TONES[finding.severity]" :label="t(`legal.audit.severity.${finding.severity}`)" />
          <StatusChip :tone="STATE_TONES[finding.state]" :label="t(`legal.audit.state.${finding.state}`)" />
          <StatusChip v-if="finding.new" tone="info" :label="t('legal.audit.state.new')" />
        </p>
        <h2 v-if="words(finding, 'note')" class="lead__said">{{ isolateFigures(words(finding, 'note')) }}</h2>

        <dl class="facts">
          <div v-if="finding.reference && finding.kind !== 'month'">
            <dt>{{ t('legal.audit.finding.record') }}</dt>
            <dd><RecordLink :reference="finding.reference" :kind="finding.kind" :link="finding.link" :company-id="finding.company.id" /></dd>
          </div>
          <div v-if="finding.date">
            <dt>{{ t('legal.audit.finding.date') }}</dt>
            <dd>{{ date(finding.date) }}</dd>
          </div>
          <div v-if="finding.amount !== null">
            <dt>{{ t('legal.audit.finding.amount') }}</dt>
            <dd><MoneyText :value="finding.amount" :currency="finding.currency" :decimals="finding.currency_decimals" /></dd>
          </div>
          <div v-if="finding.party">
            <dt>{{ t('legal.audit.finding.party') }}</dt>
            <dd :class="{ quiet: finding.party.name === null }">
              <bdi>{{ finding.party.withheld ? t('legal.audit.finding.partyWithheld') : finding.party.name ?? t('legal.audit.finding.partyUnknown') }}</bdi>
            </dd>
          </div>
          <div>
            <dt>{{ t('legal.audit.company') }}</dt>
            <dd><bdi>{{ finding.company.name }}</bdi></dd>
          </div>
          <div v-if="finding.other_company">
            <dt>{{ t('legal.audit.otherCompany') }}</dt>
            <dd><bdi>{{ finding.other_company.name }}</bdi></dd>
          </div>
          <div v-if="finding.affected_periods.length > 0">
            <dt>{{ t('legal.audit.finding.months') }}</dt>
            <dd>{{ monthsLabel(finding.affected_periods, { t, locale }) }}</dd>
          </div>
          <div>
            <dt>{{ t('legal.audit.finding.firstFound') }}</dt>
            <dd>{{ date(finding.first_seen_at) }}</dd>
          </div>
          <div v-if="finding.reopened_at">
            <dt>{{ t('legal.audit.finding.foundAgain') }}</dt>
            <dd>{{ date(finding.reopened_at) }}</dd>
          </div>
          <div>
            <dt>{{ t(finding.gone_at ? 'legal.audit.finding.goneSince' : 'legal.audit.finding.lastFound') }}</dt>
            <dd>{{ date(finding.gone_at ?? finding.last_seen_at) }}</dd>
          </div>
          <div>
            <dt>{{ t('legal.audit.finding.confidence') }}</dt>
            <dd>{{ t(`legal.audit.confidence.${finding.confidence}`) }}</dd>
          </div>
        </dl>
      </section>

      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

      <PageSection v-if="values.length > 0" :title="t('legal.audit.finding.compared')">
        <dl class="facts facts--framed">
          <div v-for="value in values" :key="value.key">
            <dt>{{ words(value, 'label') }}</dt>
            <dd v-if="value.withheld" class="quiet">{{ t('legal.audit.finding.withheld') }}</dd>
            <dd v-else><FactValue :value="value.said" :kind="value.kind" :currency="value.currency" :decimals="value.currency_decimals" /></dd>
          </div>
        </dl>
      </PageSection>

      <PageSection :title="t('legal.audit.finding.toDo')">
        <p class="prose">{{ isolateFigures(words(finding, 'remediation')) }}</p>
        <RefusalNote v-if="dialog === null" :reasons="act.refusals.value" />
        <div v-if="meta.may?.act && finding.state !== 'gone'" class="acts">
          <UiButton variant="primary" @click="open('ask')">{{ t('legal.audit.finding.ask') }}</UiButton>
          <UiButton v-if="finding.state === 'open'" @click="open('explain')">{{ t('legal.audit.finding.explain') }}</UiButton>
          <UiButton v-else :loading="act.busy.value" @click="takeBack">{{ t('legal.audit.finding.takeBack') }}</UiButton>
        </div>
      </PageSection>

      <PageSection v-if="finding.explanation" :title="t('legal.audit.finding.explanation')">
        <p class="prose prose--theirs"><bdi>{{ finding.explanation.withheld ? t('legal.audit.finding.wordsWithheld') : finding.explanation.words }}</bdi></p>
        <p class="by">
          {{ isolateFigures(t('legal.audit.finding.saidBy', { name: finding.explanation.by ?? '—', when: date(finding.explanation.at) })) }}
        </p>
        <p v-if="!finding.explanation.stands" class="by">{{ t('legal.audit.finding.standsNoMore') }}</p>
      </PageSection>

      <PageSection v-if="finding.requests.length > 0" :title="t('legal.audit.finding.requests')">
        <RequestList :requests="finding.requests" :entity="entityId" @finish="finishing = $event" @changed="resource.load()" />
      </PageSection>

      <ExplainNotes
        :title="t('legal.audit.finding.how')"
        :notes="[
          words(finding, 'method'),
          words(meta, 'not_an_audit_opinion'),
          words(meta, 'source_is_read_only'),
        ]"
      />

      <AskDialog
        :open="dialog === 'ask'"
        :people="finding.may_be_asked"
        :ask="(payload) => api.askToPutRight(entityId, id, payload)"
        @close="dialog = null"
        @asked="asked"
      />
      <FinishRequest :task="finishing" :entity="entityId" @close="finishing = null" @done="finished" />
      <ActDialog
        :open="dialog === 'explain'"
        :title="t('legal.audit.finding.explain')"
        :body="t('legal.audit.finding.explainBody')"
        :action="t('legal.audit.finding.explain')"
        :busy="act.busy.value"
        :refusals="act.refusals.value"
        :disabled="explanation.trim() === ''"
        @close="dialog = null"
        @done="explain"
      >
        <UiField :label="t('legal.audit.finding.explanation')" for-id="audit-explanation" required>
          <UiTextArea id="audit-explanation" v-model="explanation" />
        </UiField>
      </ActDialog>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.lead {
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.others { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.lead__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0 0 var(--space-2); }
.lead__said { margin: 0 0 var(--space-3); max-width: 60ch; font-size: var(--type-3); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
/* Two columns at most, ruled straight across: the gap between them is inside each cell. */
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, max(320px, 40%)), 1fr)); margin: 0; font-size: var(--type-1); }
.facts > div {
    display: grid;
    grid-template-columns: minmax(7rem, 11rem) minmax(0, 1fr);
    gap: var(--space-3);
    padding-block: var(--space-2);
    padding-inline-end: var(--space-5);
    border-block-start: 1px solid var(--border);
}
.facts > div:last-child:nth-child(odd) { grid-column: 1 / -1; }
.facts dt { color: var(--text-muted); }
.facts dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.facts dd.quiet { color: var(--text-muted); }
.facts--framed { overflow: hidden; padding-inline: var(--space-5); background: var(--surface); border-radius: var(--radius-lg); }
/* The frame is the first rule, over however many cells the first row has. */
.facts--framed > div { margin-block-start: -1px; }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.prose { margin: 0; max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.prose--theirs { white-space: pre-line; }
.by { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
@media (max-width: 640px) {
    .lead { padding: var(--space-4) var(--space-4); }
    .facts > div { grid-template-columns: minmax(0, 38%) minmax(0, 1fr); padding-inline-end: 0; }
    .facts--framed { padding-inline: var(--space-4); }
}
</style>
