<script setup>
/*
 * Letters between one legal entity, or every one the reader may open, and the authorities: the next
 * one that has to be answered, how many wait for something, and the list to find one in.
 *
 * Days are counted to a day somebody confirmed. Where there is none, the page leads with how many
 * letters wait and says why no day is given.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import EachCompany from '../../components/legal/EachCompany.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import OpenableName from '../../components/OpenableName.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import DotCount from '../../components/layout/DotCount.vue';
import CountList from '../../components/legal/CountList.vue';
import DayLine from '../../components/DayLine.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LetterDialog from '../../components/legal/letters/LetterDialog.vue';
import LetterRows from '../../components/legal/letters/LetterRows.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MailboxPanel from '../../components/legal/letters/MailboxPanel.vue';
import Paper from '../../components/legal/Paper.vue';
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
import { companyOf } from '../../lib/everyCompany.js';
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
    ['place', 'form'],
    { several: true },
);
const { resource, meta, filters, rows, every } = list;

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

/** The same, company by company, where the list is of them all. */
const each = computed(() => [
    ['unanswered', 'unanswered'], ['overdue', 'overdue', 'danger'], ['due_soon', 'due_soon', 'warning'],
    ['open_day', 'deadline_not_settled', 'warning'], ['replies', 'replies_in_preparation'],
].map(([view, key, tone]) => ({ key, label: viewName(view), tone, opens: VIEWS.value[view] })));

const counts = computed(() => (every.value ? meta.value?.companies.map((company) => company.counts) : [meta.value?.summary])?.filter(Boolean) ?? []);
/** There is a letter on record, whatever the filters leave of them, and one that still waits. */
const hasAny = computed(() => counts.value.some(({ total }) => total > 0));
const waits = computed(() => counts.value.some(({ unanswered }) => unanswered > 0));

const next = computed(() => meta.value?.next_to_answer ?? null);
const lead = computed(() => {
    const days = daysTo(next.value?.deadline.days_remaining);

    if (days !== null) return { label: t(days < 0 ? 'legal.letter.lead.late' : 'legal.letter.lead.left'), metric: counted(Math.abs(days)) };
    if (waits.value && every.value) return { label: t('legal.letter.lead.waiting'), statement: t('legal.letter.lead.noDay') };
    if (waits.value) return { label: t('legal.letter.lead.waiting'), metric: counted(meta.value.summary.unanswered), note: t('legal.letter.lead.noDay') };

    return { label: t('legal.letter.lead.waiting'), statement: t('legal.letter.lead.nothing') };
});

/** The letters of this page that still have a day to be answered by, on the days themselves. The nearest are on the first page. */
const dated = computed(() => rows.value.filter((row) => !row.withheld && !row.answered && daysTo(row.deadline?.days_remaining) !== null)
    .map((row) => ({ key: String(row.id), name: subjectOf(row, locale.value) ?? t('legal.letter.subjectWithheld'), days: daysTo(row.deadline.days_remaining) })));
const write = (days) => (days === 0 ? t('legal.record.endsToday') : tn(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', Math.abs(days)));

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
  <LegalPage :title="t('legal.letter.title')" :subtitle="t('legal.letter.subtitle')" entity several :follows="['place', 'form']">
    <template #actions>
      <UiButton v-if="mayRecord && !every" variant="primary" @click="adding = true">{{ t('legal.letter.record') }}</UiButton>
    </template>

    <Gripping v-if="hasAny" form="step" :rows="[130, 150]">
      <template #lead="{ grips }">
        <AnswerLead :label="lead.label" :metric="lead.metric" :statement="lead.statement ?? null" :grips="grips">
          <template #answer>
            <p v-if="lead.note" class="line">{{ lead.note }}</p>
            <StatusChip v-if="next?.severity" :tone="SEVERITY_TONES[next.severity]" :label="words.label('letters', 'severity_labels', next.severity)" />
          </template>
          <template v-if="next" #facts>
            <OpenableName :to="open(next)" class="next">
              <bdi v-if="subjectOf(next, locale)">{{ subjectOf(next, locale) }}</bdi>
              <template v-else>{{ t('legal.letter.subjectWithheld') }}</template>
            </OpenableName>
            <p v-if="every" class="line"><bdi>{{ companyOf(next, locale) }}</bdi></p>
            <p v-if="next.authority" class="line"><bdi>{{ nameOf(next.authority, locale) }}</bdi></p>
            <p class="line">{{ isolateFigures(t('legal.letter.deadline.by', { date: formatDate(next.deadline.on, locale) })) }}</p>
          </template>
          <template v-if="dated.length > 0" #default><DayLine :items="dated" :label="t('legal.letter.deadline.title')" :today="t('legal.folder.today')" :write="write" :height="220" /></template>
        </AnswerLead>
      </template>
      <template v-if="!every" #beside="{ grips }">
        <Tile :rank="waits ? 'signal' : null" :hue="waits ? null : 'teal'" :title="figures[0].label" :to="figures[0].to" :wide="12" :grips="grips">
          <p class="count"><FigureText :metric="figures[0].metric" kind="count" reason /></p>
          <DotCount :count="Number(figures[0].metric.value)" :of="meta.summary.total ?? null" :lines="2" />
        </Tile>
      </template>
      <Tile v-if="!every" :title="t('legal.folder.others')" :wide="12"><CountList :items="figures.slice(1)" /></Tile>
    </Gripping>
    <EachCompany v-if="every" :meta="meta" :address="list.address" :figures="each" />

    <FilterBar v-if="meta && (hasAny || narrowed)" :hidden="list.narrowed(BEHIND)">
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
      v-if="resource.isReady.value && meta && !hasAny && !narrowed && rows.length === 0"
      state="empty"
      :title="auth.isFromOutside ? null : t('legal.letter.emptyTitle')"
      :body="t(auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.letter.emptyBody')"
    />
    <Paper v-else :title="heading" framed>
      <template #actions>
        <router-link v-if="narrowed" :to="list.address({}, { alone: true })" class="all">{{ t('legal.letter.showAll') }}</router-link>
      </template>
      <ResourceState :resource="resource" :rows="6">
        <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.letter.noMatchTitle')" :body="t(auth.isFromOutside && !narrowed ? 'legal.portal.assigned.none' : 'legal.letter.noMatchBody')" />
        <LetterRows v-else :rows="rows" :several="every" />
      </ResourceState>
    </Paper>

    <div v-if="resource.isReady.value">
      <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
      <ListNotes :notes="notes" />
    </div>

    <MailboxPanel v-if="!auth.isFromOutside" />
    <LetterDialog v-if="!every" :open="adding" :entity="entityId" @close="adding = false" @added="added" />
  </LegalPage>
</template>

<style scoped>
.all { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.line { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.next { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.count { margin: 0 0 var(--space-3); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
</style>
