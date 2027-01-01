<script setup>
/* What is written at one place of a connector: one word, or a map with every key on a line of its own and the reader's language first. */
import { computed } from 'vue';
import { linesOfValue } from '../../../lib/enterprise/valueLines.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ value: { type: null, required: true }, /** It stood there and stands there no more. */ gone: { type: Boolean, default: false } });
const { locale } = useI18n();
const lines = computed(() => linesOfValue(props.value, locale.value));
</script>

<template>
  <code v-if="lines.length === 1 && !lines[0].key" class="written" :class="{ gone }" dir="ltr">{{ lines[0].text }}</code>
  <dl v-else class="written written--map" :class="{ gone }">
    <div v-for="(one, at) in lines" :key="at"><dt :class="{ heard: one.key === lines[at - 1]?.key }"><code dir="ltr">{{ one.key }}</code></dt><dd><bdi v-if="one.lang" :lang="one.lang" :dir="one.lang === 'ar' ? 'rtl' : 'ltr'">{{ one.text }}</bdi><code v-else dir="ltr">{{ one.text }}</code></dd></div>
  </dl>
</template>

<style scoped>
.written { font-size: var(--type-1); overflow-wrap: anywhere; text-align: start; }
.written--map { display: grid; gap: var(--space-1); margin: 0; line-height: var(--leading-body); }
.written--map > div { display: grid; grid-template-columns: minmax(0, 7rem) minmax(0, 1fr); gap: var(--space-3); }
.written--map dt { grid-column: 1; color: var(--text-3); }
.written--map dd { grid-column: 2; margin: 0; }
.written--map code { font-size: var(--type-0); }
.gone, .gone dd { color: var(--text-3); text-decoration: line-through; }
.heard { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); }
</style>
