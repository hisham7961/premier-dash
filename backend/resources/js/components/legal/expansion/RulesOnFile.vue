<script setup>
/*
 * What each place's approved rules speak on and what they leave unsaid, topic by topic.
 *
 * A topic nobody has a rule on is named under the table. In it, rows of nothing would bury the rows
 * that say something.
 */
import FirstFew from '../../../components/FirstFew.vue';
import { computed } from 'vue';
import { formatList } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ places: { type: Array, required: true } });
const { t, tn, locale } = useI18n();

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const topics = computed(() => (props.places[0]?.topics ?? []).map((topic) => ({
    key: topic.topic,
    label: words(topic, 'label'),
    rules: props.places.map((place) => ({ place: place.id, count: place.topics.find((one) => one.topic === topic.topic)?.rules ?? 0 })),
})));
const said = computed(() => topics.value.filter(({ rules }) => rules.some(({ count }) => count > 0)));
const unsaid = computed(() => topics.value.filter((topic) => !said.value.includes(topic)).map(({ label }) => label));
</script>

<template>
  <div>
    <FirstFew v-if="said.length > 0" v-slot="{ rows }" :rows="said" :most="6">
    <div class="rules">
      <table>
        <thead>
          <tr>
            <th scope="col">{{ t('legal.expansion.topic') }}</th>
            <th v-for="place in places" :key="place.id" scope="col"><bdi>{{ words(place, 'name') }}</bdi></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="topic in rows" :key="topic.key">
            <th scope="row">{{ topic.label }}</th>
            <td v-for="one in topic.rules" :key="one.place" :class="{ silent: one.count === 0 }">
              <span class="beads" aria-hidden="true"><i v-for="bead in Math.min(Math.max(one.count, 1), 8)" :key="bead" /></span>
              {{ one.count > 0 ? tn('legal.expansion.rulesOnFile', one.count) : t('legal.expansion.saysNothing') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    </FirstFew>
    <p v-if="unsaid.length > 0" class="unsaid">{{ t('legal.expansion.topicsUnsaid', { topics: formatList(unsaid, locale) }) }}</p>
  </div>
</template>

<style scoped>
.rules { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
th, td { padding: var(--space-3) 0; padding-inline-end: var(--space-4); text-align: start; vertical-align: top; }
thead th { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
tbody th { font-weight: 500; color: var(--text); }
tbody tr > * { border-block-start: 1px solid var(--border); }
td { white-space: nowrap; color: var(--text); }
.silent { color: var(--text-muted); }
/* A bead for each rule, and a ring where the rules say nothing. */
.beads { display: flex; gap: var(--space-1); margin-block-end: var(--space-1); }
.beads i { width: var(--space-2); height: var(--space-2); border-radius: var(--corner-pill); background: var(--sky-hue); }
.silent .beads i { background: none; box-shadow: inset 0 0 0 1.5px var(--graphite-hue); }
.unsaid { margin: var(--space-2) var(--space-1) 0; max-width: 52rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
</style>
