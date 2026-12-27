<script setup>
/*
 * One skill that waits for a review, and why where it is more than that: its name and what it may leave behind, and behind a press everything a
 * reviewer has to know. It can be ticked once that was opened, and not where it breaks its contract or somebody else decides about it.
 */
import { computed, ref } from 'vue';
import SkillTerms from './SkillTerms.vue';
import SkillVersions from './SkillVersions.vue';
import StateMark from '../shared/StateMark.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of the library. */
    skill: { type: Object, required: true },
    ticked: { type: Boolean, default: false },
});
defineEmits(['tick']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.review.${key}`, values);
const isOpen = ref(false);
const wasOpened = ref(false);
const whole = useWorkforceResource((ask) => ask(`/skills/${props.skill.key}`), { of: 'center', ready: () => wasOpened.value });
const known = computed(() => whole.data.value?.data ?? null);
/** What was read is what is ticked: another version that came meanwhile is told by the list. */
const isRead = computed(() => known.value?.version === props.skill.version);
const name = computed(() => inLocale(props.skill, 'name', locale.value));

function toggle() {
    isOpen.value = !isOpen.value;
    wasOpened.value = true;
}
</script>

<template>
  <li class="skill">
    <div class="skill__head">
      <div class="skill__words">
        <span class="skill__name"><bdi>{{ name }}</bdi></span>
        <span class="skill__purpose">{{ inLocale(skill, 'purpose', locale) }}</span>
        <StateMark of="skill" :state="standingOf(skill)" :why="skill.why === 'waits_for_review' ? null : saidIn(skill.said, locale)" />
      </div>
      <UiButton size="sm" :aria-expanded="isOpen ? 'true' : 'false'" :aria-label="`${word(isOpen ? 'close' : 'read')}: ${name}`" @click="toggle">{{ word(isOpen ? 'close' : 'read') }}</UiButton>
    </div>
    <div v-if="isOpen" class="skill__whole">
      <ResourceState :resource="whole" :rows="4"><template v-if="known"><SkillTerms :skill="known" /><SkillVersions :skill="known" /></template></ResourceState>
    </div>
    <p v-if="isRead && !known.may.includes('review')" class="skill__tick">{{ word('notYours') }}</p>
    <label v-else-if="isRead && known.check.passed" class="skill__tick"><input type="checkbox" :checked="ticked" @change="$emit('tick', $event.target.checked)" />{{ word('tick') }}</label>
  </li>
</template>

<style scoped>
.skill { padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.skill:last-child { border-block-end: 0; }
.skill__head { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-4); }
.skill__head > button { flex: none; }
.skill__words { display: grid; gap: var(--space-1); min-width: 0; line-height: var(--leading-body); }
.skill__name { font-weight: 500; }
.skill__purpose { font-size: var(--type-1); color: var(--text-muted); }
.skill__whole { margin-block-start: var(--space-3); }
.skill__tick { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; margin-block-start: var(--space-2); font-weight: 500; cursor: pointer; }
</style>
