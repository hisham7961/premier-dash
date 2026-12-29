<script setup>
/* What an employee will do, see and cost, in sentences, before anybody is asked to approve it. They are the server's, for whoever reads. */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

/** `says` of a beginning or of `GET versions/{v}/preview`: `{ en: [], ar: [] }`. */
const props = defineProps({ says: { type: Object, required: true } });

const { locale } = useI18n();
const lines = computed(() => props.says[locale.value === 'ar' ? 'ar' : 'en'] ?? []);
/** "When you ask, it may do this:" and then what: the question of the line is set apart from its answer. */
const parts = (line) => { const at = line.indexOf(': '); return at > 0 && at < 70 ? [line.slice(0, at + 1), line.slice(at + 2)] : [null, line]; };
</script>

<template>
  <ul class="says">
    <li v-for="line in lines" :key="line"><strong v-if="parts(line)[0]">{{ parts(line)[0] }}</strong> {{ parts(line)[1] }}</li>
  </ul>
</template>

<style scoped>
.says { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); line-height: var(--leading-read); }
strong { display: block; font-weight: var(--weight-name); }
</style>
