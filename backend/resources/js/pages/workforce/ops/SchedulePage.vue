<script setup>
/* One schedule: what it does and when, in a sentence, how it stands, what may be done with it, and what came of each of its last times. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import LastTime from '../../../components/workforce/ops/LastTime.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ScheduleForm from '../../../components/workforce/ops/ScheduleForm.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WaysOut from '../../../components/workforce/shared/WaysOut.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../../components/figureText.js';
import { rhythmOf, standsAs, whyOf } from '../../../lib/workforce/ops.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useScheduleActs } from '../../../composables/useScheduleActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedule.${key}`, words);
const { params } = useRoute();
const read = useWorkforceResource((ask) => ask(`/schedules/${params.schedule}`));
const one = computed(() => read.data.value?.data ?? null);
const acts = useScheduleActs(() => read.load());
const { opening } = acts.dialog;

const title = computed(() => (one.value ? saidIn(one.value.names, locale.value) : t('workforce.ops.pages.schedule')));
const stands = computed(() => standsAs(one.value));
const when = (at) => formatDateTime(at, locale.value, one.value.zone);
const facts = computed(() => [
    ['kind', saidIn(one.value.method?.names, locale.value)], ['question', one.value.question], ['purpose', one.value.purpose],
    ['priority', one.value.does !== 'day_end' ? t(`workforce.work.priority.${one.value.priority}`) : null], ['from', one.value.from_on ? formatDate(one.value.from_on, locale.value) : null],
].filter(([, said]) => said));
const columns = computed(() => [{ key: 'slot', label: word('when'), nowrap: true }, { key: 'came_to', label: word('came'), prose: true }, { key: 'order', label: word('work'), nothing: (row) => !row.order && !row.project }]);
const times = computed(() => one.value.before.map((turn) => ({ ...turn, last: { came_to: turn.came_to, why: turn.why, order: null } })));
</script>

<template>
  <WorkforcePage :title="title" :whose="one ? title : null">
    <template v-if="one && one.may.length > 0" #actions>
      <UiButton v-for="act in one.may" :key="act" :variant="act === 'turn_on' || act === 'go_on' ? 'primary' : act === 'end' ? 'ghost' : 'secondary'" :loading="opening === `${act} ${one.id}`" @click="acts.act(act, one)">{{ t(`workforce.ops.acts.${act}`) }}</UiButton>
    </template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="one" class="parts">
        <section class="lead" :aria-label="word('what')">
          <p class="lead__says">{{ isolateFigures(rhythmOf(one, t, locale)) }}</p>
          <p><StateMark of="schedule" :state="stands" :why="whyOf(one, locale)" /></p>
          <WaysOut :ways="one.ways" />
          <p v-if="one.paused?.since" class="note">{{ isolateFigures(t('workforce.ops.schedules.pausedSince', { when: when(one.paused.since) })) }}</p>
          <dl class="lead__times">
            <div><dt>{{ t('workforce.ops.schedules.next') }}</dt><dd>{{ one.next_at ? isolateFigures(when(one.next_at)) : t('workforce.ops.schedules.noTime', { state: t(`workforce.parts.states.schedule.${stands}`) }) }}</dd></div>
            <div><dt>{{ t('workforce.ops.schedules.last') }}</dt><dd v-if="one.last">{{ isolateFigures(formatDate(one.last.slot, locale)) }} <LastTime :last="one.last" /><WaysOut :ways="one.last.ways" /></dd><dd v-else>{{ t('workforce.ops.schedules.never') }}</dd></div>
          </dl>
        </section>

        <WorkforceRegion :title="word('what')">
          <div class="people">
            <div v-if="one.who"><p class="note">{{ word('who') }}</p><WhoLine :who="one.who" :size="36" /></div>
            <div v-if="one.for"><p class="note">{{ word('for') }}</p><WhoLine :who="one.for" :size="36" /><p class="note">{{ word('forNote') }}</p></div>
          </div>
          <dl v-if="facts.length > 0" class="facts"><div v-for="[key, said] in facts" :key="key"><dt>{{ word(key) }}</dt><dd><bdi>{{ said }}</bdi></dd></div></dl>
          <p v-if="one.of_the_terms" class="note">{{ word('by_terms') }} <OpenableLink v-if="one.who" :to="hereOf(one.who.to)">{{ t('workforce.ops.acts.terms') }}</OpenableLink></p>
          <p v-else-if="one.proposed_by_the_employee" class="note">{{ t('workforce.ops.schedules.proposedBy') }}</p>
        </WorkforceRegion>

        <WorkforceRegion :title="word('times')" framed :is-empty="() => one.before.length === 0" :empty="word('noTimes')">
          <DataTable :columns="columns" :rows="times" row-key="slot" :most="10">
            <template #cell-slot="{ row }">{{ isolateFigures(formatDate(row.slot, locale)) }}</template>
            <template #cell-came_to="{ row }"><LastTime :last="row.last" /></template>
            <template #cell-order="{ row }"><OpenableLink v-if="row.order" :to="`/workforce/work/${row.order}`">{{ t('workforce.ops.schedules.openWork') }}</OpenableLink><OpenableLink v-else-if="row.project" :to="`/workforce/projects/${row.project}`">{{ t('workforce.ops.schedules.openProject') }}</OpenableLink></template>
          </DataTable>
        </WorkforceRegion>
      </div>
    </RecordState>
    <ScheduleForm :acts="acts" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); }
.parts > * { min-width: 0; }
.parts p { margin: 0; line-height: var(--leading-body); }
.lead { display: grid; gap: var(--space-2); }
.lead__says { max-width: 60ch; font-size: var(--type-4); line-height: 1.7 !important; font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.lead__times, .facts { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lead__times > div, .facts > div { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: var(--space-1) var(--space-4); }
.lead__times dt, .facts dt { color: var(--text-muted); }
.lead__times dd, .facts dd { margin: 0; color: var(--text); overflow-wrap: anywhere; }
.facts { margin-block: var(--space-4); }
.people { display: grid; gap: var(--space-4) var(--space-6); }
.people > div { display: grid; gap: var(--space-2); align-content: start; }
.note { font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 760px) { .who { grid-template-columns: repeat(2, minmax(0, 340px)); } }
</style>
