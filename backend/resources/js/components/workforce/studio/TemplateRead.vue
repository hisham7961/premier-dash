<script setup>
/*
 * A template read beside the list: what it is for with the way to begin somebody with it, whom that would be (how far they go, what
 * they have), what they would do, with which skills, and whether all of it is there in this office.
 */
import { computed } from 'vue';
import Colleague from './Colleague.vue';
import Piece from '../../layout/Piece.vue';
import RoleStands from './RoleStands.vue';
import RoundWay from '../../layout/RoundWay.vue';
import SkillNames from '../academy/SkillNames.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { whoIs } from '../../../lib/workforce/studio.js';

const props = defineProps({
    /** `GET studio/templates/{t}`. */
    told: { type: Object, required: true },
    /** `GET studio/choices`, for the names of the levels and the parts, or null while it comes. */
    choices: { type: Object, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.templates.${key}`, values);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
/** Money belongs to an employee and never to a template. */
const terms = computed(() => { const { budget, ...now } = props.told.terms; return now; });
const duties = computed(() => (props.told.terms.duties ?? []).map((one) => one[locale.value] ?? one.en ?? one.ar).filter(Boolean));
const skills = computed(() => props.told.names.skills.map((one) => ({ key: one.key, name: { [locale.value]: own(one) } })));
const openable = useOpenable();
/** Where somebody is begun with it, for whoever may and can go there. */
const begins = computed(() => (props.told.may.includes('begin') ? openable({ path: '/workforce/studio/new', query: { from: `template:${props.told.id}` } }) : null));
const partOf = (key) => own(props.choices?.steps.find((one) => one.key === key));
</script>

<template>
  <div class="read">
    <Piece class="read__lead" hue="orchid" :cuts="{ te: [60, 60] }">
      <h2>{{ own(told, 'title') }}</h2>
      <p v-if="own(told, 'about')">{{ own(told, 'about') }}</p>
      <small v-if="told.closed_at">{{ word('isClosed', { when: formatDate(told.closed_at, locale) }) }}</small>
      <UiButton v-if="begins" variant="primary" :aria-label="`${word('begin')}: ${own(told, 'title')}`" :to="begins">{{ word('begin') }}</UiButton>
      <template #cut><RoundWay :to="`/workforce/studio/templates/${told.id}`" :label="t('record.openAlone')" /></template>
    </Piece>
    <Colleague class="read__who" :terms="terms" :levels="choices?.levels ?? []" :label="own(told, 'title')">
      <div class="begun"><h3>{{ word('employees') }}</h3><ul v-if="told.employees.length > 0"><li v-for="one in told.employees" :key="one.id"><WhoLine :who="whoIs(one)" /></li></ul><p v-else>{{ word('noEmployees') }}</p></div>
    </Colleague>
    <Piece class="read__part">
      <template v-if="duties.length > 0"><h3>{{ partOf('duties') }}</h3><ul class="read__duties"><li v-for="one in duties" :key="one">{{ one }}</li></ul></template>
      <template v-if="skills.length > 0"><h3>{{ t('workforce.studio.stand.skills') }}</h3><SkillNames :skills="skills" /></template>
      <h3>{{ t('workforce.studio.new.needs') }}</h3>
      <RoleStands :role="told.here" />
    </Piece>
  </div>
</template>

<style scoped>
.read { container-type: inline-size; display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: var(--frame-gap); }
.read > * { grid-column: 1 / -1; align-self: start; }
.read :is(h2, h3, p, ul) { margin: 0; line-height: var(--leading-body); }
.read__lead { display: grid; justify-items: start; align-content: start; gap: var(--space-3); padding: var(--space-5) var(--space-6) var(--space-6); }
.read__lead h2 { padding-inline-end: var(--space-7); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.read__lead p { max-inline-size: 56ch; font-size: var(--type-3); }
.read__lead small { font-size: var(--type-1); }
.read__lead :deep(.btn) { margin-block-start: var(--space-2); }
.read__part { display: grid; align-content: start; gap: var(--space-3); padding: var(--space-5); }
.read h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.read__part h3:not(:first-child) { margin-block-start: var(--space-3); }
.read ul { padding: 0; list-style: none; }
.read__duties { display: grid; gap: var(--space-2); }
.read__duties li { display: grid; grid-template-columns: 9px minmax(0, 1fr); align-items: baseline; gap: var(--space-3); }
.read__duties li::before { content: ''; block-size: 9px; border-radius: var(--corner-mark); background: var(--orchid); }
.begun { display: grid; gap: var(--space-2); }
.begun h3 { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.begun p { font-size: var(--type-1); color: var(--text-2); }
@media (min-width: 1100px) { .read .read__who { grid-column: span 5; } .read .read__part { grid-column: span 7; } }
</style>
