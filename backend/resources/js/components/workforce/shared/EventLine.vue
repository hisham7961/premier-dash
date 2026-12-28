<script setup>
/*
 * What happened, the newest first as the server sends it: when, who, what, and what it was about. The words
 * are ours by the type of the event, and a type this client does not know is told as something recorded.
 */
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from './StateMark.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ seq, type, at, who, about: { title, title_ar, to }, facts: { to, steps_done, steps_known, why }, department, department_from, level, said }]`; `to` is the stage or the standing it moved to. Of a place `facts` says what of it changed, and the departments are named where it went from one to another. */
    events: { type: Array, required: true },
    /** How many are in view until somebody asks for the others. */
    most: { type: Number, default: 12 },
});

const { t, locale } = useI18n();

function saysOf({ type, facts, department, department_from: from, level }) {
    const known = t(`workforce.parts.events.${String(type).replace('.', '_')}`, {}, '') || t('workforce.parts.events.other');
    const step = facts?.steps_done && facts?.steps_known ? t('workforce.parts.events.step', { n: facts.steps_done, of: facts.steps_known }) : null;

    const named = (one, key) => one && t(`workforce.parts.events.${key}`, { name: inLocale(one, 'name', locale.value) });
    // Whoever leads a department stays in it, and is told of the department alone.
    const leads = typeof facts?.leads === 'boolean' ? facts.leads : null;
    const placed = String(type) === 'deployment.placed' ? [
        named(from, 'from_department'), leads !== true && (leads === null || from) && named(department, 'to_department'),
        ...['manager_changed', 'reviewer_changed', 'responsible_changed', 'days_changed'].map((what) => facts?.[what] === true && t(`workforce.parts.events.${what}`)),
        leads !== null && named(leads ? department : from ?? department, leads ? 'leads' : 'leads_no_more'),
    ] : [];
    const because = facts?.why && t(`workforce.parts.events.because.${facts.why}`, {}, '');
    const more = [...placed, level && t('workforce.parts.events.to_level', { n: level }), because];

    return isolateFigures([known, step, ...more].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));
}
/** The stage or the standing it moved to, where the event tells one. */
const MOVES = { 'order.stage': ['order', 'stage'], 'deployment.stage': ['deployment', 'state'], 'project.stage': ['project', 'state'], 'version.stage': ['version', 'state'] };
const movedTo = ({ type, facts }) => {
    const [of, key] = MOVES[type] ?? [];
    const to = of && (facts?.to ?? facts?.[key]);

    return to ? [of, to] : null;
};
</script>

<template>
  <p v-if="events.length === 0" class="line__none">{{ t('workforce.parts.events.none') }}</p>
  <FirstFew v-else v-slot="{ rows }" :rows="events" :most="most">
    <ol class="line">
      <li v-for="one in rows" :key="one.seq">
        <time class="line__when" :datetime="one.at">{{ isolateFigures(formatDateTime(one.at, locale)) }}</time>
        <div class="line__what">
          <p><span v-if="one.who" class="line__who"><bdi>{{ inLocale(one.who, 'name', locale) }}</bdi></span> {{ saysOf(one) }} <StateMark v-if="movedTo(one)" :of="movedTo(one)[0]" :state="movedTo(one)[1]" :why="one.why ?? null" /></p>
          <p v-if="one.about" class="line__about"><OpenableName :to="one.about.to ?? null"><bdi>{{ inLocale(one.about, 'title', locale) }}</bdi></OpenableName></p>
          <p v-if="one.advice"><OpenableName :to="one.advice.to">{{ t('workforce.parts.events.advised', { advice: saidIn(one.advice.kind, locale) }) }}</OpenableName></p>
          <p v-if="one.said" class="line__said"><bdi dir="auto">{{ one.said }}</bdi></p>
        </div>
      </li>
    </ol>
  </FirstFew>
</template>

<style scoped>
.line { list-style: none; margin: 0; padding: 0; }
.line li { position: relative; display: grid; gap: var(--space-1) var(--space-4); padding: 0 0 var(--space-4); padding-inline-start: var(--space-4); border-inline-start: 1px solid var(--border-strong); }
.line li:last-child { border-inline-start-color: transparent; padding-block-end: 0; }
.line li::before {
    content: '';
    position: absolute;
    inset-block-start: 7px;
    inset-inline-start: -5px;
    width: 9px;
    height: 9px;
    border: 1px solid var(--border-strong);
    border-radius: var(--corner-pill);
    background: var(--surface);
}
.line p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.line p :deep(.state) { vertical-align: middle; }
.line__when { font-size: var(--type-0); line-height: var(--leading-read); color: var(--text-muted); }
.line__who { font-weight: 500; }
.line__who::after { content: ':'; }
.line .line__about { font-size: var(--type-1); color: var(--text-muted); }
.line .line__said { font-size: var(--type-1); white-space: pre-line; }
.line__none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 760px) { .line li { grid-template-columns: 170px minmax(0, 1fr); } }
</style>
