<script setup>
/*
 * The four levels, who works at each, and what each adds: what an employee does when asked and what it may
 * begin by itself. Beneath them what no employee ever does, whatever its level and whoever asks.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { byLevel, namesOf, nameOf } from '../../../lib/workforce/gov.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ levels: { type: Array, required: true }, acts: { type: Array, required: true }, never: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.gov.levels.${key}`);
const listed = (many) => formatList(namesOf(many, locale.value), locale.value);
const rows = computed(() => props.levels.map((one) => ({ ...one, ...byLevel(props.acts, one.level) })));
/** That nobody works at any level is said once, under all of them. */
const hasAnybody = computed(() => rows.value.some(({ employees }) => employees.length > 0));
const onlyAsked = computed(() => props.acts.filter((one) => one.by_itself_from === null));
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('note')">
    <ol class="levels">
      <li v-for="one in rows" :key="one.level">
        <div class="levels__head">
          <h3>{{ t(`workforce.parts.level.names.${one.level}`) }}: {{ nameOf(one, locale) }}</h3>
          <p>{{ inLocale(one, 'says', locale) }}</p>
        </div>
        <dl>
          <div v-if="one.asked.length > 0"><dt>{{ word('asked') }}</dt><dd>{{ listed(one.asked) }}</dd></div>
          <div v-if="one.itself.length > 0"><dt>{{ word('itself') }}</dt><dd>{{ listed(one.itself) }}</dd></div>
          <div v-if="hasAnybody"><dt>{{ word('who') }}</dt><dd>
            <ul v-if="one.employees.length > 0"><li v-for="who in one.employees" :key="who.id"><OpenableName :to="`/workforce/employees/${who.id}`"><bdi>{{ nameOf(who, locale) }}</bdi></OpenableName></li></ul>
            <span v-else class="levels__none">{{ word('nobody') }}</span>
          </dd></div>
        </dl>
      </li>
    </ol>
    <p v-if="!hasAnybody" class="levels__asked">{{ t('workforce.people.organisation.empty') }}</p>
    <p v-if="onlyAsked.length > 0" class="levels__asked">{{ t('workforce.gov.levels.onlyAsked', { acts: listed(onlyAsked) }) }}</p>
    <div class="never">
      <h3>{{ word('never') }}</h3>
      <p>{{ word('neverNote') }}</p>
      <ul><li v-for="one in never" :key="one.key">{{ nameOf(one, locale) }}</li></ul>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.levels { margin: 0; padding: 0; list-style: none; }
.levels > li { display: grid; gap: var(--space-2) var(--space-6); padding: var(--space-4) 0; }
.levels h3, .never h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.levels p, .never p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.levels dl { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.levels dt { font-size: var(--type-1); color: var(--text-muted); }
.levels dd { margin: 0; overflow-wrap: anywhere; }
.levels ul, .never ul { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; }
.levels__none { color: var(--text-muted); }
.levels__asked { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.never { margin-block-start: var(--space-5); }
.never ul { gap: var(--space-1) var(--space-4); margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
@media (min-width: 900px) { .levels > li { grid-template-columns: minmax(220px, 1fr) minmax(0, 2.2fr); } }
</style>
