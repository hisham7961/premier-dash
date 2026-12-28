<script setup>
/*
 * One thing that is asked of the business: who asks and where it is written, whether it applies, and
 * whether it is met.
 *
 * Only an assessment says it is met: somebody looked, on a date, at documents that are named. A
 * document on its own changes nothing.
 */
import { computed, ref, watch } from 'vue';
import DateDue from '../../components/legal/compliance/DateDue.vue';
import DeclaredForm from '../../components/legal/compliance/DeclaredForm.vue';
import EvidenceList from '../../components/legal/compliance/EvidenceList.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import RequirementSource from '../../components/legal/compliance/RequirementSource.vue';
import RunRows from '../../components/legal/compliance/RunRows.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import WorkOn from '../../components/legal/work/WorkOn.vue';
import { compliance as api } from '../../api/endpoints.js';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useEntityResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useStepsAbout } from '../../components/legal/compliance/useStepsAbout.js';
import { modulePlace, quoted, recordPlace, said, toneOf } from '../../lib/compliance.js';
import {
    applicabilityFields, assessmentFields, blockingFields, controlLinkFields, evidenceFields, requirementEdits, requirementHeld, reviewFields,
} from '../../lib/complianceForms.js';
import { formatDate, formatList } from '../../lib/format.js';
import { isOpenReview } from '../../lib/legalWork.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, locale } = useI18n();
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

const patch = (payload) => api.reviseRequirement(entityId.value, id.value, payload);

const assess = () => actions.ask({
    title: t('legal.compliance.requirement.assess'),
    note: t('legal.compliance.requirement.assessNote'),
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
      <section class="stands">
        <p class="stands__line">
          <StatusChip v-if="!standing" tone="neutral" :label="t('legal.compliance.requirement.noLongerAsked')" />
          <template v-else>
            <StatusChip v-if="asked.applicability === 'applies'" :tone="toneOf(asked.status)" :label="said(asked, locale, 'status_label')" />
            <StatusChip v-else :tone="toneOf(asked.applicability)" :label="said(asked, locale, 'applicability_label')" />
          </template>
          <DateDue v-if="asked.due_on && standing" :on="asked.due_on" />
          <span v-if="asked.due_is_set_by_law && standing">{{ t('legal.compliance.due.setByLaw') }}</span>
          <span>{{ t('legal.compliance.ownedBy', { name: quoted(asked.owner?.name) || t('legal.compliance.nobody') }) }}</span>
        </p>
        <p v-if="!standing" class="why">{{ said(asked, locale, 'retired_because') }}</p>
        <p v-if="said(asked, locale, 'applicability_reason')" class="why">{{ said(asked, locale, 'applicability_reason') }}</p>
        <p v-if="said(asked, locale, 'missing_facts')" class="why">{{ said(asked, locale, 'missing_facts') }}</p>
        <p v-if="said(asked, locale, 'status_reason')" class="why">{{ said(asked, locale, 'status_reason') }}</p>
        <p v-if="mayWrite && standing" class="do">
          <UiButton v-if="asked.applicability === 'applies'" size="sm" variant="primary" @click="assess">{{ t('legal.compliance.requirement.assess') }}</UiButton>
          <UiButton size="sm" @click="revise">{{ t('legal.compliance.revise') }}</UiButton>
          <UiButton v-if="!isAsked" size="sm" @click="askReview">{{ t('legal.compliance.review.ask') }}</UiButton>
          <UiButton size="sm" @click="begin">{{ t('legal.compliance.workflow.begin') }}</UiButton>
          <UiButton v-if="asked.status === 'blocked'" size="sm" :loading="busy === 'unblock'" @click="unblock">{{ t('legal.compliance.requirement.unblock') }}</UiButton>
          <UiButton v-else-if="asked.applicability === 'applies'" size="sm" variant="ghost" @click="block">{{ t('legal.compliance.requirement.block') }}</UiButton>
          <UiButton v-if="entered && asked.applicability !== 'does_not_apply'" size="sm" variant="ghost" @click="setAside">{{ t('legal.compliance.requirement.setAside') }}</UiButton>
          <UiButton v-if="entered && asked.applicability === 'does_not_apply'" size="sm" :loading="busy === 'takeUp'" @click="takeUp">{{ t('legal.compliance.requirement.takeUp') }}</UiButton>
        </p>
      </section>

      <PageSection v-if="asked.work.length > 0" :title="t('legal.workOn.title')">
        <WorkOn :work="asked.work" @changed="answer.load()" />
      </PageSection>

      <PageSection v-if="asked.runs.length > 0" :title="t('legal.compliance.workflow.about')">
        <RunRows v-model:shown="shown" :runs="asked.runs" :entity="entityId" :actions="actions" :version="version" />
      </PageSection>

      <PageSection :title="t('legal.compliance.requirement.whereItSays')">
        <RequirementSource :requirement="asked" :words="words" :workspace="workspace" :entity="entityId" />
        <p v-if="said(asked, locale, 'detail')" class="detail"><bdi>{{ said(asked, locale, 'detail') }}</bdi></p>
        <p v-if="asked.about" class="quiet">
          {{ t('legal.compliance.requirement.about') }}
          <router-link :to="recordPlace(workspace, asked.module, asked.about.id, entityId)" class="link"><bdi>{{ said(asked.about, locale) }}</bdi></router-link>
        </p>
      </PageSection>

      <PageSection :title="t('legal.compliance.requirement.assessments')" :subtitle="asked.next_review_on ? t('legal.compliance.requirement.nextReview', { date: formatDate(asked.next_review_on, locale) }) : null">
        <p v-if="asked.assessments.length === 0" class="quiet">{{ t('legal.compliance.requirement.notAssessed') }}</p>
        <article v-for="one in asked.assessments" :key="one.id" class="assessed" :class="{ 'assessed--old': !one.is_current }">
          <p class="assessed__head">
            <StatusChip :tone="one.is_current ? toneOf(one.outcome) : 'neutral'" :label="said(one, locale, 'outcome_label')" />
            <span>{{ t('legal.compliance.requirement.assessedBy', { name: quoted(one.assessed_by), date: formatDate(one.assessed_on, locale) }) }}</span>
            <span v-if="!one.is_current" class="quiet">{{ t('legal.compliance.requirement.earlier') }}</span>
          </p>
          <p class="detail"><bdi>{{ one.note }}</bdi></p>
          <EvidenceList v-if="one.evidence.length > 0" :evidence="one.evidence" :entity="entityId" />
        </article>
      </PageSection>

      <PageSection :title="t('legal.compliance.requirement.controls')" :subtitle="said(asked.controls, locale)">
        <template v-if="mayWrite && standing" #actions><UiButton size="sm" @click="linkControl">{{ t('legal.compliance.requirement.linkControl') }}</UiButton></template>
        <ul v-if="asked.controls.controls.length > 0" class="controls">
          <li v-for="control in asked.controls.controls" :key="control.id">
            <router-link :to="modulePlace('controls', 'internal_controls', entityId)" class="controls__name"><bdi>{{ said(control, locale, 'title') }}</bdi></router-link>
            <span class="quiet mono"><bdi>{{ control.key }}</bdi></span>
            <UiButton v-if="mayWrite" size="sm" variant="ghost" :loading="busy === `unlink-${control.id}`" @click="unlinkControl(control)">{{ t('legal.compliance.remove') }}</UiButton>
          </li>
        </ul>
      </PageSection>

      <PageSection :title="t('legal.compliance.evidence.title')" :subtitle="t('legal.compliance.requirement.documentsDoNotDecide')">
        <template v-if="mayWrite && standing" #actions><UiButton size="sm" @click="attach">{{ t('legal.compliance.evidence.add') }}</UiButton></template>
        <p v-if="asked.evidence.length === 0" class="quiet">{{ t('legal.compliance.evidence.none') }}</p>
        <EvidenceList v-else :evidence="asked.evidence" :entity="entityId" :may-remove="mayWrite" @remove="detach" />
      </PageSection>
    </RecordState>

    <DeclaredForm v-bind="form" :entity="entityId" @close="actions.close" @saved="actions.saved" />
  </LegalPage>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-2); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.stands__line { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.why { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-2) 0 0; }
.detail { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.link { color: var(--brand-ink); text-decoration-line: underline; }
.assessed { padding: var(--space-3) 0; border-block-start: 1px solid var(--border); }
.assessed__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.assessed--old .detail { color: var(--text-muted); }
.controls { margin: 0; padding: 0; list-style: none; border-block: 1px solid var(--border); }
.controls li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--space-1); }
.controls li + li { border-block-start: 1px solid var(--border); }
.controls__name { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration: none; }
.controls__name:hover { text-decoration: underline; }
</style>
