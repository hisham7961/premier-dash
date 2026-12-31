<script setup>
/*
 * What the officer put forward for a person to decide on. Taking one up puts work on the task list or
 * a risk on the register, as the person who takes it up says, and declining it says why. What several of them have in common, what is to be
 * done, the finding their names begin with, the day and the run, is said once over them, and a row is the name of what it is about.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../ActForm.vue';
import FilterBar from '../FilterBar.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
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

const VIEWS = ['proposed', 'accepted', 'declined', 'lapsed'];
const view = ref('proposed');
const list = useEntityResource((entity, signal) => api.suggestions(entity, { state: view.value, per_page: 50 }, signal), () => view.value);
const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? { severities: [], likelihoods: [], evidence_kinds: [] });

const { named, isThere } = useNamedRow('suggestion', () => rows.value.map(({ id }) => `suggestion:${id}`));
/** A link to one that has been decided on says so, once the waiting ones have been read. */
const isGone = computed(() => named.value !== null && !isThere.value && view.value === 'proposed' && list.isReady.value);

const titleOf = (row) => inLocale(row, 'title', locale.value);
const actOf = (row) => inLocale(row, 'act', locale.value);
/** Those that ask for the same thing one after another stand under it: what is to be done is said once over them. */
const together = (shown) => shown.reduce((sets, row) => {
    if (sets.length > 0 && actOf(sets.at(-1)[0]) === actOf(row) && found(sets.at(-1)[0]) === found(row) && sets.at(-1)[0].may_decide === row.may_decide) sets.at(-1).push(row);
    else sets.push([row]);

    return sets;
}, []);
/** The words every name of a set begins with, up to their colon. A set of one keeps its name whole. */
const headOf = (set) => {
    const [, head] = set.length > 1 ? /^([^:]+): /u.exec(titleOf(set[0])) ?? [] : [];

    return head && set.every((row) => titleOf(row).startsWith(`${head}: `)) ? head : null;
};
const restOf = (row, set) => (headOf(set) ? titleOf(row).slice(headOf(set).length + 2) : titleOf(row));
/** The run all of a set came from, or null. */
const runOf = (set) => (set.every(({ run }) => run.id === set[0].run.id) ? set[0].run : null);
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
  <PageSection id="officer-suggestions" :title="t('legal.officer.suggestions.title')" framed>
    <template #actions>
      <FilterBar>
        <UiField :label="t('legal.officer.suggestions.show')" for-id="suggestions-view">
          <UiSelect id="suggestions-view" v-model="view" :options="VIEWS.map((value) => ({ value, label: t(`legal.officer.suggestions.view.${value}`) }))" />
        </UiField>
      </FilterBar>
    </template>

    <p v-if="isGone" class="gone" role="status">{{ t('legal.officer.suggestions.gone') }}</p>
    <ResourceState :resource="list" :rows="3">
      <p v-if="rows.length === 0" class="quiet">{{ t(view === 'proposed' ? 'legal.officer.suggestions.none' : 'legal.officer.suggestions.noneOfThese') }}</p>
      <FirstFew v-else v-slot="{ rows: shown }" :rows="rows" :most="8" :named="rows.findIndex(({ id }) => named === `suggestion:${id}`)" inset>
        <div v-for="set in together(shown)" :key="set[0].id" class="put__set">
          <div class="put__over">
            <h3 v-if="headOf(set)" class="put__head">{{ headOf(set) }}</h3>
            <p class="put__act">{{ isolateFigures(actOf(set[0])) }} <span class="put__quiet">{{ isolateFigures(found(set[0])) }}</span> <router-link v-if="runOf(set)" :to="runOf(set).to">{{ t('legal.officer.last.open') }}</router-link> <span v-if="view === 'proposed' && !set[0].may_decide" class="put__quiet">{{ t('legal.officer.suggestions.notYours') }}</span></p>
          </div>
          <ul class="put">
            <li v-for="row in set" :id="`suggestion:${row.id}`" :key="row.id" :class="{ 'put__named': named === `suggestion:${row.id}` }">
              <div class="put__what">
                <p class="put__title"><OpenableName :to="row.about" :title="t('legal.officer.suggestions.about')">{{ isolateFigures(restOf(row, set)) }}</OpenableName></p>
                <p v-if="!runOf(set)" class="put__quiet"><router-link :to="row.run.to">{{ t('legal.officer.last.open') }}</router-link></p>
                <p v-if="decided(row)" class="put__quiet">
                  {{ isolateFigures(decided(row)) }}
                  <router-link v-if="row.became" :to="row.became.to">{{ t(row.kind.code === 'risk' ? 'legal.officer.suggestions.openRisk' : 'legal.officer.suggestions.openTask') }}</router-link>
                </p>
                <p v-if="row.decision_note" class="put__note"><bdi>{{ row.decision_note }}</bdi></p>
              </div>
              <StatusChip v-if="view !== 'proposed'" :tone="SUGGESTION_TONES[row.state.code]" :label="said(row.state, locale)" />
              <div v-if="row.may_decide" class="put__acts">
                <UiButton size="sm" :aria-label="t('legal.officer.suggestions.acceptOf', { kind: said(row.kind, locale), what: titleOf(row) })" @click="deciding = { row, how: 'accept' }">{{ t('legal.officer.suggestions.accept') }}</UiButton>
                <UiButton size="sm" variant="ghost" :aria-label="t('legal.officer.suggestions.declineOf', { kind: said(row.kind, locale), what: titleOf(row) })" @click="deciding = { row, how: 'decline' }">{{ t('legal.officer.suggestions.decline') }}</UiButton>
              </div>
            </li>
          </ul>
        </div>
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
.quiet, .gone { margin: 0; padding: var(--space-4) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.gone { color: var(--text); }
.subject { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.put__set:last-child { padding-block-end: var(--space-2); }
.put__over { display: grid; gap: var(--space-1); padding: var(--space-5) var(--space-5) var(--space-2); }
.put__head { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.put__act a { color: var(--text-2); }
.put__act { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); max-width: 60rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.put__act .put__quiet { color: var(--text-3); }
.put { margin: 0; padding: var(--space-2) 0; list-style: none; }
.put li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); min-height: 48px; padding: var(--space-2) var(--space-5); scroll-margin-block: var(--space-8); }
.put .put__named { background: var(--up); box-shadow: inset 3px 0 0 var(--bone); }
[dir='rtl'] .put .put__named { box-shadow: inset -3px 0 0 var(--bone); }
.put__what { flex: 1 1 20rem; min-width: 0; overflow-wrap: anywhere; }
.put__what p { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.put__what .put__title { font-size: var(--type-2); color: var(--text); }
.put__title a { color: inherit; text-decoration: none; }
.put__title a:hover { text-decoration: underline; text-underline-offset: 4px; }
.put__what .put__quiet { color: var(--text-3); }
.put__what .put__quiet { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.put__quiet a { color: var(--text-2); }
.put__what .put__note { margin-block-start: var(--space-2); padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--edge); }
.put__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (max-width: 640px) { .put__over, .put li, .quiet, .gone { padding-inline: var(--space-4); } }
</style>
