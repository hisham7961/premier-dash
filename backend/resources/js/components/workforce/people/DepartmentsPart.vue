<script setup>
/* The departments of the office as records: who leads and who stands over each, how many work in it, and what may be changed. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import UiButton from '../../UiButton.vue';
import WhoFace from '../shared/WhoFace.vue';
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
const { dialog, add, change, fill, close, reopen } = useDepartmentForms(() => props.tree, () => rows.value, () => { read.load(); emit('changed'); });

const many = (key, n) => tn(`workforce.people.department.${key}`, n, { n: formatNumber(n) });
const says = (one) => [
    names.value[one.under] && `${word('under')} ${names.value[one.under]}`,
    one.lead ? `${word('lead')} ${inLocale(one.lead, 'name', locale.value)}` : word('noLead'),
    one.manager && `${word('manager')} ${inLocale(one.manager, 'name', locale.value)}`,
    word('counts', { employees: many('employees', one.employees), people: many('people', one.people) }),
].filter(Boolean);
defineExpose({ fill: (id) => { const one = rows.value.find((row) => row.id === id); if (one) fill(one); } });
</script>

<template>
  <WorkforceRegion :title="word('title')" :resource="read" :is-empty="() => rows.length === 0" :empty="word('none')">
    <template v-if="tree.may.includes('staff')" #actions><UiButton size="sm" @click="add(read.data.value?.data.could_open ?? [])">{{ word('add') }}</UiButton></template>
    <LineRows :label="word('title')" two>
      <OneLine v-for="one in open" :key="one.id" :name="names[one.id]">
        <template #mark><WhoFace v-if="one.lead" :who="{ ...one.lead, being: one.lead.kind === 'employee' ? 'ai' : 'human' }" :size="36" /><span v-else class="nobody" aria-hidden="true" /></template>
        <template #under><bdi v-for="line in says(one)" :key="line">{{ isolateFigures(line) }}</bdi></template>
        <template v-if="one.may.length > 0" #acts>
          <UiButton v-if="one.may.includes('change')" size="sm" :aria-label="`${word('change')} ${names[one.id]}`" @click="change(one)">{{ word('change') }}</UiButton>
          <UiButton v-if="one.may.includes('close')" size="sm" variant="ghost" :aria-label="`${word('close')} ${names[one.id]}`" @click="close(one)">{{ word('close') }}</UiButton>
        </template>
      </OneLine>
    </LineRows>
    <FoldedPart v-if="closed.length > 0" :label="`${word('closed')} (${formatNumber(closed.length)})`">
      <LineRows :label="word('closed')">
        <OneLine v-for="one in closed" :key="one.id" :name="names[one.id]">
          <template #under><span>{{ isolateFigures(word('isClosed', { day: formatDate(one.closed_at, locale) })) }}</span></template>
          <template v-if="one.may.includes('reopen')" #acts><UiButton size="sm" :aria-label="`${word('reopen')} ${names[one.id]}`" @click="reopen(one)">{{ word('reopen') }}</UiButton></template>
        </OneLine>
      </LineRows>
    </FoldedPart>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.nobody { display: inline-block; inline-size: 36px; block-size: 36px; border: 1px dashed var(--edge); border-radius: var(--corner-inner); }
</style>
