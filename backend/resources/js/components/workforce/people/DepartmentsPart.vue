<script setup>
/* The departments of the office as records: who leads and who stands over each, how many work in it, and what may be changed. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useDepartmentForms } from '../../../composables/useDepartmentForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** The organisation the page has read, for who can lead. */
    tree: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.people.department.${key}`, values);
const read = useWorkforceResource((ask) => ask('/departments'));
const rows = computed(() => read.data.value?.data.departments ?? []);
const open = computed(() => rows.value.filter((one) => one.closed_at === null));
const closed = computed(() => rows.value.filter((one) => one.closed_at !== null));
const names = computed(() => Object.fromEntries(rows.value.map((one) => [one.id, inLocale(one, 'name', locale.value)])));
const { dialog, add, change, close, reopen } = useDepartmentForms(() => props.tree, () => rows.value, () => { read.load(); emit('changed'); });

const many = (key, n) => tn(`workforce.people.department.${key}`, n, { n: formatNumber(n) });
const says = (one) => [
    names.value[one.under] && `${word('under')} ${names.value[one.under]}`,
    one.lead ? `${word('lead')} ${inLocale(one.lead, 'name', locale.value)}` : word('noLead'),
    one.manager && `${word('manager')} ${inLocale(one.manager, 'name', locale.value)}`,
    word('counts', { employees: many('employees', one.employees), people: many('people', one.people) }),
].filter(Boolean);
defineExpose({ change: (id) => { const one = rows.value.find((row) => row.id === id); if (one) change(one); } });
</script>

<template>
  <WorkforceRegion :title="word('title')" :resource="read" :is-empty="() => rows.length === 0" :empty="word('none')" framed>
    <template v-if="tree.may.includes('staff')" #actions><UiButton size="sm" @click="add(read.data.value?.data.could_open ?? [])">{{ word('add') }}</UiButton></template>
    <ul class="departments">
      <li v-for="one in open" :key="one.id">
        <div class="departments__what"><p class="departments__name"><bdi>{{ names[one.id] }}</bdi></p><p class="departments__says"><bdi v-for="line in says(one)" :key="line">{{ isolateFigures(line) }}</bdi></p></div>
        <span v-if="one.may.length > 0" class="departments__acts">
          <UiButton v-if="one.may.includes('change')" size="sm" :aria-label="`${word('change')} ${names[one.id]}`" @click="change(one)">{{ word('change') }}</UiButton>
          <UiButton v-if="one.may.includes('close')" size="sm" variant="ghost" :aria-label="`${word('close')} ${names[one.id]}`" @click="close(one)">{{ word('close') }}</UiButton>
        </span>
      </li>
    </ul>
    <FoldedPart v-if="closed.length > 0" class="departments__closed" :label="`${word('closed')} (${formatNumber(closed.length)})`">
      <ul class="departments">
        <li v-for="one in closed" :key="one.id">
          <div class="departments__what"><p class="departments__name"><bdi>{{ names[one.id] }}</bdi></p><p class="departments__says">{{ isolateFigures(word('isClosed', { day: formatDate(one.closed_at, locale) })) }}</p></div>
          <UiButton v-if="one.may.includes('reopen')" size="sm" :aria-label="`${word('reopen')} ${names[one.id]}`" @click="reopen(one)">{{ word('reopen') }}</UiButton>
        </li>
      </ul>
    </FoldedPart>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.departments { margin: 0; padding: 0; list-style: none; }
.departments li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); }
.departments li + li { border-block-start: 1px solid var(--border); }
.departments__what { flex: 1 1 240px; min-width: 0; }
.departments p { margin: 0; }
.departments__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.departments__says { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.departments__acts { display: inline-flex; flex-wrap: wrap; gap: var(--space-2); }
.departments__closed { padding: var(--space-2) var(--space-4); }
/* The frame around it is gone on a phone, and so is the room it needed. */
@media (max-width: 640px) { .departments li { padding-inline: 0; } }
</style>
