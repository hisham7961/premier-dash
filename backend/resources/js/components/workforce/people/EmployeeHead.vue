<script setup>
/* Who an employee is at a glance: face, title, standing and why, and the lines it stands in. The page names it above. */
import { computed } from 'vue';
import LevelNote from '../shared/LevelNote.vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.employee.${key}`, values);
const lines = computed(() => ['manager', 'reviewer', 'responsible'].map((key) => ({ key, who: whoOf(props.one[key]) })));
const about = computed(() => inLocale(props.one, 'about', locale.value));
const days = computed(() => [
    props.one.from_on && word('from', { day: formatDate(props.one.from_on, locale.value) }), props.one.until_on && word('until', { day: formatDate(props.one.until_on, locale.value) }),
].filter(Boolean).join(' '));
const notes = computed(() => [
    inLocale(props.one, 'state_reason', locale.value), ...props.one.held_back.map((why) => saidIn(why, locale.value)),
    props.one.next_turn && `${word('nextTurn')} ${formatDateTime(props.one.next_turn, locale.value)}`, props.one.kind === 'shared' && word('shared'),
    props.one.assistant_of && `${word('assistantOf')} ${inLocale(props.one.assistant_of, 'name', locale.value)}`, days.value && `${word('days')} ${days.value}`,
].filter(Boolean));
</script>

<template>
  <section class="head">
    <div class="head__who">
      <WhoFace :who="whoOf({ ...one, kind: 'employee' })" :size="88" />
      <div class="head__words">
        <p class="head__title"><span>{{ t('workforce.parts.being.ai') }}</span> <bdi>{{ inLocale(one, 'title', locale) }}</bdi></p>
        <p v-if="one.department" class="head__department"><bdi>{{ inLocale(one.department, 'name', locale) }}</bdi></p>
        <div class="head__state"><StateMark of="deployment" :state="one.state" /><LevelNote :level="one.level" short /></div>
        <p v-if="about" class="head__about"><bdi>{{ about }}</bdi></p>
        <p v-for="line in notes" :key="line" class="head__note">{{ isolateFigures(line) }}</p>
      </div>
    </div>
    <dl class="head__lines">
      <div v-for="line in lines" :key="line.key"><dt>{{ word(line.key) }}</dt><dd><WhoLine :who="line.who" :size="36" /></dd></div>
    </dl>
  </section>
</template>

<style scoped>
.head { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(240px, 1fr); gap: var(--space-4) var(--space-6); padding: var(--space-5); border-radius: var(--radius-lg); background: var(--surface); }
.head p { margin: 0; }
.head__who { display: flex; gap: var(--space-4); min-width: 0; }
.head__words { display: grid; align-content: start; gap: var(--space-2); min-width: 0; }
.head__title { font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.head__title span { display: block; font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.head__department { font-size: var(--type-1); color: var(--text-muted); }
.head__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.head__about { max-width: 60ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); white-space: pre-line; }
.head__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.head__lines { display: grid; align-content: start; gap: var(--space-3); margin: 0; padding-inline-start: var(--space-5); border-inline-start: 1px solid var(--border); }
.head__lines dt { margin-block-end: var(--space-1); font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.head__lines dd { margin: 0; }
@media (max-width: 900px) { .head { grid-template-columns: minmax(0, 1fr); } .head__lines { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); padding: var(--space-4) 0 0; border-inline-start: 0; border-block-start: 1px solid var(--border); } }
@media (max-width: 480px) { .head { padding: var(--space-4); } .head__who { flex-direction: column; gap: var(--space-3); } }
</style>
