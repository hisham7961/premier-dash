<script setup>
/* What an employee can do here, and whether each skill works today. Part of what the registry tells of it. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const allReady = computed(() => props.one.skills.length > 1 && props.one.skills.every(({ ready }) => ready));
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
</script>

<template>
  <WorkforceRegion :title="word('skills')" :is-empty="() => one.skills.length === 0" :empty="word('skillsNone')">
    <ul class="skills">
      <li v-for="skill in one.skills" :key="skill.key"><OpenableName :to="`/workforce/skills/${skill.key}`"><bdi>{{ inLocale(skill, 'name', locale) ?? skill.key }}</bdi></OpenableName><StatusChip v-if="!skill.ready" tone="warning" :label="word('notReady')" /><span v-else-if="!allReady" class="ready">{{ word('ready') }}</span></li>
    </ul>
    <p v-if="allReady" class="ready">{{ word('allReady') }}</p>
  </WorkforceRegion>
</template>

<style scoped>
.skills { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.skills li { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--rest); font-size: var(--type-2); }
.ready { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.skills .ready { margin: 0; }
</style>
