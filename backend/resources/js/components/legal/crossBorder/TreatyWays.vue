<script setup>
/*
 * One country and its ways to the others: a full line where a treaty is in force, a hatched one where a treaty is on record and not in
 * force, and no line at all to a country nobody has looked at. That no line is drawn never says that there is no treaty.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    home: { type: String, default: null },
    /** `[{ key, name, state, word, says }]`, `state` as the server has it. */
    countries: { type: Array, required: true },
});

const RANK = { in_force: 0, recorded_and_not_in_force: 1 };
const joined = computed(() => props.countries.filter(({ state }) => state in RANK).toSorted((a, b) => RANK[a.state] - RANK[b.state]));
const others = computed(() => props.countries.filter(({ state }) => !(state in RANK)));
</script>

<template>
  <div class="ways">
    <div class="ways__net">
      <p v-if="home" class="ways__home"><bdi>{{ home }}</bdi></p>
      <ul v-if="joined.length > 0">
        <li v-for="one in joined" :key="one.key" :class="{ open: one.state !== 'in_force' }">
          <Stretch class="ways__way" :look="one.state === 'in_force' ? 'full' : 'open'" :round="0" />
          <p class="ways__there"><bdi>{{ one.name }}</bdi> <span>{{ one.word }}</span></p>
        </li>
      </ul>
    </div>
    <div v-if="others.length > 0" class="ways__others">
      <ul><li v-for="one in others" :key="one.key"><bdi>{{ one.name }}</bdi></li></ul>
      <p>{{ others[0].word }}</p>
    </div>
  </div>
</template>

<style scoped>
.ways { display: grid; gap: var(--space-5); }
.ways ul { margin: 0; padding: 0; list-style: none; }
.ways__net { display: grid; grid-template-columns: minmax(84px, 3fr) minmax(0, 7fr); }
.ways__home, .ways__there { display: grid; align-content: center; margin: 0; padding: var(--space-3); font-weight: var(--weight-name); line-height: var(--leading-head); border-radius: var(--corner-inner); }
.ways__home { min-block-size: 72px; font-size: var(--type-3); color: var(--on-bone); background: var(--bone); }
.ways__net > ul { display: grid; align-content: center; gap: var(--space-2); }
.ways__net li { display: grid; grid-template-columns: minmax(24px, 2fr) minmax(0, 5fr); align-items: center; }
.ways__way { inline-size: 100%; block-size: 14px; }
.ways__there { min-block-size: 56px; font-size: var(--type-2); color: var(--sky-on); background: var(--sky-fill); }
.ways__there span { font-size: var(--type-0); font-weight: var(--weight-text); }
.open .ways__there { color: var(--text); background: none; box-shadow: inset 0 0 0 1.5px var(--sky); }
.ways__others ul { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.ways__others li { padding: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--line); }
.ways__others p { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); }
</style>
