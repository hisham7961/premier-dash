<script setup>
/* What an employee may do by what it passed, and what is missing: the one thing whoever opens the academy asks. */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Skills `{ key, name }` it passed, and those it did not. */
    may: { type: Array, required: true },
    not: { type: Array, required: true },
    /** The verdict of the test this comes from, or null. */
    verdict: { type: Object, default: null },
    /** Sentences about it, each on a line of its own. */
    says: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const lists = computed(() => [['may', props.may], ['not', props.not]].filter(([key, list]) => key === 'may' || list.length > 0));
</script>

<template>
  <div class="holds">
    <StateMark v-if="verdict" :told="markOf('verdict', verdict)" />
    <div class="holds__lists">
      <section v-for="[key, list] in lists" :key="key">
        <h3>{{ word(key) }}</h3>
        <ul v-if="list.length > 0"><li v-for="one in list" :key="one.key">{{ one.name[locale] }}</li></ul>
        <p v-else>{{ word('nothingYet') }}</p>
      </section>
    </div>
    <p v-for="line in says" :key="line" class="holds__says">{{ isolateFigures(line) }}</p>
  </div>
</template>

<style scoped>
.holds { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.holds__lists { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(16rem, 100%), 1fr)); gap: var(--space-3) var(--space-6); }
.holds h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.holds ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-read); font-weight: 500; }
.holds p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.holds .holds__says { max-width: 72ch; font-size: var(--type-1); color: var(--text-muted); }
</style>
