<script setup>
/*
 * One thing that is asked of the business: who asks and where it is written, whether it applies, and
 * whether it is met. How it stands leads, over the way of the days somebody looked and the ones that come; the look itself is the act on
 * lime beside it, and the day it is due stands there too. Where it is written, what was found, the controls and the papers are one sheet.
 *
 * Only an assessment says it is met: somebody looked, on a date, at documents that are named. A
 * document on its own changes nothing.
 */
import { computed, ref, watch } from 'vue';
import DotCount from '../../components/layout/DotCount.vue';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import EvidenceList from '../../components/legal/compliance/EvidenceList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import Gripping from '../../components/layout/Gripping.vue';
import RunRows from '../../components/legal/compliance/RunRows.vue';
import RecordState from '../../components/legal/RecordState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Stations from '../../components/marks/Stations.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useEntityResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useStepsAbout } from '../../components/legal/compliance/useStepsAbout.js';
import WhereWritten from '../../components/legal/compliance/WhereWritten.vue';
import { daysUntil, modulePlace, quoted, said, toneOf } from '../../lib/compliance.js';
import {
    applicabilityFields, assessmentFields, blockingFields, controlLinkFields, evidenceFields, requirementEdits, requirementHeld, reviewFields,
} from '../../lib/complianceForms.js';
import { isolateFigures } from '../../components/figureText.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isOpenReview } from '../../lib/legalWork.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, tn, locale } = useI18n();
const { entityId } = useLegalEntity();
const id = useRecordId('requirement');
const moduleKey = useRecordId('module');

const version = ref(0);
const actions = useComplianceActions(() => { version.value += 1; });
const { form, mayWrite, busy } = actions;

const answer = useEntityResource((entity, signal) => api.requirement(entity, id.value, signal), () => id.value);
watch(version, () => answer.load());

const asked = computed(() => answer.data.value?.data ?? null);
const words = computed(() => answer.data.value.meta.words);
const standing = computed(() => asked.value.retired_at === null);
const entered = computed(() => asked.value.origin === 'entered');
const subject = computed(() => `compliance-requirements/${id.value}`);
/** Somebody was asked to review it and has not finished. That one is given on, and no second is asked for. */
const isAsked = computed(() => asked.value.work.some(isOpenReview));

const applies = computed(() => asked.value.applicability === 'applies');
/** How it stands, in the word the server has for it. */
/** Somebody may look at it, and a look is wanted: not where it is met and the next look is still ahead. */
const mayLook = computed(() => mayWrite.value && standing.value && applies.value);
const atRest = computed(() => asked.value.status === 'met' && !(asked.value.next_review_on && daysUntil(asked.value.next_review_on) < 0));
const wantsLook = computed(() => mayLook.value && !atRest.value);
const stands = computed(() => (!standing.value ? t('legal.compliance.requirement.noLongerAsked') : said(asked.value, locale.value, applies.value ? 'status_label' : 'applicability_label')));
const reasons = computed(() => [
    !standing.value && said(asked.value, locale.value, 'retired_because'),
    ...['applicability_reason', 'missing_facts', 'status_reason'].map((key) => said(asked.value, locale.value, key)),
].filter(Boolean));
const due = computed(() => (asked.value.due_on && standing.value ? daysUntil(asked.value.due_on) : null));
/** Nothing but the assessment is waited for: what the law says stands under it, for whoever makes it reads that first. */
const isBeside = computed(() => wantsLook.value && due.value === null);
const far = (n) => (n === 0 ? t('legal.compliance.due.today') : tn(n < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', Math.abs(n), { n: formatNumber(Math.abs(n), { locale: locale.value }) }));
/** The days somebody looked, the oldest first, and the ones that come. */
const way = computed(() => {
    const looked = asked.value.assessments.slice(0, 4).reverse().map((one) => ({
        key: `a${one.id}`, on: one.assessed_on, name: said(one, locale.value, 'outcome_label'), state: one.outcome === 'not_met' ? 'late' : 'done', note: one.assessed_by,
    }));
    const ahead = standing.value ? [
        asked.value.due_on && { key: 'due', on: asked.value.due_on, name: t('legal.compliance.requirement.dueOn') },
        asked.value.next_review_on && { key: 'next', on: asked.value.next_review_on, name: t('legal.compliance.requirement.nextReviewOn') },
    ].filter(Boolean).map((one) => ({ ...one, state: daysUntil(one.on) < 0 ? 'late' : 'ahead', stateName: isolateFigures(far(daysUntil(one.on))) })).sort((a, b) => a.on.localeCompare(b.on)) : [];

    return [...looked, ...ahead].map((one) => ({ ...one, when: formatDate(one.on, locale.value) }));
});

const patch = (payload) => api.reviseRequirement(entityId.value, id.value, payload);

const assess = () => actions.ask({
    title: t('legal.compliance.requirement.assess'),
    note: asked.value.assessments.length > 0 ? t('legal.compliance.requirement.assessNote') : null,
    fields: assessmentFields(t, words.value, { restsOnPolicy: Boolean(asked.value.source.policy) }),
    save: (values) => api.assess(entityId.value, id.value, values),
});
const revise = () => actions.ask({
    title: t('legal.compliance.requirement.revise'),
    note: entered.value ? null : t('legal.compliance.requirement.lawKeepsItsWords'),
    fields: requirementEdits(t, asked.value),
    held: requirementHeld(asked.value),
    save: patch,
});
const block = () => actions.ask({
    title: t('legal.compliance.requirement.block'),
    fields: blockingFields(t),
    save: (values) => patch({ status: 'blocked', ...values }),
});
const unblock = () => actions.act('unblock', () => patch({ status: 'unknown' }));
const setAside = () => actions.ask({
    title: t('legal.compliance.requirement.setAside'),
    fields: applicabilityFields(t),
    save: (values) => patch({ applicability: 'does_not_apply', ...values }),
});
const takeUp = () => actions.act('takeUp', () => patch({ applicability: 'applies' }));
const askReview = () => actions.ask({
    title: t('legal.compliance.review.ask'),
    fields: reviewFields(t, moduleKey.value),
    save: (values) => api.askForReview(entityId.value, subject.value, values),
    saveLabel: t('legal.compliance.review.ask'),
});
const { shown, begin } = useStepsAbout(actions, entityId, () => ({ compliance_requirement_id: asked.value.id }));
const attach = () => actions.ask({
    title: t('legal.compliance.evidence.add'),
    note: t('legal.compliance.requirement.documentsDoNotDecide'),
    fields: evidenceFields(t),
    save: (values) => api.attach(entityId.value, subject.value, values),
});
const detach = (one) => actions.act(`detach-${one.id}`, () => api.detach(entityId.value, subject.value, one.id));
const linkControl = () => actions.ask({
    title: t('legal.compliance.requirement.linkControl'),
    fields: controlLinkFields(t),
    save: ({ control }) => api.linkControl(entityId.value, id.value, control),
});
const unlinkControl = (control) => actions.act(`unlink-${control.id}`, () => api.unlinkControl(entityId.value, id.value, control.id));
</script>

<template>
  <LegalPage
    :title="asked ? said(asked, locale, 'title') : t(`legal.modules.${workspace}`)"
    :subtitle="asked ? said(asked, locale, 'source_label') : null"
    whose
    :within="{ label: asked ? said(asked, locale, 'module_label') : t(`legal.modules.${workspace}`) }"
  >
    <RecordState :resource="answer" :title="t('legal.compliance.requirement.notHere')" :body="t('legal.compliance.notHereBody')">
      <Gripping form="step" :wide="isBeside ? 7 : wantsLook || due !== null ? 8 : 12" :rows="[150, 120]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.compliance.report.status')" :wide="12" :grips="grips">
            <p class="standing">{{ stands }}</p>
            <p v-for="why in reasons" :key="why" class="why">{{ why }}</p>
            <p class="quiet">{{ t('legal.compliance.ownedBy', { name: quoted(asked.owner?.name) || t('legal.compliance.nobody') }) }}</p>
            <p v-if="asked.assessments.length === 0 && !wantsLook" class="quiet">{{ t('legal.compliance.requirement.notAssessed') }}</p>
            <p v-if="way.length < 2 && asked.assessments.length === 0 && asked.next_review_on" class="note">{{ t('legal.compliance.requirement.nextReview', { date: formatDate(asked.next_review_on, locale) }) }}</p>
            <Stations v-if="way.length > 1" class="way" :items="way" :label="t('legal.compliance.requirement.assessments')" />
            <p v-if="mayWrite && standing" class="do do--foot">
              <UiButton v-if="mayLook && !wantsLook" size="sm" @click="assess">{{ t('legal.compliance.requirement.assess') }}</UiButton>
              <UiButton size="sm" @click="revise">{{ t('legal.compliance.revise') }}</UiButton>
              <UiButton v-if="!isAsked" size="sm" @click="askReview">{{ t('legal.compliance.review.ask') }}</UiButton>
              <UiButton size="sm" @click="begin">{{ t('legal.compliance.workflow.begin') }}</UiButton>
              <UiButton v-if="asked.status === 'blocked'" size="sm" :loading="busy === 'unblock'" @click="unblock">{{ t('legal.compliance.requirement.unblock') }}</UiButton>
              <UiButton v-else-if="applies" size="sm" variant="ghost" @click="block">{{ t('legal.compliance.requirement.block') }}</UiButton>
              <UiButton v-if="entered && asked.applicability !== 'does_not_apply'" size="sm" variant="ghost" @click="setAside">{{ t('legal.compliance.requirement.setAside') }}</UiButton>
              <UiButton v-if="entered && asked.applicability === 'does_not_apply'" size="sm" :loading="busy === 'takeUp'" @click="takeUp">{{ t('legal.compliance.requirement.takeUp') }}</UiButton>
            </p>
          </Tile>
        </template>
        <template v-if="wantsLook || due !== null" #beside="{ grips }">
          <Tile v-if="wantsLook" rank="signal" :title="t('legal.compliance.requirement.assessments')" :grips="grips">
            <p v-if="asked.assessments.length === 0" class="note note--first">{{ t('legal.compliance.requirement.notAssessed') }}</p>
            <p v-else class="note">{{ t('legal.compliance.requirement.assessNote') }}</p>
            <p class="do"><UiButton size="sm" variant="primary" @click="assess">{{ t('legal.compliance.requirement.assess') }}</UiButton></p>
          </Tile>
          <Tile v-else :hue="due < 0 ? 'coral' : 'amber'" :title="t('legal.compliance.requirement.dueOn')" :grips="grips">
            <p class="far">{{ isolateFigures(far(due)) }}</p><p class="note">{{ formatDate(asked.due_on, locale) }}</p><p v-if="asked.due_is_set_by_law" class="note">{{ t('legal.compliance.due.setByLaw') }}</p>
            <!-- With the row to itself: a dot for each day that is left, as long as somebody could count them. -->
            <DotCount v-if="due > 1 && due <= 92" class="ahead" :count="due" />
          </Tile>
        </template>
        <template v-if="wantsLook" #default>
          <Tile v-if="isBeside" class="written" :title="t('legal.compliance.requirement.whereItSays')"><WhereWritten :asked="asked" :words="words" :workspace="workspace" :entity="entityId" /></Tile>
          <Tile v-else :hue="due < 0 ? 'coral' : 'amber'" :title="t('legal.compliance.requirement.dueOn')">
            <p class="far">{{ isolateFigures(far(due)) }}</p><p class="note">{{ formatDate(asked.due_on, locale) }}</p><p v-if="asked.due_is_set_by_law" class="note">{{ t('legal.compliance.due.setByLaw') }}</p>
          </Tile>
        </template>
      </Gripping>

      <Sheet :title="said(asked, locale, 'title')" quiet>
        <SheetPart v-if="asked.work.length > 0" beside :title="t('legal.workOn.title')"><WorkOn :work="asked.work" @changed="answer.load()" /></SheetPart>
        <SheetPart v-if="asked.runs.length > 0" beside :title="t('legal.compliance.workflow.about')">
          <RunRows v-model:shown="shown" :runs="asked.runs" :entity="entityId" :actions="actions" :version="version" />
        </SheetPart>

        <SheetPart v-if="!isBeside" beside :title="t('legal.compliance.requirement.whereItSays')"><WhereWritten :asked="asked" :words="words" :workspace="workspace" :entity="entityId" /></SheetPart>

        <SheetPart v-if="asked.assessments.length > 0" beside :title="t('legal.compliance.requirement.assessments')" :note="asked.next_review_on ? t('legal.compliance.requirement.nextReview', { date: formatDate(asked.next_review_on, locale) }) : null">
          <article v-for="one in asked.assessments" :key="one.id" class="assessed" :class="{ 'assessed--old': !one.is_current }">
            <p class="assessed__head">
              <StatusChip :tone="one.is_current ? toneOf(one.outcome) : 'neutral'" :label="said(one, locale, 'outcome_label')" />
              <span>{{ t('legal.compliance.requirement.assessedBy', { name: quoted(one.assessed_by), date: formatDate(one.assessed_on, locale) }) }}</span>
              <span v-if="!one.is_current" class="quiet">{{ t('legal.compliance.requirement.earlier') }}</span>
            </p>
            <p class="detail"><bdi>{{ one.note }}</bdi></p>
            <EvidenceList v-if="one.evidence.length > 0" :evidence="one.evidence" :entity="entityId" />
          </article>
        </SheetPart>

        <SheetPart beside :title="t('legal.compliance.requirement.controls')">
          <template v-if="mayWrite && standing" #acts><UiButton size="sm" @click="linkControl">{{ t('legal.compliance.requirement.linkControl') }}</UiButton></template>
          <p class="quiet">{{ said(asked.controls, locale) }}</p>
          <ul v-if="asked.controls.controls.length > 0" class="controls">
            <li v-for="control in asked.controls.controls" :key="control.id">
              <router-link :to="modulePlace('controls', 'internal_controls', entityId)" class="controls__name"><bdi>{{ said(control, locale, 'title') }}</bdi></router-link>
              <span class="quiet mono"><bdi>{{ control.key }}</bdi></span>
              <UiButton v-if="mayWrite" size="sm" variant="ghost" :loading="busy === `unlink-${control.id}`" @click="unlinkControl(control)">{{ t('legal.compliance.remove') }}</UiButton>
            </li>
          </ul>
        </SheetPart>

        <SheetPart beside :title="t('legal.compliance.evidence.title')" :note="t('legal.compliance.requirement.documentsDoNotDecide')">
          <template v-if="mayWrite && standing" #acts><UiButton size="sm" @click="attach">{{ t('legal.compliance.evidence.add') }}</UiButton></template>
          <p v-if="asked.evidence.length === 0" class="quiet">{{ t('legal.compliance.evidence.none') }}</p>
          <EvidenceList v-else :evidence="asked.evidence" :entity="entityId" :may-remove="mayWrite" @remove="detach" />
        </SheetPart>
      </Sheet>
    </RecordState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.standing { margin: 0 0 var(--space-2); font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.why { margin: 0; max-inline-size: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.way { margin-block: auto 0; padding-block-start: var(--space-5); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 0; }
.do--foot { margin-block-start: auto; padding-block-start: var(--space-5); }
.way + .do--foot { margin-block-start: 0; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.note--first { margin-block-end: var(--space-2); }
.far { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); }
.ahead { margin-block-start: auto; padding-block-start: var(--space-4); }
.detail { margin: 0; max-inline-size: 46rem; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.written :deep(.tile__body) { display: grid; align-content: start; gap: var(--space-3); }
.assessed { display: grid; gap: var(--space-2); }
.assessed + .assessed { padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.assessed__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.assessed--old .detail { color: var(--text-2); }
.controls { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.controls li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.controls__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.controls__name:hover { text-decoration: underline; }
</style>
