<script setup>
/* What a colleague may say yes to in this office, and apart from it the rest, with the permission it takes. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ list: { type: Array, required: true }, you: { type: Boolean, default: false } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.person.${key}`, values);
const what = (key) => t(`workforce.people.approve.${key.replaceAll('.', '_')}`, {}, '') || t('workforce.people.approve.other');
const rows = computed(() => props.list.map((one) => ({ ...one, name: what(one.key), says: one.may ? null : one.permission ? word('without', { name: asWritten(inLocale(one.permission, 'name', locale.value)) }) : word('outside') })));
const groups = computed(() => [['may', true], ['mayNot', false]].map(([key, may]) => ({ key, some: rows.value.filter((one) => one.may === may) })).filter(({ some }) => some.length > 0));
</script>

<template>
  <WorkforceRegion :title="word(you ? 'approveYou' : 'approve')">
    <section v-for="{ key, some } in groups" :key="key" class="may" :class="`may--${key}`">
      <h3><UiIcon :name="key === 'may' ? 'check' : 'locked'" :size="16" />{{ word(key) }}</h3>
      <ul><li v-for="one in some" :key="one.key"><p>{{ one.name }}</p><small v-if="one.says">{{ one.says }}</small></li></ul>
    </section>
  </WorkforceRegion>
</template>

<style scoped>
.may + .may { margin-block-start: var(--space-5); }
.may h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text-2); }
.may--may h3 { color: var(--good); }
.may ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.may p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-word); }
.may small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
