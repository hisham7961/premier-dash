<script setup>
/*
 * Letters between one legal entity and the authorities: the next one that has to be answered, how
 * many wait for something, and the list to find one in.
 *
 * Days are counted to a day somebody confirmed. Where there is none, the page leads with how many
 * letters wait and says why no day is given.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LetterDialog from '../../components/legal/letters/LetterDialog.vue';
import LetterRows from '../../components/legal/letters/LetterRows.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MailboxPanel from '../../components/legal/letters/MailboxPanel.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import { legal as api } from '../../api/endpoints.js';
import { counted, daysTo, nameOf, subjectOf, viewOf } from '../../lib/legalWords.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { SEVERITY_TONES } from '../../components/legal/letters/letterTones.js';
import { useAuthStore } from '../../stores/auth.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const words = useLegalVocabulary();
const { entityId } = useLegalEntity();
const auth = useAuthStore();
const mayRecord = computed(() => auth.can('legal.manage_documents'));

words.ensure('letters', 'authorities');

const soon = computed(() => words.read('letters')?.due_soon_days ?? 14);
/** What each figure asks for. The server counts the same letters. */
const VIEWS = computed(() => ({
    unanswered: { unanswered: '1' },
    overdue: { deadline: 'overdue' },
    due_soon: { deadline: 'due', due_within_days: String(soon.value) },
    open_day: { deadline_open: '1' },
    replies: { in_preparation: '1' },
}));
const BEHIND = ['authority_id', 'severity', 'state', 'direction', 'due_from', 'due_to'];

const list = useLegalList(
    (entity, params, signal) => api.letters(entity, params, signal),
    ['q', 'classification', ...BEHIND, 'unanswered', 'deadline', 'due_within_days', 'deadline_open', 'in_preparation'],
    ['place'],
);
const { resource, meta, filters, rows } = list;

const viewName = (key) => t(`legal.letter.view.${key}`, { n: soon.value });
const figures = computed(() => {
    const summary = meta.value.summary;
    const figure = (key, count, tone) => ({
        key, label: viewName(key), metric: counted(count), kind: 'count', tone, to: list.address(VIEWS.value[key], { alone: true }),
    });

    return [
        figure('unanswered', summary.unanswered),
        figure('overdue', summary.overdue, 'danger'),
        figure('due_soon', summary.due_soon, 'warning'),
        figure('open_day', summary.deadline_not_settled, 'warning'),
        figure('replies', summary.replies_in_preparation),
    ];
});

const next = computed(() => meta.value?.next_to_answer ?? null);
const lead = computed(() => {
    const days = daysTo(next.value?.deadline.days_remaining);

    if (days !== null) return { label: t(days < 0 ? 'legal.letter.lead.late' : 'legal.letter.lead.left'), metric: counted(Math.abs(days)) };
    if (meta.value.summary.unanswered > 0) return { label: t('legal.letter.lead.waiting'), metric: counted(meta.value.summary.unanswered), note: t('legal.letter.lead.noDay') };

    return { label: t('legal.letter.lead.waiting'), statement: t('legal.letter.lead.nothing') };
});

const view = computed(() => viewOf(VIEWS.value, filters.value));
const narrowed = computed(() => list.narrowed() > 0);
const heading = computed(() => {
    if (view.value) return viewName(view.value);

    return t(narrowed.value ? 'legal.letter.found' : 'legal.letter.all');
});

const authorities = computed(() => (words.read('authorities') ?? []).map((row) => ({ value: row.id, label: nameOf(row, locale.value) })));
const directions = computed(() => (words.read('letters')?.directions ?? []).map((key) => ({ value: key, label: t(`legal.letter.direction.${key}`) })));

const notes = computed(() => {
    const { withheld_count: withheld = 0, not_searched_count: silent = 0, without_words_count: wordless = 0 } = meta.value ?? {};

    return [
        meta.value?.parties_visible === false && rows.value.some((row) => row.masked) && t('legal.letter.subjectsWithheldWhy'),
        silent > 0 && tn('legal.letter.notSearched', silent),
        wordless > 0 && tn('legal.letter.withoutWords', wordless),
        withheld > 0 && tn('legal.letter.withheldCount', withheld),
    ].filter(Boolean);
});

const adding = ref(false);
const open = (letter) => ({ name: 'legal.letter', params: { letter: letter.id }, query: { entity: letter.legal_entity_id } });
function added(letter) {
    adding.value = false;
    router.push(open(letter));
}
</script>

<template>
  <LegalPage :title="t('legal.letter.title')" :subtitle="t('legal.letter.subtitle')" entity :follows="['place']">
    <template #actions>
      <UiButton v-if="mayRecord" variant="primary" @click="adding = true">{{ t('legal.letter.record') }}</UiButton>
    </template>

    <template v-if="meta && meta.summary.total > 0">
      <LeadFigure :label="lead.label" :metric="lead.metric" :statement="lead.statement ?? null" kind="count">
        <template #answer>
          <p v-if="lead.note" class="line">{{ lead.note }}</p>
        </template>
        <template v-if="next" #default>
          <router-link :to="open(next)" class="next">
            <bdi v-if="subjectOf(next, locale)">{{ subjectOf(next, locale) }}</bdi>
            <template v-else>{{ t('legal.letter.subjectWithheld') }}</template>
          </router-link>
          <p v-if="next.authority" class="line"><bdi>{{ nameOf(next.authority, locale) }}</bdi></p>
          <p class="line">{{ isolateFigures(t('legal.letter.deadline.by', { date: formatDate(next.deadline.on, locale) })) }}</p>
          <StatusChip v-if="next.severity" class="line" :tone="SEVERITY_TONES[next.severity]" :label="words.label('letters', 'severity_labels', next.severity)" />
        </template>
      </LeadFigure>
      <FigureStrip :figures="figures" />
    </template>

    <FilterBar v-if="meta && (meta.summary.total > 0 || narrowed)" :hidden="list.narrowed(BEHIND)">
      <SearchField
        id="letters-q"
        :label="t('legal.document.search')"
        :placeholder="t('legal.letter.searchHint')"
        :model-value="filters.q"
        @update:model-value="list.set({ q: $event })"
      />
      <UiField :label="t('legal.letter.kind')" for-id="letters-kind">
        <UiSelect
          id="letters-kind"
          :model-value="filters.classification"
          :placeholder="t('legal.letter.anyKind')"
          :options="words.options('letters', 'classifications', 'classification_labels')"
          @update:model-value="list.set({ classification: $event })"
        />
      </UiField>
      <template #more>
        <UiField :label="t('legal.document.authority')" for-id="letters-authority">
          <UiSelect id="letters-authority" :model-value="filters.authority_id" :placeholder="t('legal.document.anyAuthority')" :options="authorities" @update:model-value="list.set({ authority_id: $event })" />
        </UiField>
        <UiField :label="t('legal.letter.severity')" for-id="letters-severity">
          <UiSelect id="letters-severity" :model-value="filters.severity" :placeholder="t('legal.letter.anySeverity')" :options="words.options('letters', 'severities', 'severity_labels')" @update:model-value="list.set({ severity: $event })" />
        </UiField>
        <UiField :label="t('legal.document.status')" for-id="letters-state">
          <UiSelect id="letters-state" :model-value="filters.state" :placeholder="t('legal.document.anyStatus')" :options="words.options('letters', 'states', 'state_labels')" @update:model-value="list.set({ state: $event })" />
        </UiField>
        <UiField :label="t('legal.letter.direction.label')" for-id="letters-direction">
          <UiSelect id="letters-direction" :model-value="filters.direction" :placeholder="t('legal.letter.direction.any')" :options="directions" @update:model-value="list.set({ direction: $event })" />
        </UiField>
        <UiField :label="t('legal.letter.dueFrom')" for-id="letters-due-from">
          <UiInput id="letters-due-from" type="date" :model-value="filters.due_from" @update:model-value="list.set({ due_from: $event })" />
        </UiField>
        <UiField :label="t('legal.letter.dueTo')" for-id="letters-due-to">
          <UiInput id="letters-due-to" type="date" :model-value="filters.due_to" @update:model-value="list.set({ due_to: $event })" />
        </UiField>
      </template>
    </FilterBar>

    <StateBlock
      v-if="resource.isReady.value && meta?.summary.total === 0 && !narrowed && rows.length === 0"
      state="empty"
      :title="t('legal.letter.emptyTitle')"
      :body="t('legal.letter.emptyBody')"
    />
    <PageSection v-else :title="heading" framed>
      <template #actions>
        <router-link v-if="narrowed" :to="list.address({}, { alone: true })" class="all">{{ t('legal.letter.showAll') }}</router-link>
      </template>
      <ResourceState :resource="resource" :rows="6">
        <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.letter.noMatchTitle')" :body="t('legal.letter.noMatchBody')" />
        <LetterRows v-else :rows="rows" />
      </ResourceState>
    </PageSection>

    <div v-if="resource.isReady.value">
      <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
      <ListNotes :notes="notes" />
    </div>

    <MailboxPanel v-if="!auth.isFromOutside" />
    <LetterDialog :open="adding" :entity="entityId" @close="adding = false" @added="added" />
  </LegalPage>
</template>

<style scoped>
.all { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.line { margin: 0; font-size: 14px; line-height: 1.8; color: var(--text-muted); }
.next { font-size: 15px; font-weight: 600; color: var(--brand-ink); }
</style>
