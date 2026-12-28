<script setup>
/* Which place of an answer is which field here: one row for each field, with how it is read and which word means which. */
import { computed, reactive, watch } from 'vue';
import DataTable from '../../DataTable.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { READ_AS, entryOf, fieldOf } from '../../../lib/enterprise/builder.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ dataset: { type: Object, default: null }, map: { type: Object, default: () => ({}) } });
const emit = defineEmits(['change']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.form.${key}`, more);

/** What every row of a source has beside its own fields. */
const EVERY = ['key', 'seen_at', 'is_gone'];
const rows = reactive({});
const names = computed(() => [...EVERY.map((key) => ({ key, name: word(`every.${key}`), must: key === 'key' })), ...(props.dataset?.fields ?? []).map(({ key, name, must }) => ({ key, name: sentenceOf(name, locale.value), must }))]);
const columns = computed(() => [['name', 'field'], ['place', 'place'], ['as', 'readAs']].map(([key, label]) => ({ key, label: word(label), primary: key === 'name' })));
const first = props.map ?? {};
for (const { key } of names.value) rows[key] = fieldOf(first[key]);
/** Told in a way these boxes have no words for: such a field stays the text it is. */
const held = new Set(Object.keys(rows).filter((key) => rows[key].more !== ''));

/** Null where a row holds further words that cannot be read: the step is not kept then. */
function changed() {
    const map = {};

    for (const [key, row] of Object.entries(rows)) {
        const entry = entryOf(row);
        if (entry === null) return emit('change', null);
        if (entry !== undefined) map[key] = entry;
    }

    // A field that is not among those named here stays as it is.
    return emit('change', { ...Object.fromEntries(Object.entries(first).filter(([key]) => !(key in rows))), ...map });
}
watch(rows, changed);
</script>

<template>
  <DataTable :columns="columns" :rows="names" row-key="key" framed>
    <template #cell-name="{ row }">{{ row.name }}<span v-if="row.must" class="must">{{ word('must') }}</span></template>
    <template #cell-place="{ row: { key, name } }">
      <UiInput v-if="held.has(key)" v-model="rows[key].more" :aria-label="word('placeOf', { name })" dir="ltr" class="code" />
      <UiInput v-else v-model="rows[key].place" :aria-label="word('placeOf', { name })" dir="ltr" class="code" />
    </template>
    <template #cell-as="{ row: { key, name } }">
      <span v-if="held.has(key)" class="must">{{ word('asJson') }}</span>
      <div v-else class="as">
        <UiSelect v-model="rows[key].as" :aria-label="word('readAsOf', { name })" :options="READ_AS.map((value) => ({ value, label: word(`as.${value.replace(':', '_') || 'plain'}`) }))" />
        <UiTextArea v-if="rows[key].as === 'one_of'" v-model="rows[key].words" :rows="3" :aria-label="word('wordsOf', { name })" :placeholder="word('wordsLike')" dir="ltr" class="code" />
      </div>
    </template>
  </DataTable>
</template>

<style scoped>
.must { display: block; font-size: var(--type-0); color: var(--text-muted); }
.as { display: grid; gap: var(--space-2); min-inline-size: 180px; }
.code { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--type-1); min-inline-size: 180px; }
</style>
