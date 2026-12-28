<script setup>
/*
 * Whether a skill can be used in this office by this reader now. Where it cannot: why, what is missing, which
 * right it is and who gives it, and what is ready in its place.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WaysOut from '../shared/WaysOut.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A skill of an office: `{ ready, why, said, missing, lacks, use_instead }`. */
    skill: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.here.${key}`, values);
const state = computed(() => standingOf(props.skill));
const lacks = computed(() => formatList(props.skill.lacks.map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value));
</script>

<template>
  <div class="stands">
    <p class="stands__state"><StateMark of="skill" :state="state" /></p>
    <template v-if="state !== 'ready'">
      <p v-if="skill.said && skill.missing.length === 0">{{ saidIn(skill.said, locale) }}</p>
      <template v-if="skill.missing.length > 0">
        <h3>{{ word('missing') }}</h3>
        <WaysOut :ways="skill.missing" />
      </template>
      <p v-if="skill.lacks.length > 0">{{ word('lacks', { rights: lacks }) }} <OpenableLink to="/admin/users">{{ word('toUsers') }}</OpenableLink></p>
      <h3>{{ word('instead') }}</h3>
      <ul v-if="skill.use_instead.length > 0" class="stands__instead">
        <li v-for="one in skill.use_instead" :key="one.key"><OpenableName :to="`/workforce/skills/${one.key}`"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></li>
      </ul>
      <p v-else>{{ word('nothingInstead') }}</p>
    </template>
    <p v-else>{{ word('ready') }}</p>
  </div>
</template>

<style scoped>
.stands { max-width: 70ch; line-height: var(--leading-body); }
.stands p { margin: 0 0 var(--space-2); }
.stands h3 { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.stands ul { margin: 0; padding-inline-start: var(--space-4); }
.stands__instead a { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
