<script setup>
/*
 * Searches that were sent, by what they share: their words large, each piece underlined by where it is from, and in one quiet line whom they were
 * put to and what came back. What the lines mean is said once over them.
 *
 *     <SentWords :groups="[{ key, name, notes: [], searches: [{ key, words, origin, about: [], isAmiss }] }]" />
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OriginKey from './OriginKey.vue';
import OriginWords from './OriginWords.vue';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({ groups: { type: Array, required: true }, most: { type: Number, default: 12 } });
const all = computed(() => props.groups.flatMap(({ searches }) => searches));
</script>

<template>
  <div class="sent">
    <OriginKey :searches="all" />
    <section v-for="group in groups" :key="group.key">
      <h3 v-if="group.name"><b>{{ isolateFigures(group.name) }}</b> <span v-for="note in group.notes" :key="note">{{ isolateFigures(note) }}</span></h3>
      <FirstFew v-slot="{ rows }" :rows="group.searches" :most="most">
        <ul><li v-for="one in rows" :key="one.key" :class="{ 'is-amiss': one.isAmiss }"><OriginWords :words="one.words" :origin="one.origin" /><small v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</small></li></ul>
      </FirstFew>
    </section>
  </div>
</template>

<style scoped>
.sent { display: grid; gap: var(--space-5); container-type: inline-size; }
.sent section { display: grid; gap: var(--space-3); min-inline-size: 0; }
.sent h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); margin: 0; font-size: var(--type-2); }
.sent h3 b { font-weight: var(--weight-name); }
.sent h3 span { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-3); }
.sent ul { display: grid; gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.sent li { display: grid; align-content: start; gap: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-read); overflow-wrap: anywhere; }
.sent small { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.sent .is-amiss small { color: var(--coral-ink); }
@container (min-width: 40rem) { .sent ul { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 68rem) { .sent ul { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>
