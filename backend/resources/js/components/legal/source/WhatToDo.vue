<script setup>
/*
 * What should follow from a changed text: record it, read a rule again, amend one or end one.
 *
 * Each is taken up or left by a person. The furthest any of them goes is a draft of a rule, which
 * applies to nobody until it is approved.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { choicesOf, rateText, STEP_TONES, stepBody, stepFields, textFields } from '../../../lib/legalSources.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    change: { type: Object, required: true },
    /** What can be proposed, and how far a text can have been checked. */
    meta: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));
const mayDecide = computed(() => auth.can('legal.approve_rules'));

/** A change that was refused leaves nothing to do. */
const alive = computed(() => props.change.state.code !== 'refused');
const recorded = computed(() => props.change.recorded_version_id !== null);
const isText = (step) => step.kind.code === 'record_text';

const nameOf = (step) => (step.rule ? inLocale(step.rule, 'title', locale.value) : said(step.kind, locale.value));
/** What it says to do, where its name is the rule it is about. */
const aboutIt = (step) => [
    step.rule && `${said(step.kind, locale.value)}.`,
    step.article && t('legal.change.quotes', { article: asWritten(step.article) }),
    step.rule?.rate && t('legal.change.itsRate', { rate: rateText(step.rule.rate, locale.value) }),
].filter(Boolean).join(' ');
const wants = (step) => (step.proposed?.outcome?.rate ? t('legal.change.wantsRate', { rate: rateText(step.proposed.outcome.rate, locale.value) }) : null);

const day = (value) => formatDate(value, locale.value);
const history = (step) => inOneLine([
    step.proposed_by && t('legal.change.proposedBy', { name: asWritten(step.proposed_by) }),
    step.decided_by && t('legal.change.decidedOn', { name: asWritten(step.decided_by), date: day(step.decided_at) }),
], locale.value);

/** A text once recorded is done, whoever recorded it. */
const isOpen = (step) => step.state.code === 'proposed' && !(isText(step) && recorded.value);

const doing = ref(null);
const form = computed(() => {
    const { change, meta } = props;
    const { act, step } = doing.value ?? {};
    const words = step && asWritten(nameOf(step));

    return act && {
        record: () => ({
            title: t('legal.change.recordNew'),
            action: t('legal.change.recordNew'),
            size: 'lg',
            said: t('legal.source.recorded'),
            // The words are taken from the copy that was compared. Without one they are asked for.
            fields: textFields({ wordsKept: change.after?.state.code === 'read', mayCopy: change.after?.state.code !== 'not_kept', authoritative: change.source.is_authoritative, states: choicesOf(meta.verification_states, locale.value) }, { t, locale: locale.value }),
            held: { effective_from: change.takes_effect_on },
            send: (body) => api.recordText(change.id, body),
        }),
        propose: () => ({
            title: t('legal.change.propose'),
            action: t('legal.change.proposeIt'),
            body: t('legal.change.proposeBody'),
            size: 'lg',
            fields: stepFields(choicesOf(meta.recommendations.filter(({ code }) => code !== 'record_text'), locale.value), change.recommendations, { t, locale: locale.value }),
            send: (body) => api.propose(change.id, stepBody(body)),
        }),
        accept: () => ({ title: t('legal.change.followOf', { what: words }), action: t('legal.change.follow'), fields: [{ key: 'note', type: 'long', label: t('legal.change.comment') }], send: (body) => api.decideStep(change.id, step.id, 'accept', body) }),
        reject: () => ({ title: t('legal.change.leaveOf', { what: words }), action: t('legal.change.leave'), fields: [{ key: 'note', type: 'long', label: t('legal.change.why'), required: true }], send: (body) => api.decideStep(change.id, step.id, 'reject', body) }),
    }[act]();
});
</script>

<template>
  <PageSection :title="t('legal.change.steps')">
    <template v-if="mayKeep && alive" #actions>
      <UiButton size="sm" @click="doing = { act: 'propose' }">{{ t('legal.change.propose') }}</UiButton>
    </template>
    <ul class="steps">
      <li v-for="step in change.recommendations" :key="step.id">
        <div class="steps__what">
          <h3>
            <bdi>{{ nameOf(step) }}</bdi>
            <StatusChip v-if="step.state.code !== 'proposed'" :tone="STEP_TONES[step.state.code]" :label="said(step.state, locale)" />
          </h3>
          <p v-if="aboutIt(step)">{{ isolateFigures(aboutIt(step)) }}</p>
          <p v-if="step.what" class="steps__own"><bdi>{{ step.what }}</bdi></p>
          <p v-if="wants(step)" class="steps__own">{{ isolateFigures(wants(step)) }}</p>
          <p v-if="history(step)" class="steps__quiet">{{ isolateFigures(history(step)) }}</p>
          <p v-if="step.drafted" class="steps__quiet">
            <OpenableName :to="{ name: 'legal.rule', params: { version: step.drafted.id } }">{{ isolateFigures(t('legal.change.drafted', { name: asWritten(step.drafted.version_label) })) }}</OpenableName>
          </p>
          <p v-if="step.decision_note" class="steps__quiet"><bdi>{{ step.decision_note }}</bdi></p>
          <p v-if="isText(step) && alive && !recorded && !change.read_at" class="steps__quiet">{{ t('legal.change.afterReading') }}</p>
          <p v-if="isText(step) && recorded" class="steps__quiet">
            {{ t('legal.change.onRecord') }}
            <OpenableLink :to="{ name: 'legal.source', params: { source: change.source.id } }">{{ t('legal.change.openSource') }}</OpenableLink>
          </p>
        </div>
        <div v-if="alive && isOpen(step)" class="steps__acts">
          <UiButton v-if="isText(step) && mayKeep && change.read_at" size="sm" @click="doing = { act: 'record' }">{{ t('legal.change.recordNew') }}</UiButton>
          <template v-else-if="!isText(step) && mayDecide">
            <UiButton size="sm" variant="ghost" :aria-label="t('legal.change.leaveOf', { what: nameOf(step) })" @click="doing = { act: 'reject', step }">{{ t('legal.change.leave') }}</UiButton>
            <UiButton size="sm" :aria-label="t('legal.change.followOf', { what: nameOf(step) })" @click="doing = { act: 'accept', step }">{{ t('legal.change.follow') }}</UiButton>
          </template>
        </div>
      </li>
    </ul>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>

<style scoped>
.steps { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.steps li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); }
.steps li + li { border-block-start: 1px solid var(--border); }
.steps__what { flex: 1 1 22rem; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.steps__what h3 { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.steps__what p { margin: 0; overflow-wrap: anywhere; }
.steps__what .steps__own { font-size: var(--type-1); color: var(--text); }
.steps__what a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.steps__acts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); }
</style>
