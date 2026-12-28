<script setup>
/* Whom an employee manages, whom it reviews and which departments it leads. Not there where it is none of these. */
import { computed } from 'vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const lines = computed(() => ['manages', 'reviews'].filter((key) => props.one[key].length > 0));
const leads = computed(() => formatList(props.one.leads.map((one) => inLocale(one, 'name', locale.value)), locale.value));
</script>

<template>
  <WorkforceRegion v-if="leads" :title="word('leads')"><p class="leads"><bdi>{{ leads }}</bdi></p></WorkforceRegion>
  <WorkforceRegion v-for="key in lines" :key="key" :title="word(key)"><ul class="lines"><li v-for="who in one[key]" :key="who.id"><WhoLine :who="whoOf(who)" :size="32" /></li></ul></WorkforceRegion>
</template>

<style scoped>
.leads { margin: 0; font-size: var(--type-1); color: var(--text); }
.lines { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
</style>
