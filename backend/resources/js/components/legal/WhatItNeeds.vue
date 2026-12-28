<script setup>
/*
 * What this page needs from outside before what it says can be relied on, closed until somebody asks.
 *
 * That a page exists says nothing about the law of a place. The server keeps one list of what each
 * part of the center waits for, and the documents are written from the same one.
 */
import { computed, ref } from 'vue';
import ExplainNotes from '../ExplainNotes.vue';
import ResourceState from '../ResourceState.vue';
import StatusChip from '../StatusChip.vue';
import { NEED_TONES, needSentences } from '../../lib/legalNeeds.js';
import { isolateFigures } from '../figureText.js';
import { said } from '../../lib/legalDuty.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalPartStore } from '../../stores/legalParts.js';

const props = defineProps({
    /** The part, by the key it has in `lib/legalModules.js`. */
    part: { type: String, required: true },
});

const { t, locale } = useI18n();
const store = useLegalPartStore();
const asked = ref(false);
const needs = computed(() => store.part(props.part)?.needs ?? []);

function opened(event) {
    if (!event.target.open || asked.value) return;
    asked.value = true;
    // What was missing may have come since: an entry was typed, a rule was approved.
    if (needs.value.some((need) => need.standing.code === 'missing')) store.load();
    else store.ensure();
}
</script>

<template>
  <ExplainNotes :title="t('legal.needs.title')" @toggle="opened">
    <ResourceState v-if="asked" :resource="store.resource" :rows="3">
      <ul class="needs">
        <li v-for="need in needs" :key="need.key">
          <p class="needs__name">{{ said(need.name, locale) }} <StatusChip :tone="NEED_TONES[need.standing.code]" :label="said(need.standing, locale)" /></p>
          <p v-for="line in needSentences(need, t, locale)" :key="line">{{ isolateFigures(line) }}</p>
        </li>
      </ul>
    </ResourceState>
  </ExplainNotes>
</template>

<style scoped>
.needs { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.needs__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-weight: 500; color: var(--text); }
.needs p { margin: 0; }
</style>
