<script setup>
/*
 * One skill that waits for a review, read beside the list: what it is for, everything a reviewer has to know, and at the end of it the tick.
 * It is not offered where the skill breaks its contract or somebody else decides about it.
 */
import { computed } from 'vue';
import Piece from '../../layout/Piece.vue';
import ResourceState from '../../ResourceState.vue';
import SkillTerms from './SkillTerms.vue';
import SkillVersions from './SkillVersions.vue';
import StateMark from '../shared/StateMark.vue';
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
const word = (key) => t(`workforce.skills.${key}`);
const whole = useWorkforceResource((ask) => ask(`/skills/${props.skill.key}`), { of: 'center' });
const known = computed(() => whole.data.value?.data ?? null);
/** What was read is what is ticked: another version that came meanwhile is told by the list. */
const isRead = computed(() => known.value?.version === props.skill.version);
</script>

<template>
  <div class="reads">
    <Piece as="section" class="reads__what">
      <h2>{{ inLocale(skill, 'name', locale) }}</h2>
      <p>{{ inLocale(skill, 'purpose', locale) }}</p>
      <StateMark v-if="skill.why !== 'waits_for_review'" of="skill" :state="standingOf(skill)" :why="saidIn(skill.said, locale)" />
      <ResourceState :resource="whole" :rows="4"><SkillTerms v-if="known" :skill="known" /></ResourceState>
    </Piece>
    <Piece v-if="known" as="section" class="reads__what">
      <h3>{{ word('versions.title') }}</h3><SkillVersions :skill="known" />
      <p v-if="isRead && !known.may.includes('review')">{{ word('review.notYours') }}</p>
      <label v-else-if="isRead && known.check.passed" class="reads__tick"><input type="checkbox" :checked="ticked" @change="$emit('tick', $event.target.checked)" />{{ word('review.tick') }}</label>
    </Piece>
  </div>
</template>

<style scoped>
.reads { display: grid; gap: var(--frame-gap); }
.reads__what { display: grid; gap: var(--space-4); padding: var(--space-5); line-height: var(--leading-body); }
.reads :is(h2, h3, p) { margin: 0; }
.reads h2 { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.reads h3 { font-size: var(--type-3); font-weight: var(--weight-name); }
.reads__tick { display: inline-flex; align-items: center; gap: var(--space-3); min-height: 44px; font-weight: var(--weight-name); cursor: pointer; }
.reads__tick input { inline-size: 20px; block-size: 20px; }
</style>
