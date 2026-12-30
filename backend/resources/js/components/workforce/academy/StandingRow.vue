<script setup>
/*
 * One AI employee that was tested: the skills it may use because it passed for them, how many are still to be shown, and until when
 * that holds. A usual thing has no word: only a test that ran out, ends soon or was of an earlier version is said.
 */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import { RouterLink } from 'vue-router';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ row: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.overview.${key}`, values);
const trial = computed(() => props.row.trial);
const openable = useOpenable();
const to = computed(() => openable(`/workforce/academy/employees/${props.row.employee.id}`));
/** The role is told where the office calls the employee something else. */
const role = computed(() => (props.row.role?.name.en === props.row.employee.title ? null : props.row.role?.name[locale.value]));
const about = computed(() => [inLocale(props.row.employee, 'title', locale.value), role.value, inLocale(props.row.department, 'name', locale.value)].filter(Boolean));
const holds = computed(() => props.row.holds);
const may = computed(() => holds.value.covers.map(({ key, name }) => ({ key, name: name[locale.value] })));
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
    <WhoFace :who="whoOf(row.employee)" :size="56" />
    <div class="stand__who">
      <h3><RouterLink v-if="to" :to="to"><bdi>{{ inLocale(row.employee, 'name', locale) }}</bdi></RouterLink><bdi v-else>{{ inLocale(row.employee, 'name', locale) }}</bdi></h3>
      <p v-if="about.length > 0">{{ about.join(t('workforce.academy.list.sep')) }}</p>
    </div>
    <div class="stand__may">
      <p v-if="row.skills === 0">{{ word('noSkills') }}</p>
      <ul v-else class="stand__skills" :aria-label="word('may')">
        <li v-for="one in may" :key="one.key">{{ one.name }}</li>
        <li v-if="may.length === 0" class="stand__none">{{ word('mayNothing') }}</li>
        <li v-if="missing > 0" class="stand__open">{{ isolateFigures(tn('workforce.academy.overview.missing', missing)) }}</li>
      </ul>
      <p v-if="why" class="stand__why">{{ why }}</p>
    </div>
    <div class="stand__how">
      <StateMark v-if="mark" :told="markOf('verdict', mark)" />
      <StateMark v-else :told="{ tone: 'neutral', icon: 'unknown', en: word('testAgain'), ar: word('testAgain') }" />
      <p v-if="until" :class="{ 'stand__due': row.is_due }">{{ isolateFigures(until) }}</p>
      <p v-if="last">{{ word('last', { said: last.verdict[locale] }) }}</p>
      <p v-if="isOlder">{{ isolateFigures(word('ofVersion', { was: holds.version.number, now: row.version.number })) }}</p>
    </div>
  </li>
</template>

<style scoped>
.stand { display: grid; grid-template-columns: auto minmax(9rem, 1fr) minmax(0, 2.6fr) minmax(10rem, 1.1fr); align-items: start; gap: var(--space-3) var(--space-4); padding: var(--space-3) var(--table-inset, var(--space-4)); }
.stand h3, .stand p { margin: 0; line-height: var(--leading-body); }
.stand h3 { font-size: var(--type-3); font-weight: var(--weight-name); }
.stand h3 a { color: inherit; text-decoration: none; }
.stand h3 a:hover { text-decoration: underline; }
.stand p { font-size: var(--type-1); color: var(--text-3); }
.stand__may, .stand__how { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.stand__skills { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.stand__skills li { padding: var(--space-2) var(--space-3); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--teal) 24%, transparent); color: var(--text); }
.stand__skills .stand__open { background: none; box-shadow: inset 0 0 0 1.5px var(--rest-lit); color: var(--text-2); }
.stand__skills .stand__none { padding-inline: 0; background: none; color: var(--text-2); }
.stand .stand__why { max-inline-size: 60ch; }
.stand .stand__due { color: var(--text); font-weight: var(--weight-word); }
@media (max-width: 1099px) { .stand { grid-template-columns: auto minmax(0, 1fr) minmax(0, 1fr); } .stand__may { grid-column: 2 / -1; grid-row: 2; } }
@media (max-width: 640px) { .stand { grid-template-columns: auto minmax(0, 1fr); } .stand__may, .stand__how { grid-column: 1 / -1; grid-row: auto; } }
</style>
