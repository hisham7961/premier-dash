<script setup>
/* The records something points to, each by its name for whoever may open it, and how many of them are withheld. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ refs: { type: Array, required: true } });

const { t, tn } = useI18n();
const named = computed(() => props.refs.filter(({ kind }) => kind !== 'withheld'));
const withheld = computed(() => props.refs.length - named.value.length);
</script>

<template>
  <ul v-if="refs.length > 0" class="refs">
    <li v-for="one in named" :key="`${one.kind}-${one.id}`"><span class="refs__kind">{{ t(`workforce.talk.refs.${one.kind}`) }}</span>{{ ' ' }}<OpenableName :to="one.to ?? null"><bdi>{{ one.title ?? isolateFigures(t('workforce.talk.refs.numbered', { n: one.id })) }}</bdi></OpenableName></li>
    <li v-if="withheld > 0" class="refs__withheld">{{ isolateFigures(tn('workforce.talk.refs.withheld', withheld)) }}</li>
  </ul>
</template>

<style scoped>
.refs { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.refs__kind { color: var(--text-muted); }
.refs__kind::after { content: ':'; }
.refs__withheld { color: var(--text-muted); }
</style>
