<script setup>
/* The days to come on which something is looked at, each with whose turn it is. */
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ on, held: [{ key, name, to }] }]`, the nearest first. */
    days: { type: Array, required: true },
    /** They are all there is to say, and lead. */
    leads: { type: Boolean, default: false },
});
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();
</script>

<template>
  <dl class="next" :class="{ 'next--leads': leads }">
    <div v-for="{ on, held } in days" :key="on">
      <dt><bdi>{{ formatDate(on, locale) }}</bdi></dt>
      <dd><template v-for="(row, at) in held" :key="row.key"><template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><router-link :to="row.to" @pointerenter="near = row.key" @pointerleave="near = null">{{ row.name }}</router-link></template></dd>
    </div>
  </dl>
</template>

<style scoped>
.next { display: grid; gap: var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next dt { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.next--leads { gap: var(--space-6); margin-block: var(--space-3); font-size: var(--type-3); }
.next--leads dt { font-size: var(--type-5); }
.next dd { margin: 0; color: var(--text-2); }
.next a { color: var(--text); text-decoration: none; }
.next a:hover { text-decoration: underline; text-underline-offset: 4px; }
</style>
