<script setup>
/*
 * The meetings of an office that are on or coming: the one that is on at its table with a seat for each person, or the next one where none is;
 * the others under the number of their day; and whoever asked for one that has no time yet.
 */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import LineRows from '../shared/LineRows.vue';
import MeetingRow from './MeetingRow.vue';
import MeetingTable from './MeetingTable.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meetings.${key}`, values);
const first = computed(() => ['open', 'planned', 'asked'].map((state) => props.rows.find((one) => one.state === state)).find(Boolean) ?? props.rows[0]);
const others = computed(() => props.rows.filter((one) => one !== first.value));
const dated = computed(() => others.value.filter((one) => one.state !== 'asked' || one.starts_at));
const undated = computed(() => others.value.filter((one) => one.state === 'asked' && !one.starts_at));
const when = computed(() => {
    const { opened_at: opened, starts_at: starts } = first.value;

    return opened ? word('since', { when: formatDateTime(opened, locale.value) }) : starts ? word('starts', { when: formatDateTime(starts, locale.value) }) : word('noTime');
});
const who = computed(() => {
    const { asked_by: asked, called_by: called } = first.value;
    if (!asked && !called) return null;

    return word(asked ? 'askedBy' : 'calledBy', { name: `\u2068${inLocale(asked ?? called, 'name', locale.value)}\u2069` });
});
const many = computed(() => formatList([[first.value.persons, 'people'], [first.value.employees, 'employees']].filter(([n]) => n > 0).map(([n, key]) => tn(`workforce.talk.meetings.${key}`, n)), locale.value));
</script>

<template>
  <Gripping form="step">
    <template #lead="{ grips }">
      <Tile rank="lead" class="ahead" :title="t(`workforce.talk.meetingKinds.${first.kind}`)" :grips="dated.length + undated.length > 0 ? grips : {}">
        <MeetingRow class="ahead__name" :meeting="first" bare />
        <MeetingTable :seats="{ persons: first.persons, employees: first.employees }" :is-on="first.state === 'open'">
          <div class="ahead__state"><StateMark of="meeting" :state="first.state" /></div>
          <p>{{ isolateFigures(when) }}</p>
        </MeetingTable>
        <p class="ahead__who"><span v-if="who">{{ who }}</span><span v-if="many">{{ isolateFigures(many) }}</span></p>
      </Tile>
    </template>
    <template v-if="dated.length > 0" #beside="{ grips }"><Tile hue="sky" :class="{ 'is-few': dated.length < 3, 'is-one': others.length === 1 }" :title="word('comingDays')" :grips="grips"><LineRows :label="word('comingDays')"><MeetingRow v-for="one in dated" :key="one.id" :meeting="one" /></LineRows></Tile></template>
    <template v-else-if="undated.length > 0" #beside="{ grips }"><Tile hue="amber" :class="{ 'is-few': undated.length < 3, 'is-one': others.length === 1 }" :title="word('noTime')" :grips="grips"><LineRows :label="word('noTime')"><MeetingRow v-for="one in undated" :key="one.id" :meeting="one" /></LineRows></Tile></template>
    <Tile v-if="dated.length > 0 && undated.length > 0" hue="amber" :class="{ 'is-few': undated.length < 3 }" :title="word('noTime')"><LineRows :label="word('noTime')"><MeetingRow v-for="one in undated" :key="one.id" :meeting="one" untimed /></LineRows></Tile>
  </Gripping>
</template>

<style scoped>
.ahead :deep(.tile__body) { gap: var(--space-5); }
.ahead__name { margin: 0; }
.ahead__state { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.ahead__state :deep(.chip) { padding: 0; min-height: 0; border: 0; background: none; color: inherit; font: inherit; }
.ahead__who { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* One or two of them fill their piece: the day as a figure and the name as a headline. */
.is-few :deep(.one__name) { font-size: var(--type-4); font-weight: var(--weight-name); }
.is-few :deep(.day) { inline-size: 64px; min-block-size: 64px; }
.is-few :deep(.day strong) { font-size: var(--type-6); }
/* A single one is as high as it says, however tall the table beside it stands. */
.is-one { align-self: start; }
</style>
