<script setup>
/* What an employee can do here, and whether each skill works today. Part of what the registry tells of it. */
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
</script>

<template>
  <WorkforceRegion :title="word('skills')" :is-empty="() => one.skills.length === 0" :empty="word('skillsNone')" framed>
    <ul class="skills">
      <li v-for="skill in one.skills" :key="skill.key"><OpenableName :to="`/workforce/skills/${skill.key}`"><bdi>{{ inLocale(skill, 'name', locale) ?? skill.key }}</bdi></OpenableName><StatusChip :tone="skill.ready ? 'positive' : 'warning'" :label="word(skill.ready ? 'ready' : 'notReady')" /></li>
    </ul>
  </WorkforceRegion>
</template>

<style scoped>
.skills { margin: 0; padding: 0; list-style: none; }
.skills li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-3); min-height: 44px; padding: var(--space-2) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.skills li + li { border-block-start: 1px solid var(--border); }
.skills a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
/* The frame around it is gone on a phone, and so is the room it needed. */
@media (max-width: 640px) { .skills li { padding-inline: 0; } }
</style>
