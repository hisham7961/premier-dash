<script setup>
/* Who may say yes to a request: the right it takes, whether a second person has to, and who they are now. */
import { computed } from 'vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatList } from '../../../lib/format.js';
import { namesOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ request: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.decides.${key}`, values);
const told = computed(() => props.request.decides);
</script>

<template>
  <WorkforceRegion :title="word('title')">
    <div class="who">
      <p>{{ tn('workforce.gov.decides.takes', told.permissions.length, { permissions: formatList(namesOf(told.permissions, locale).map((name) => word('named', { name })), locale) }) }}</p>
      <p v-if="told.second_person">{{ word('second') }}</p>
      <template v-if="told.people">
        <ul v-if="told.people.length > 0" :aria-label="word('now')"><li v-for="one in told.people" :key="one.id"><bdi>{{ one.name }}</bdi></li></ul>
        <p v-else class="who__none">{{ word('nobody') }}</p>
        <p v-if="told.more > 0">{{ tn('workforce.gov.decides.more', told.more) }}</p>
      </template>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.who { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.who p, .who ul { margin: 0; }
.who ul { padding: 0; list-style: none; font-weight: 500; color: var(--text); }
.who .who__none { color: var(--warning-text); }
</style>
