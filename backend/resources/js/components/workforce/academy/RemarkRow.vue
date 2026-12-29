<script setup>
/* One remark in the list: what was said of the result in the words of whoever said it, on whose work, and whether it waits for an answer. */
import { computed } from 'vue';
import WhoFace from '../shared/WhoFace.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const waits = computed(() => props.one.state.key === 'open');
const about = computed(() => [props.one.employee ? inLocale(props.one.employee, 'name', locale.value) : null, asWritten(props.one.said_by?.name), formatDate(props.one.said_at, locale.value)].filter(Boolean).join(t('workforce.academy.list.sep')));
</script>

<template>
  <span class="row">
    <WhoFace v-if="one.employee" :who="whoOf(one.employee)" :size="40" /><span v-else class="row__nobody" aria-hidden="true" />
    <span class="row__said"><strong>{{ one.verdict[locale] }}</strong><span v-if="one.reason" class="row__words" dir="auto" :title="one.reason">{{ one.reason }}</span></span>
    <span class="row__state" :class="{ 'row__state--waits': waits }">{{ one.state[locale] }}</span>
    <span class="row__about"><bdi>{{ about }}</bdi></span>
  </span>
</template>

<style scoped>
.row { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); line-height: var(--leading-body); }
.row > :first-child { grid-row: 1 / 3; }
.row__nobody { inline-size: 40px; }
.row__said { display: grid; min-width: 0; }
.row__said strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.row__words { overflow: hidden; font-size: var(--type-1); text-overflow: ellipsis; white-space: nowrap; }
.row__state { display: inline-flex; align-items: center; gap: var(--space-2); block-size: 24px; font-size: var(--type-1); color: var(--text-3); }
.row__state--waits { color: var(--text); font-weight: var(--weight-word); }
.row__state--waits::before { content: ''; inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--orchid); }
.row__about { grid-column: 2 / -1; font-size: var(--type-1); color: var(--text-3); }
</style>
