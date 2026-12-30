<script setup>
/*
 * With whom the rows of a list lie: a face for each, and as many discs under it as rows are theirs, whoever has most first. Pressed, the
 * list shows theirs alone; pressed again, all of it. Employees stand by their departments instead, each as its own face.
 */
import { computed } from 'vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, who, names, count, faces }]` of `heldBy`: `who` a person, or `names` of a department with its `faces`. */
    held: { type: Array, required: true },
    label: { type: String, required: true },
});
const chosen = defineModel({ type: String, default: null });
const { t, locale } = useI18n();
const nameOf = (one) => (one.names ? inLocale(one.names, 'name', locale.value) : one.who ? inLocale(one.who, 'name', locale.value) : null) ?? t('workforce.parts.nobody');
const most = computed(() => Math.max(...props.held.map(({ count }) => count)));
</script>

<template>
  <ul class="held" :aria-label="label">
    <li v-for="one in held" :key="one.key">
      <button type="button" class="held__one" :class="{ 'is-back': chosen !== null && chosen !== one.key }" :aria-pressed="chosen === one.key" @click="chosen = chosen === one.key ? null : one.key">
        <span class="held__faces" :class="{ 'held__faces--many': one.faces }"><WhoFace v-for="who in one.faces ?? (one.who ? [one.who] : [])" :key="who.id" :who="who" :size="one.faces ? 32 : 44" /><i v-if="!one.faces && !one.who" class="held__nobody" /></span>
        <span class="held__words"><bdi>{{ nameOf(one) }}</bdi>{{ ' ' }}<strong class="num">{{ formatNumber(one.count, { locale }) }}</strong></span>
        <span v-if="!one.faces && most <= 12" class="held__discs" aria-hidden="true"><i v-for="n in one.count" :key="n" /></span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.held { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.held__one { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-inline-size: 92px; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: transparent; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.held__one:hover { background: var(--rest); }
.held__one[aria-pressed='true'] { background: var(--rest); }
.is-back > :is(.held__faces, .held__discs) { opacity: 0.4; }
.held__faces { display: flex; }
.held__faces--many { flex-wrap: wrap; gap: var(--space-2); }
/* On a phone the faces of a department stand in the list alone. */
@media (max-width: 640px) { .held__faces--many { display: none; } .held__one:has(> .held__faces--many) { min-inline-size: 0; padding: var(--space-2) var(--space-3); min-block-size: 44px; align-content: center; } }
@media (max-width: 640px) { .held__one { padding-inline: var(--space-2); } }
.held__nobody { inline-size: 44px; block-size: 44px; border: 1px dashed var(--edge); border-radius: var(--corner-pill); }
.held__words { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); }
.held__words strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.held__discs { display: grid; grid-template-columns: repeat(6, 10px); gap: var(--space-1); }
.held__discs i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--sky-hue); }
</style>
