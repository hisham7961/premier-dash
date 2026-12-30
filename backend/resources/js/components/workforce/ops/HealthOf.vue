<script setup>
/* How the running stands, of one office or of the whole installation: what wants a look first, then the figures, small and in tables. */
import { computed } from 'vue';
import LeadArea from '../../layout/LeadArea.vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { modelSays, soLong, tookSo, troubleIn } from '../../../lib/workforce/health.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET health`, or `GET /center/running`, which names no company. */
    now: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.health.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const when = (at) => formatDateTime(at, locale.value);
const trouble = computed(() => troubleIn(props.now, { t, tn }, locale.value));

/** `[label, value, note, whether it wants a look]`: a value is a number, or words. */
/** Nought, with nothing to add to it. */
const isNought = ([, value, note]) => value === 0 && !note;
const groups = computed(() => {
    const { runs, work, schedules, heard, offices, queue } = props.now;

    return [
        ['runs', [
            ['going', runs.going_on, runs.gives_way_to ? word('givesWay') : tn('workforce.ops.health.places', runs.places)], ['waiting', runs.waiting, runs.waiting_since ? word('waitingSince', { when: when(runs.waiting_since) }) : null],
            ...(queue ? [['jobs', queue.jobs ?? word('notKnown')]] : []), ['ended', runs.ended], ['failed', runs.failed, null, runs.failed > 0], ['again', runs.tried_again], ['taken', runs.taken_up_again],
            ['half', runs.seconds_half === null ? word('nothingEnded') : soLong(runs.seconds_half, tn)], ['most', runs.seconds_most === null ? word('nothingEnded') : soLong(runs.seconds_most, tn)], ['tokens', runs.tokens], ['pages', runs.pages],
        ]],
        ['work', [
            ...(offices ? [['offices', Object.entries(offices).map(([state, many]) => `${count(many)} ${t(`workforce.parts.states.office.${state}`)}`).join(locale.value === 'ar' ? '، ' : ', ')]] : []),
            ['open', work.open], ['overdue', work.overdue, null, work.overdue > 0], ...(work.waits_for_a_budget === undefined ? [] : [['money', work.waits_for_a_budget]]), ['oldest', work.oldest ? when(work.oldest) : null],
        ].filter(([key]) => key !== 'oldest' || work.oldest)],
        ['rhythm', [['on', schedules.on], ['due', schedules.due_and_waiting], ['missedShort', schedules.missed, null, schedules.missed > 0], ['heard', heard.came], ['heardWaiting', heard.waiting]]],
        ['clock', [...props.now.looks.map((one) => [`look.${one.command}`, one.last ? when(one.last) : word('neverLooked'), null, one.late]), ['models', null, modelSays(props.now.models, t, tn), props.now.models.state === 'open']]],
    ].map(([group, lines]) => [group, lines.filter((one) => !isNought(one)), lines.filter(isNought)]);
});
const columns = computed(() => [
    { key: 'skill', label: word('tool') }, ...['used', 'failed', 'refused'].map((key) => ({ key, label: word(key), numeric: true })),
    { key: 'ms', label: word('took'), numeric: true, sentence: true, nothing: (row) => row.ms === null }, { key: 'last_at', label: word('lastUsed'), nowrap: true },
]);
const rules = computed(() => [{ key: 'what', label: word('what') }, { key: 'done', label: word('does'), prose: true }, { key: 'asks', label: word('asked') }]);
</script>

<template>
  <div class="health">
    <LeadArea :label="word('alarms')" :metric="trouble.length > 0 ? { value: trouble.length, state: 'ok' } : null" kind="count" :statement="trouble.length > 0 ? null : word('good')">
      <template #change><SinceWhen :as-of="now.as_of" /></template>
      <ul v-if="trouble.length > 0" class="trouble"><li v-for="one in trouble" :key="one.key"><OpenableName :to="one.to">{{ isolateFigures(one.text) }}</OpenableName></li></ul>
    </LeadArea>

    <div class="groups">
      <WorkforceRegion v-for="[group, lines, noughts] in groups" :key="group" :title="word(group)">
        <dl v-if="lines.length > 0" class="lines">
          <div v-for="[key, value, note, bad] in lines" :key="key">
            <dt>{{ word(key) }}</dt>
            <dd :class="{ bad }"><span v-if="typeof value === 'number'" class="num">{{ count(value) }}</span><template v-else-if="value">{{ isolateFigures(value) }}</template></dd>
            <dd v-if="note" class="lines__note" :class="{ bad: bad && value === null }">{{ isolateFigures(note) }}</dd>
          </div>
        </dl>
        <!-- What there is none of is said in one line and takes no row each. -->
        <p v-if="noughts.length > 0" class="noughts">{{ word('noughts', { names: formatList(noughts.map(([key]) => word(key)), locale) }) }}</p>
      </WorkforceRegion>
    </div>

    <WorkforceRegion :title="word('tools')" framed :is-empty="() => now.tools.length === 0" :empty="word('noTools')">
      <DataTable :columns="columns" :rows="now.tools" row-key="skill" :most="8">
        <template #cell-skill="{ row }"><bdi>{{ saidIn(row.names, locale) ?? word('otherTool') }}</bdi></template>
        <template v-for="key in ['used', 'failed', 'refused']" :key="key" #[`cell-${key}`]="{ row }"><span :class="{ bad: key === 'failed' && row.failed > 0 }">{{ count(row[key]) }}</span></template>
        <template #cell-ms="{ row }">{{ row.ms === null ? '' : isolateFigures(tookSo(row.ms, t, tn, locale)) }}</template>
        <template #cell-last_at="{ row }">{{ isolateFigures(when(row.last_at)) }}</template>
      </DataTable>
    </WorkforceRegion>

    <FoldedPart :label="word('done')" :says="word('doneSays')">
      <DataTable :columns="rules" :rows="now.what_is_done" row-key="key">
        <template #cell-what="{ row }">{{ saidIn(row.what, locale) }}</template>
        <template #cell-done="{ row }">{{ saidIn(row.done, locale) }}</template>
        <template #cell-asks="{ row }">{{ row.by_itself && row.asks === 'nobody' ? word('byItself') : word(`whom.${row.asks}`) }}</template>
      </DataTable>
    </FoldedPart>
  </div>
</template>

<style scoped>
.health { display: grid; gap: var(--space-4); }
.health > * { min-width: 0; }
.trouble { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; max-width: 72ch; font-size: var(--type-3); line-height: var(--leading-body); color: var(--text); }
.groups > * { break-inside: avoid; margin-block-end: var(--space-4); min-width: 0; }
.lines { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); }
.lines > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); padding: var(--space-2) 0; }
.noughts { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.lines dt { color: var(--text-muted); }
.lines dd { margin: 0; text-align: end; font-weight: 500; color: var(--text); }
.lines .lines__note { grid-column: 1 / -1; text-align: start; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.lines .bad, .bad { color: var(--danger-text); }
@media (min-width: 900px) { .groups { columns: 2; column-gap: var(--space-4); } }
</style>
