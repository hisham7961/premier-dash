<script setup>
/* One schedule: its sentence with its last times as marks, beside it when it comes next or what keeps it, and under them for whom and how it is done. Every time in a table is folded. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LastTime from '../../../components/workforce/ops/LastTime.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ScheduleForm from '../../../components/workforce/ops/ScheduleForm.vue';
import ScheduleNext from '../../../components/workforce/ops/ScheduleNext.vue';
import ScheduleTold from '../../../components/workforce/ops/ScheduleTold.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDate } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../../components/figureText.js';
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
/** What brings it on stands with what keeps it; the others are quiet. */
const others = computed(() => one.value.may.filter((act) => !['turn_on', 'go_on'].includes(act)));
const facts = computed(() => [
    ['kind', saidIn(one.value.method?.names, locale.value)], ['question', one.value.question], ['purpose', one.value.purpose === one.value.question ? null : one.value.purpose],
    ['priority', one.value.does !== 'day_end' ? t(`workforce.work.priority.${one.value.priority}`) : null], ['from', one.value.from_on ? formatDate(one.value.from_on, locale.value) : null],
].filter(([, said]) => said));
const columns = computed(() => [{ key: 'slot', label: word('when'), nowrap: true }, { key: 'came_to', label: word('came'), prose: true }, { key: 'order', label: word('work'), nothing: (row) => !row.order && !row.project }]);
const times = computed(() => one.value.before.map((turn) => ({ ...turn, last: { came_to: turn.came_to ?? (turn.state === 'finished' && one.value.does === 'day_end' ? 'told' : null), why: turn.why, order: null } })));
</script>

<template>
  <WorkforcePage :title="title" :whose="one ? title : null">
    <template v-if="one && others.length > 0" #actions>
      <UiButton v-for="act in others" :key="act" :variant="act === 'end' ? 'ghost' : 'secondary'" :loading="opening === `${act} ${one.id}`" @click="acts.act(act, one)">{{ t(`workforce.ops.acts.${act}`) }}</UiButton>
    </template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" :rows="[220, 220]" @retry="again" /></template>
      <div v-if="one" class="parts">
        <Gripping form="step" stacked :wide="8" :rows="[220, 180]">
          <template #lead="{ grips }"><ScheduleTold :schedule="one" :grips="grips" /></template>
          <template #beside="{ grips }"><ScheduleNext :schedule="one" :opening="opening" :grips="grips" @act="(what) => acts.act(what, one)" /></template>
          <Tile :title="word('about')">
            <div class="about">
              <div v-if="one.for"><p class="note">{{ word('for') }}</p><WhoLine :who="one.for" :size="44" /><p class="note">{{ word('forNote') }}</p></div>
              <dl v-if="facts.length > 0" class="facts"><div v-for="[key, said] in facts" :key="key"><dt>{{ word(key) }}</dt><dd><bdi>{{ said }}</bdi></dd></div></dl>
            </div>
            <p v-if="one.of_the_terms" class="note">{{ word('by_terms') }} <OpenableLink v-if="one.who" :to="hereOf(one.who.to)">{{ t('workforce.ops.acts.terms') }}</OpenableLink></p>
            <p v-else-if="one.proposed_by_the_employee" class="note">{{ t('workforce.ops.schedules.proposedBy') }}</p>
          </Tile>
        </Gripping>
        <FoldedPart v-if="one.before.length > 0" :label="word('all')" :says="word('came')">
          <DataTable :columns="columns" :rows="times" row-key="slot" :most="10">
            <template #cell-slot="{ row }">{{ isolateFigures(formatDate(row.slot, locale)) }}</template>
            <template #cell-came_to="{ row }"><LastTime :last="row.last" /></template>
            <template #cell-order="{ row }"><OpenableLink v-if="row.order" :to="`/workforce/work/${row.order}`">{{ t('workforce.ops.schedules.openWork') }}</OpenableLink><OpenableLink v-else-if="row.project" :to="`/workforce/projects/${row.project}`">{{ t('workforce.ops.schedules.openProject') }}</OpenableLink></template>
          </DataTable>
        </FoldedPart>
      </div>
    </RecordState>
    <ScheduleForm :acts="acts" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-3); }
.parts > * { min-width: 0; }
.about { display: grid; gap: var(--space-4) var(--space-6); }
.about > div { display: grid; gap: var(--space-2); align-content: start; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note a { color: var(--text); text-decoration: underline; text-underline-offset: 3px; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-3) var(--space-4); margin: 0; line-height: var(--leading-body); }
.facts dt { font-size: var(--type-1); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
</style>
