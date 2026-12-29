<script setup>
/*
 * One shelf of the library: each skill by its name, what it is for and who has it. That it is ready and only reads is the usual and is not said;
 * what is in the way, what it leaves behind, what it costs and who looks at the result is.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import MoreRows from '../../MoreRows.vue';
import StateMark from '../shared/StateMark.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useFirstFew } from '../../../composables/useFirstFew.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ skills: { type: Array, required: true }, most: { type: Number, default: null } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.skills.${key}`, values);
const inTheWay = (one) => standingOf(one) !== 'ready';
/** What cannot be used now is never folded away. */
const { shown, isLong, all, toggle } = useFirstFew(() => [...props.skills].sort((a, b) => inTheWay(b) - inTheWay(a)), () => props.most);
const whyNot = (one) => (one.missing.length > 0 ? formatList(one.missing.map(({ said }) => saidIn(said, locale.value)), locale.value) : null);
const terms = (one) => [
    one.effect === 'none' ? null : `${word('terms.leaves')}: ${word(`leaves.${one.effect}`)}`,
    one.cost === 'none' ? null : word('list.costs', { what: word(`costs.${one.cost}`) }),
    ['none', 'checks'].includes(one.review) ? null : word('list.looks', { who: word(`looks.${one.review}`) }),
].filter(Boolean);
/** What the whole shelf has in common is said over it once. */
const common = computed(() => (props.skills.length < 3 ? [] : terms(props.skills[0]).filter((line) => props.skills.every((one) => terms(one).includes(line)))));
</script>

<template>
  <p v-for="line in common" :key="line" class="common">{{ line }}</p>
  <ul class="skills">
    <li v-for="one in shown" :key="one.key">
      <strong><OpenableName :to="`/workforce/skills/${one.key}`"><bdi>{{ inLocale(one, 'name', locale) }}</bdi></OpenableName></strong>
      <span class="purpose">{{ inLocale(one, 'purpose', locale) }}</span>
      <StateMark v-if="inTheWay(one)" of="skill" :state="standingOf(one)" :why="whyNot(one)" />
      <span v-for="line in terms(one).filter((said) => !common.includes(said))" :key="line" class="term">{{ line }}</span>
      <span class="held"><span v-if="one.held_by > 0" class="held__marks" aria-hidden="true"><i v-for="n in Math.min(one.held_by, 12)" :key="n" /></span>{{ one.held_by === 0 ? word('list.nobody') : tn('workforce.skills.list.holders', one.held_by) }}</span>
    </li>
  </ul>
  <MoreRows v-if="isLong" :all="all" :count="skills.length" @toggle="toggle" />
</template>

<style scoped>
.skills { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: var(--space-6); margin: 0; padding: 0; list-style: none; line-height: var(--leading-body); }
.skills li { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; overflow-wrap: anywhere; }
.skills strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.common { margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.purpose { font-size: var(--type-1); color: var(--text-2); }
.term { font-size: var(--type-1); }
.held { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.held__marks { display: inline-flex; gap: var(--space-1); }
.held__marks i { inline-size: 9px; block-size: 9px; border-radius: var(--corner-mark); background: var(--sky); }
</style>
