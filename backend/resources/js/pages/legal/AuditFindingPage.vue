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
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import RecordLink from '../../components/legal/audit/RecordLink.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RequestList from '../../components/legal/audit/RequestList.vue';
import SaidValues from '../../components/legal/audit/SaidValues.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useNamedBooks } from '../../composables/useBooks.js';
import { useRecordResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { inLanguage, monthsLabel, SEVERITY_TONES } from '../../lib/legalAudit.js';
import { useUiStore } from '../../stores/ui.js';

const { t, locale } = useI18n();
const { entityId } = useNamedBooks();
const ui = useUiStore();
const id = useRecordId('finding');

const resource = useRecordResource((entity, signal) => api.finding(entity, id.value, signal), () => id.value);
const finding = computed(() => resource.data.value?.data ?? null);
const meta = computed(() => resource.data.value?.meta ?? {});
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const date = (value) => formatDate(value, locale.value);

const told = computed(() => (finding.value?.evidence.values ?? []).map((value, index) => ({
    ...value, key: index, label: words(value, 'label'), value: inLanguage(locale.value, value.value, value.value_ar ?? null),
})));

/** Where the books hold one other amount of the same currency, the amount of the finding stands beside it, to be compared. */
const values = computed(() => {
    const { amount, currency, currency_decimals: decimals, reference } = finding.value ?? {};
    const others = told.value.filter((value) => value.kind === 'money' && !value.withheld && value.currency === currency);

    return amount && reference && others.length === 1 ? [{ key: 'own', label: reference, value: amount, kind: 'money', currency, currency_decimals: decimals }, ...told.value] : told.value;
});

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

/** It is this reader's to take up: open, and nobody was asked yet. */
const asksNow = computed(() => Boolean(meta.value.may?.act) && finding.value?.state === 'open' && finding.value.requests.length === 0);

/** The work of one request that is being finished. */
const finishing = ref(null);

function finished() {
    finishing.value = null;
    resource.load();
}
</script>

<template>
  <LegalPage :title="finding ? words(finding, 'title') : t('legal.audit.title')" whose :within="{ query: { company: finding?.company.id } }">

    <RecordState :resource="resource" :title="t('legal.audit.finding.notHere')" :body="t('legal.audit.finding.notHereBody')">
      <Gripping form="step" :wide="8" :reach="120" :rows="values.length > 0 ? [250, 200] : [250, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :grips="grips" :title="t('legal.audit.finding.one')">
            <p class="chips">
              <StatusChip :tone="SEVERITY_TONES[finding.severity]" :label="t(`legal.audit.severity.${finding.severity}`)" />
              <StatusChip :tone="STATE_TONES[finding.state]" :label="t(`legal.audit.state.${finding.state}`)" />
              <StatusChip v-if="finding.new" tone="info" :label="t('legal.audit.state.new')" />
            </p>
            <h2 v-if="words(finding, 'note')" class="said">{{ isolateFigures(words(finding, 'note')) }}</h2>
            <dl class="facts facts--first">
              <div v-if="finding.amount !== null">
                <dt>{{ t('legal.audit.finding.amount') }}</dt>
                <dd class="amount big"><MoneyText :value="finding.amount" :currency="finding.currency" :decimals="finding.currency_decimals" /></dd>
              </div>
              <div v-if="finding.reference && finding.kind !== 'month'">
                <dt>{{ t('legal.audit.finding.record') }}</dt>
                <dd><RecordLink :reference="finding.reference" :kind="finding.kind" :link="finding.link" :company-id="finding.company.id" /></dd>
              </div>
              <div v-if="finding.date">
                <dt>{{ t('legal.audit.finding.date') }}</dt>
                <dd>{{ date(finding.date) }}</dd>
              </div>
            </dl>
            <template v-if="values.length > 0">
              <h3 class="push part">{{ t('legal.audit.finding.compared') }}</h3>
              <SaidValues :values="values" :withheld="t('legal.audit.finding.withheld')">
                <template #default="{ value }"><FactValue :value="value.value" :kind="value.kind" :currency="value.currency" :decimals="value.currency_decimals" /></template>
              </SaidValues>
            </template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <!-- What settles it, and who can: on the signal while it is open and this reader may act. -->
          <Tile :class="{ 'on-signal': asksNow }" :hue="asksNow ? 'lime' : null" :grips="grips" :title="t('legal.audit.finding.toDo')">
            <p class="prose">{{ isolateFigures(words(finding, 'remediation')) }}</p>
            <RefusalNote v-if="dialog === null" :reasons="act.refusals.value" />
            <div v-if="meta.may?.act && finding.state !== 'gone'" class="acts push">
              <UiButton :variant="asksNow ? 'primary' : 'secondary'" @click="open('ask')">{{ t('legal.audit.finding.ask') }}</UiButton>
              <UiButton v-if="finding.state === 'open'" variant="ghost" @click="open('explain')">{{ t('legal.audit.finding.explain') }}</UiButton>
              <UiButton v-else variant="ghost" :loading="act.busy.value" @click="takeBack">{{ t('legal.audit.finding.takeBack') }}</UiButton>
            </div>
          </Tile>
        </template>
        <!-- With values to set beside each other the lead is tall, and the facts stand next to it; without them it is as low as what it says, and the facts run under both. -->
        <Teleport defer to="#finding-facts" :disabled="values.length > 0">
        <Tile :title="t('legal.audit.company')" :period="finding.company.name">
          <dl class="facts">
            <div v-if="finding.party">
              <dt>{{ t('legal.audit.finding.party') }}</dt>
              <dd :class="{ quiet: finding.party.name === null }">
                <bdi>{{ finding.party.withheld ? t('legal.audit.finding.partyWithheld') : finding.party.name ?? t('legal.audit.finding.partyUnknown') }}</bdi>
              </dd>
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
          <template #foot><router-link :to="{ name: 'legal.audit.check', params: { check: finding.check }, query: { entity: entityId, company: finding.company.id } }" class="others">{{ t('legal.audit.finding.others') }}</router-link></template>
        </Tile>
        </Teleport>
      </Gripping>
      <div v-show="values.length === 0" id="finding-facts" />

      <TileGrid v-if="finding.explanation || finding.requests.length > 0">
        <Tile v-if="finding.explanation" :hue="finding.explanation.stands ? 'sky' : null" :wide="finding.requests.length > 0 ? 5 : 12" :title="t('legal.audit.finding.explanation')">
          <p class="prose prose--theirs"><bdi>{{ finding.explanation.withheld ? t('legal.audit.finding.wordsWithheld') : finding.explanation.words }}</bdi></p>
          <p class="by">
            {{ isolateFigures(t('legal.audit.finding.saidBy', { name: finding.explanation.by ?? '—', when: date(finding.explanation.at) })) }}
          </p>
          <p v-if="!finding.explanation.stands" class="by">{{ t('legal.audit.finding.standsNoMore') }}</p>
        </Tile>
        <Tile v-if="finding.requests.length > 0" :wide="finding.explanation ? 7 : 12" :title="t('legal.audit.finding.requests')">
          <RequestList :requests="finding.requests" :entity="entityId" @finish="finishing = $event" @changed="resource.load()" />
        </Tile>
      </TileGrid>
      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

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
.others { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-underline-offset: 4px; }
.chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; }
.said { max-inline-size: 34ch; margin: var(--space-3) 0 0; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9.5rem), 1fr)); gap: var(--space-3) var(--space-4); margin: 0; }
.facts dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.facts dd { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.facts--first { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-6); margin-block-start: var(--space-4); }
.amount { font-size: clamp(30px, 3.6vw, var(--type-6)) !important; line-height: var(--leading-tight) !important; }
.quiet { color: var(--text-2); }
.part { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.push { margin-block-start: auto; padding-block-start: var(--space-5); }
.prose { max-inline-size: 68ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.prose--theirs { font-size: var(--type-3); }
.by { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
