<script setup>
/* One AI employee in the academy: what it may do because it passed for it, how many skills are missing, and until when that holds. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ row: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.overview.${key}`, values);
const trial = computed(() => props.row.trial);
/** The role is told where the office calls the employee something else. */
const role = computed(() => (props.row.role?.name.en === props.row.employee.title ? null : props.row.role?.name[locale.value]));
const about = computed(() => [role.value, inLocale(props.row.department, 'name', locale.value)].filter(Boolean));
const holds = computed(() => props.row.holds);
const may = computed(() => holds.value.covers.map(({ name }) => name[locale.value]));
const missing = computed(() => props.row.skills - may.value.length);
const until = computed(() => {
    const { holds_until: day, ran_out: over } = holds.value;

    return day ? word(over ? 'ranOut' : props.row.is_due ? 'dueSoon' : 'until', { day: formatDate(day, locale.value) }) : null;
});
/** What counts is the test of an earlier version than the one that is written now. */
const isOlder = computed(() => holds.value.version && props.row.version && holds.value.version.id !== props.row.version.id);
/** The last test is told beside it where it is another than the one that counts. */
const last = computed(() => (trial.value && holds.value.was_tried && trial.value.id !== holds.value.trial_id ? trial.value : null));
const mark = computed(() => (holds.value.was_tried ? holds.value.verdict : trial.value && !['passed', 'passed_in_part'].includes(trial.value.verdict.key) ? trial.value.verdict : null));
/** What keeps it from more: the reason of the last test, and otherwise why no test counts. */
const why = computed(() => {
    const ofTheLast = trial.value && (trial.value.passed === false || trial.value.state.key === 'not_run') ? trial.value.why : null;

    return (ofTheLast ?? (trial.value ? holds.value.why : null))?.[locale.value];
});
</script>

<template>
  <li class="stand">
    <div class="stand__who"><WhoLine :who="whoOf(row.employee)" /><p v-if="about.length > 0">{{ about.join(t('workforce.academy.list.sep')) }}</p></div>
    <div class="stand__may">
      <p v-if="row.skills === 0">{{ word('noSkills') }}</p>
      <template v-else>
        <p v-if="may.length > 0"><span class="stand__label">{{ word('may') }}</span> <strong>{{ formatList(may, locale) }}</strong></p>
        <p v-else>{{ word('mayNothing') }}</p>
        <p v-if="missing > 0" class="stand__less">{{ isolateFigures(tn('workforce.academy.overview.missing', missing)) }}</p>
        <p v-if="why" class="stand__less">{{ why }}</p>
      </template>
    </div>
    <div class="stand__how">
      <StateMark v-if="mark" :told="markOf('verdict', mark)" />
      <StateMark v-else :told="{ tone: 'neutral', icon: 'unknown', en: word(trial ? 'testAgain' : 'never'), ar: word(trial ? 'testAgain' : 'never') }" />
      <p v-if="last">{{ word('last', { said: last.verdict[locale] }) }}</p>
      <p v-if="until" :class="{ 'stand__due': row.is_due }">{{ isolateFigures(until) }}</p>
      <p v-if="isOlder">{{ isolateFigures(word('ofVersion', { was: holds.version.number, now: row.version.number })) }}</p>
      <OpenableLink class="stand__way" :to="`/workforce/academy/employees/${row.employee.id}`">{{ word('open') }}</OpenableLink>
    </div>
  </li>
</template>

<style scoped>
.stand { display: grid; grid-template-columns: minmax(13rem, 1.1fr) minmax(0, 2fr) minmax(12rem, 1fr); gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.stand:last-child { border-block-end: 0; }
.stand p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stand__who p, .stand__how p, .stand .stand__less { font-size: var(--type-1); color: var(--text-muted); }
.stand__who, .stand__may, .stand__how { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.stand__label { color: var(--text-muted); }
.stand__may strong { font-weight: 500; }
.stand .stand__due { color: var(--text); font-weight: 500; }
.stand__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 960px) { .stand { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } .stand__who { grid-column: 1 / -1; } }
@media (max-width: 560px) { .stand { grid-template-columns: minmax(0, 1fr); } }
</style>
