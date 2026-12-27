<script setup>
/* What a colleague may say yes to in this office, and for the rest which permission it takes. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ list: { type: Array, required: true }, you: { type: Boolean, default: false } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.person.${key}`, values);
const what = (key) => t(`workforce.people.approve.${key.replaceAll('.', '_')}`, {}, '') || t('workforce.people.approve.other');
const rows = computed(() => props.list.map((one) => ({ ...one, name: what(one.key), says: one.may ? null : one.permission ? word('without', { name: asWritten(inLocale(one.permission, 'name', locale.value)) }) : word('outside') })));
</script>

<template>
  <WorkforceRegion :title="word(you ? 'approveYou' : 'approve')" framed>
    <ul class="may"><li v-for="one in rows" :key="one.key"><div><p>{{ one.name }}</p><small v-if="one.says">{{ one.says }}</small></div><StatusChip :tone="one.may ? 'positive' : 'neutral'" :label="word(one.may ? 'may' : 'mayNot')" /></li></ul>
  </WorkforceRegion>
</template>

<style scoped>
.may { margin: 0; padding: 0; list-style: none; }
.may li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); padding: var(--space-3) var(--space-4); }
.may li + li { border-block-start: 1px solid var(--border); }
.may div { min-width: 0; }
.may p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.may small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
/* The frame around it is gone on a phone, and so is the room it needed. */
@media (max-width: 640px) { .may li { padding-inline: 0; } }
</style>
