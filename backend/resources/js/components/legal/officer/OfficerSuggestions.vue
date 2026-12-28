<script setup>
/*
 * What the officer put forward for a person to decide on. Taking one up puts work on the task list or
 * a risk on the register, as the person who takes it up says, and declining it says why.
 */
import FirstFew from '../../../components/FirstFew.vue';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { legalOfficer as api, legalWork } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { acceptFields, SUGGESTION_TONES } from '../../../lib/legalOfficer.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { useNamedRow } from '../../../composables/useNamedRow.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({ entity: { type: Number, required: true } });
const emit = defineEmits(['decided']);

const { t, locale } = useI18n();
const route = useRoute();

const VIEWS = ['proposed', 'accepted', 'declined', 'lapsed'];
const view = ref('proposed');
const list = useEntityResource((entity, signal) => api.suggestions(entity, { state: view.value, per_page: 50 }, signal), () => view.value);
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? { severities: [], likelihoods: [], evidence_kinds: [] });

const { named, isThere } = useNamedRow('suggestion', () => rows.value.map(({ id }) => `suggestion:${id}`));
/** A link to one that has been decided on says so, once the waiting ones have been read. */
const isGone = computed(() => named.value !== null && !isThere.value && view.value === 'proposed' && list.isReady.value);

const titleOf = (row) => inLocale(row, 'title', locale.value);
const found = (row) => t('legal.officer.suggestions.kindAndDay', { kind: said(row.kind, locale.value), date: formatDate(row.found_at, locale.value) });
const decided = (row) => (row.decided_by === null ? null : t('legal.officer.suggestions.decided', {
    state: said(row.state, locale.value), name: asWritten(row.decided_by.name), date: formatDate(row.decided_at, locale.value),
}));

/* ── Deciding ──────────────────────────────────────────────────────────────────────────── */

/** `{ row, how }`: which one is being decided on, and whether it is taken up. */
const deciding = ref(null);
const isRisk = computed(() => deciding.value?.row.kind.code === 'risk');
/** Those who may be given a task, and those who may be put in charge of a risk. */
const people = {
    task: useResource((signal) => legalWork.holders({ kind: 'general', entity: props.entity }, signal)),
    risk: useResource((signal) => legalWork.holders({ kind: 'risk_corrective_action', entity: props.entity }, signal)),
};
const asked = computed(() => people[isRisk.value ? 'risk' : 'task']);
watch(deciding, (now) => { if (now?.how === 'accept' && asked.value.state.value === 'idle') asked.value.load(); });
watch(() => props.entity, () => Object.values(people).forEach((list) => list.clear()));

const fields = computed(() => acceptFields(deciding.value?.row, { ...meta.value, people: asked.value.data.value?.data ?? [] }, { t }));

function settled() {
    deciding.value = null;
    list.load();
    emit('decided');
}
</script>

<template>
  <PageSection :title="t('legal.officer.suggestions.title')">
    <template #actions>
      <UiField :label="t('legal.officer.suggestions.show')" for-id="suggestions-view" class="view">
        <UiSelect id="suggestions-view" v-model="view" :options="VIEWS.map((value) => ({ value, label: t(`legal.officer.suggestions.view.${value}`) }))" />
      </UiField>
    </template>

    <p v-if="isGone" class="gone" role="status">{{ t('legal.officer.suggestions.gone') }}</p>
    <ResourceState :resource="list" :rows="3">
      <p v-if="rows.length === 0" class="quiet">{{ t(view === 'proposed' ? 'legal.officer.suggestions.none' : 'legal.officer.suggestions.noneOfThese') }}</p>
      <FirstFew v-else v-slot="{ rows: shown }" :rows="rows" :most="8" :named="rows.findIndex(({ id }) => named === `suggestion:${id}`)">
      <ul class="put">
        <li v-for="row in shown" :id="`suggestion:${row.id}`" :key="row.id" :class="{ 'put__named': named === `suggestion:${row.id}` }">
          <div class="put__what">
            <p class="put__title">{{ isolateFigures(titleOf(row)) }}</p>
            <p>{{ isolateFigures(inLocale(row, 'act', locale)) }}</p>
            <p class="put__quiet">
              {{ isolateFigures(found(row)) }}
              <router-link v-if="row.about" :to="row.about">{{ t('legal.officer.suggestions.about') }}</router-link>
              <router-link :to="row.run.to">{{ t('legal.officer.last.open') }}</router-link>
            </p>
            <p v-if="decided(row)" class="put__quiet">
              {{ isolateFigures(decided(row)) }}
              <router-link v-if="row.became" :to="row.became.to">{{ t(row.kind.code === 'risk' ? 'legal.officer.suggestions.openRisk' : 'legal.officer.suggestions.openTask') }}</router-link>
            </p>
            <p v-if="row.decision_note" class="put__note"><bdi>{{ row.decision_note }}</bdi></p>
            <p v-if="view === 'proposed' && !row.may_decide" class="put__quiet">{{ t('legal.officer.suggestions.notYours') }}</p>
          </div>
          <StatusChip v-if="view !== 'proposed'" :tone="SUGGESTION_TONES[row.state.code]" :label="said(row.state, locale)" />
          <div v-if="row.may_decide" class="put__acts">
            <UiButton size="sm" :aria-label="t('legal.officer.suggestions.acceptOf', { kind: said(row.kind, locale), what: titleOf(row) })" @click="deciding = { row, how: 'accept' }">{{ t('legal.officer.suggestions.accept') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="t('legal.officer.suggestions.declineOf', { kind: said(row.kind, locale), what: titleOf(row) })" @click="deciding = { row, how: 'decline' }">{{ t('legal.officer.suggestions.decline') }}</UiButton>
          </div>
        </li>
      </ul>
      </FirstFew>
    </ResourceState>

    <ActForm
      :open="deciding?.how === 'accept'"
      :size="isRisk ? 'lg' : 'md'"
      :title="t(isRisk ? 'legal.officer.suggestions.riskTitle' : 'legal.officer.suggestions.taskTitle')"
      :action="t('legal.officer.suggestions.accept')"
      :body="t(isRisk ? 'legal.officer.suggestions.riskBody' : 'legal.officer.suggestions.taskBody')"
      :fields="fields"
      :send="(body) => api.accept(deciding.row.id, { ...body, assigned_to: body.assigned_to ? Number(body.assigned_to) : undefined })"
      :said="t('legal.officer.suggestions.taken')"
      @close="deciding = null"
      @done="settled"
    >
      <p class="subject">{{ isolateFigures(titleOf(deciding?.row)) }}</p>
    </ActForm>
    <ActForm
      :open="deciding?.how === 'decline'"
      :title="t('legal.officer.suggestions.declineTitle')"
      :action="t('legal.officer.suggestions.decline')"
      :body="t('legal.officer.suggestions.declineBody')"
      :fields="[{ key: 'note', type: 'long', label: t('legal.officer.suggestions.note') }]"
      :send="(body) => api.decline(deciding.row.id, body)"
      :said="t('legal.officer.suggestions.declined')"
      @close="deciding = null"
      @done="settled"
    >
      <p class="subject">{{ isolateFigures(titleOf(deciding?.row)) }}</p>
    </ActForm>
  </PageSection>
</template>

<style scoped>
.view { min-width: 14rem; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.gone { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.subject { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.put { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); overflow: hidden; }
.put li { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-4); padding: var(--space-4) var(--space-4); scroll-margin-block: 80px; }
.put li + li { border-block-start: 1px solid var(--border); }
.put__named { box-shadow: inset 3px 0 0 var(--brand-500); }
.put__what { flex: 1 1 20rem; min-width: 0; overflow-wrap: anywhere; }
.put__what p { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.put__what .put__title { font-size: var(--type-2); font-weight: 500; }
.put__what .put__quiet { margin-block-start: var(--space-1); font-size: var(--type-1); color: var(--text-muted); }
.put__quiet a { margin-inline-start: var(--space-2); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.put__what .put__note { margin-block-start: var(--space-2); padding-inline-start: var(--space-3); font-size: var(--type-1); border-inline-start: 2px solid var(--border-strong); }
.put__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
