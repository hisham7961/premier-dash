<script setup>
/*
 * What is asked of the reader, a row for each kind with how much of it there is and the faces of whoever waits. Kinds in which nothing waits
 * are named together in one line under them. Pressed, a kind stands beside and beneath.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ what, label, label_ar, total, orders }]` */
    groups: { type: Array, required: true },
    label: { type: String, required: true },
});
const chosen = defineModel({ type: String, required: true });
const { t, locale } = useI18n();
const narrow = useNarrow('row');
const waiting = computed(() => props.groups.filter(({ total }) => total > 0));
const quiet = computed(() => props.groups.filter(({ total }) => total === 0));
/** Whoever stands behind it, each once. */
const facesOf = ({ orders }) => [...new Map(orders.filter(({ who }) => who).map(({ who }) => [who.id, who])).values()].slice(0, 9);
</script>

<template>
  <div class="asked" :class="{ 'asked--one': waiting.length === 1 }">
    <ul class="asked__rows" :aria-label="label">
      <li v-for="one in waiting" :key="one.what">
        <button type="button" class="asked__one" :aria-pressed="chosen === one.what" @click="chosen = one.what">
          <span>{{ inLocale(one, 'label', locale) }}</span>{{ ' ' }}<strong><FigureText :value="one.total" kind="count" /></strong>
          <span class="asked__faces" aria-hidden="true"><WhoFace v-for="who in facesOf(one)" :key="who.id" :who="who" :size="narrow ? 32 : waiting.length === 1 ? 60 : 44" /></span>
        </button>
      </li>
    </ul>
    <div v-if="quiet.length > 0" class="asked__quiet">
      <p>{{ t('workforce.people.mine.nothingIn') }}</p>
      <ul :aria-label="t('workforce.people.mine.nothingIn')">
        <li v-for="one in quiet" :key="one.what"><button type="button" :aria-pressed="chosen === one.what" @click="chosen = one.what">{{ inLocale(one, 'label', locale) }}{{ ' ' }}<span class="sr-only">0</span></button></li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.asked { container: asked / inline-size; display: grid; align-content: space-between; gap: var(--space-5); block-size: 100%; }
.asked ul { margin: 0; padding: 0; list-style: none; }
.asked__rows { display: grid; gap: var(--space-1); }
.asked--one .asked__one { gap: var(--space-5) var(--space-4); }
.asked__one { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); inline-size: 100%; min-block-size: 48px; padding: var(--space-2) var(--space-4); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); text-align: start; cursor: pointer; }
.asked__one:hover, .asked__one[aria-pressed='true'] { background: var(--rest); }
.asked__one strong { font-size: var(--type-7); line-height: var(--leading-tight); }
.asked__one { padding-block: var(--space-4); }
.asked__quiet { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); padding-inline: var(--space-4); font-size: var(--type-1); color: var(--text-3); }
.asked__quiet p { margin: 0; }
.asked__quiet ul { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.asked__quiet button { min-block-size: 40px; padding: var(--space-1) var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; cursor: pointer; }
.asked__quiet button:hover, .asked__quiet button[aria-pressed='true'] { background: var(--rest); color: var(--text); }
.asked__faces { display: flex; flex-wrap: wrap; grid-column: 1 / -1; gap: var(--space-2); }
/* In a hand the figure stands beside the name and the faces under it, so that every kind and what is to be taken first are near each other. */
@container asked (max-width: 420px) {
  .asked { gap: var(--space-3); }
  .asked .asked__one { padding: var(--space-3) var(--space-4); gap: var(--space-2) var(--space-3); }
  .asked__one strong { grid-area: 1 / 2 / span 2; font-size: var(--type-6); }
  .asked__one:not(:has(.asked__faces > *)) { grid-template-rows: auto 0; row-gap: 0; }
  .asked__faces { grid-column: 1; }
}
@container asked (min-width: 600px) {
  .asked:not(.asked--one) .asked__one { grid-template-columns: minmax(0, 1fr) auto minmax(3ch, auto); }
  .asked:not(.asked--one) strong { grid-column: 3; text-align: end; }
  .asked:not(.asked--one) .asked__faces { grid-area: 1 / 2; }
}
</style>
