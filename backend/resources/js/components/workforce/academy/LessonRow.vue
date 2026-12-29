<script setup>
/* One lesson in the list: its name, whose advice it was, what was expected against what came as two bars, and how it stands. */
import { computed } from 'vue';
import WhatCame from './WhatCame.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const waits = computed(() => ['draft', 'reviewed', 'proposed'].includes(props.one.state.key));
const about = computed(() => [props.one.employee ? inLocale(props.one.employee, 'name', locale.value) : null, props.one.cause ? `${t('workforce.academy.lessons.cause')} ${props.one.cause[locale.value]}` : null].filter(Boolean));
</script>

<template>
  <span class="row">
    <span class="row__name" dir="auto">{{ one.title }}</span>
    <span class="row__state" :class="{ 'row__state--waits': waits }">{{ one.state[locale] }}</span>
    <span class="row__about"><WhoFace v-if="one.employee" :who="whoOf(one.employee)" :size="24" /><span v-for="line in about" :key="line">{{ line }}</span></span>
    <span v-if="one.measure" class="row__came"><span dir="auto">{{ one.measure }}</span><WhatCame :lesson="one" short /></span>
  </span>
</template>

<style scoped>
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); padding-block: var(--space-1); line-height: var(--leading-body); }
.row__name { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.row__state { display: inline-flex; align-items: center; gap: var(--space-2); block-size: 24px; font-size: var(--type-1); color: var(--text-3); }
.row__state--waits { color: var(--text); }
.row__state--waits::before { content: ''; inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--amber); }
.row__about { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-3); }
.row__came { grid-column: 1 / -1; display: grid; gap: var(--space-1); font-size: var(--type-1); }
</style>
