<script setup>
/* What an employee will do, see and cost, in sentences, before anybody is asked to approve it. They are the server's, for whoever reads. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { useI18n } from '../../../i18n/index.js';

/** `says` of a beginning or of `GET versions/{v}/preview`: `{ en: [], ar: [] }`. */
const props = defineProps({ says: { type: Object, required: true } });

const { locale } = useI18n();
const lines = computed(() => props.says[locale.value === 'ar' ? 'ar' : 'en'] ?? []);
/** "When you ask, it may do this:" and then what: the question of the line is set apart from its answer. */
const parts = (line) => { const at = line.indexOf(': '); return at > 0 && at < 70 ? [line.slice(0, at + 1), line.slice(at + 2)] : [null, line]; };
/** More than this and an answer is a list nobody reads in a margin: it says how many there are, and opens. */
const FEW = 4;
const told = computed(() => lines.value.map((line) => {
    const [asks, answer] = parts(line);
    const many = asks === null ? 0 : answer.split(/[,،] /).length;

    return { line, asks, answer, many: many > FEW ? many : 0 };
}));
</script>

<template>
  <ul class="says">
    <li v-for="one in told" :key="one.line">
      <details v-if="one.many"><summary><strong>{{ one.asks }}</strong> <FigureText :value="one.many" kind="count" class="says__many" /></summary><p>{{ one.answer }}</p></details>
      <template v-else><strong v-if="one.asks">{{ one.asks }}</strong> {{ one.answer }}</template>
    </li>
  </ul>
</template>

<style scoped>
.says { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-2); line-height: var(--leading-read); }
strong { display: block; font-weight: var(--weight-name); }
summary strong { display: inline; }
.says p { margin: 0; }
.says__many { margin-inline-start: auto; font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
