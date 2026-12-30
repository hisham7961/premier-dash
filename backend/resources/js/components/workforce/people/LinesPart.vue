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
const leads = computed(() => formatList(props.one.leads.map((one) => inLocale(one, 'name', locale.value)), locale.value));
/** One piece for all three: the first names it, the others are headings in it. */
const all = computed(() => [...(leads.value ? [{ key: 'leads', name: leads.value }] : []), ...['manages', 'reviews'].filter((key) => props.one[key].length > 0).map((key) => ({ key, who: props.one[key] }))]);
</script>

<template>
  <WorkforceRegion v-if="all.length > 0" :title="word(all[0].key)">
    <section v-for="({ key, name, who }, at) in all" :key="key" class="line">
      <h3 v-if="at > 0">{{ word(key) }}</h3>
      <p v-if="name" class="leads"><bdi>{{ name }}</bdi></p>
      <ul v-else class="lines"><li v-for="person in who" :key="person.id"><WhoLine :who="whoOf(person)" :size="32" /></li></ul>
    </section>
  </WorkforceRegion>
</template>

<style scoped>
.line + .line { margin-block-start: var(--space-4); }
.line h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text-muted); }
.leads { margin: 0; font-size: var(--type-1); color: var(--text); }
.lines { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
</style>
