<script setup>
/* Every version of a question: what was handed in stays as it was, and what the next one says otherwise is shown field by field. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import VersionDifferences from './VersionDifferences.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';
import { VERSION_TONES } from '../../../lib/strategy/board.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.versions.${key}`, values);
const day = (value) => formatDate(value, locale.value);

const rows = computed(() => props.one.versions.map((one) => ({
    key: one.version, name: word('of', { n: one.version }), state: t(`strategy.board.versionStates.${one.state}`), tone: VERSION_TONES[one.state],
    about: [one.submitted_at ? word('submitted', { day: day(one.submitted_at) }) : word('notSubmitted'), one.decided_at ? word('decided', { who: asWritten(one.decided_by?.name ?? ''), day: day(one.decided_at) }) : null],
})));
const numbers = computed(() => props.one.versions.map(({ version }) => ({ value: String(version), label: word('of', { n: version }) })));
const from = ref(String(props.one.versions[1]?.version ?? ''));
const to = ref(String(props.one.versions[0]?.version ?? ''));

/** Whether what it rested on still says the same. It reads the books and the law again, so somebody asks for it. */
const wants = ref(false);
const changes = useStrategyResource((ask) => ask(`/decisions/${props.one.id}/changes`), { ready: () => wants.value });
const wasHeard = computed(() => props.one.sessions.some(({ state }) => state === 'heard'));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')">
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="t('strategy.board.version.nothingWritten')" />
  </CenterRegion>
  <CenterRegion v-if="numbers.length > 1" :title="word('compare')">
    <div class="which">
      <UiField :label="word('from')" for-id="version-from"><UiSelect id="version-from" v-model="from" :options="numbers" /></UiField>
      <UiField :label="word('to')" for-id="version-to"><UiSelect id="version-to" v-model="to" :options="numbers" /></UiField>
    </div>
    <VersionDifferences v-if="from !== to" :decision="one.id" :from="Number(from)" :to="Number(to)" :options="one.version?.options" />
    <p v-else class="note">{{ word('same') }}</p>
  </CenterRegion>
  <CenterRegion v-if="wasHeard" :title="word('today')" :subtitle="word('todayNote')" :resource="wants ? changes : null" :rows="2" :withheld="(answer) => answer?.data.withheld === true">
    <template #default="{ answer }">
      <UiButton v-if="!wants" size="sm" @click="wants = true">{{ word('check') }}</UiButton>
      <template v-else-if="answer">
        <p v-if="answer.data.is_the_same" class="note">{{ word('isTheSame') }}</p>
        <SaidLines tone="danger" :title="word('changed')" :said="answer.data.changed" />
        <SaidLines :title="word('unanswered')" :said="answer.data.cannot_be_checked" />
      </template>
    </template>
  </CenterRegion>
</template>

<style scoped>
.which { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-4); margin-block-end: var(--space-3); }
.which > * { min-width: 10rem; }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
