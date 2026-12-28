<script setup>
/*
 * What the columns of a table mean, told by whoever brought it. The server says what it takes each for; the person
 * corrects it, sees the first lines beside it, and confirms. Nothing of the file is looked through before that.
 */
import { computed, reactive, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { fieldOf, meaningsOf, openShape, wordsIn, writeShape } from '../../../lib/enterprise/fileShape.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** The kinds of table there are, as the list of files names them. */
    kinds: { type: Array, required: true },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['look', 'confirm']);

const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.shape.${key}`, more);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);

const about = useEnterpriseResource((ask) => ask(`/files/kinds/${props.file.kind.key}`), { ready: () => props.file.kind !== null, also: () => props.file.kind?.key });
const kind = computed(() => about.data.value?.data ?? null);
const table = computed(() => props.file.table);
const found = computed(() => ({ headings: table.value.headings, ...props.file.shape.proposal, headings_at: props.file.shape.headings_at }));

const form = reactive({ means: {}, words: {}, others: {}, always: {}, asked: [], days: null, amounts: null, currency: '', zone: null });
const name = ref('');
const line = ref('');
/** Columns for which another meaning is being added. */
const adding = ref(new Set());

// A new answer of the server is a new proposal: what was typed over the old one was about another table.
watch([kind, () => props.file], () => {
    if (kind.value === null) return;
    Object.assign(form, openShape(kind.value, props.file.shape.proposal));
    name.value = props.file.shape.used?.name ?? name.value;
    line.value = props.file.shape.headings_at === null ? '' : String(props.file.shape.headings_at);
    adding.value = new Set();
}, { immediate: true });

const meanings = computed(() => meaningsOf(kind.value).map(({ value, of, side, field }) => ({
    value,
    label: value === 'key' ? word(kind.value.parts.length > 0 ? 'numberOfAll' : 'number') : side ? word(side, { name: named(field) }) : of ? `${named(of)}: ${named(field).split(': ').at(-1)}` : named(field),
})));
const isNever = (column) => props.file.shape.left_out.includes(column);
const samples = (column) => { const at = table.value.headings.indexOf(column); return [...new Set(table.value.rows.map((row) => row[at]).filter(Boolean))].slice(0, 3); };
const chosenOf = (column) => { const means = form.means[column] ?? []; return means.length === 0 || adding.value.has(column) ? [...means, ''] : means; };

function mean(column, at, meaning) {
    const means = [...(form.means[column] ?? [])];
    if (meaning === '' || meaning === null) means.splice(at, 1); else means[at] = meaning;
    form.means[column] = [...new Set(means)];
    adding.value.delete(column);
}

const taken = computed(() => new Set(Object.values(form.means).flat().map((one) => one.split(':')[0])));
/** Columns whose words have to be explained: `[{ column, meaning, field, words }]`. */
const explained = computed(() => Object.entries(form.means).flatMap(([column, means]) => means.map((meaning) => ({ column, meaning, field: fieldOf(kind.value, meaning) }))
    .filter(({ field }) => field?.type === 'one_of').map((one) => ({ ...one, words: wordsIn(column, table.value, form.words[one.meaning]) }))));
/** What a line has to say, or may say once for all, and no column says. */
const constant = computed(() => kind.value.fields.filter(({ key, type, is_required: needed }) => !key.includes('.') && type === 'one_of' && !taken.value.has(key) && (needed || kind.value.needs.includes(key) || form.always[key] !== undefined)));

const explain = (meaning, said, is) => { form.words[meaning] = { ...form.words[meaning], [said]: is }; if (is === '') delete form.words[meaning][said]; };
const wordOptions = (field) => field.words.map((one) => ({ value: one.key, label: named(one) }));
const choices = (list, among) => list.filter(({ key }) => !among?.length || among.includes(key)).map((one) => ({ value: one.key, label: named(one) }));

function confirm() {
    const asked = [...new Set([...form.asked, ...kind.value.asks])];
    emit('confirm', { name: name.value, kind: props.file.kind.key, shape: writeShape(kind.value, found.value, { ...form, asked }) });
}
</script>

<template>
  <PageSection :title="word('title')" :subtitle="word('note')" framed>
    <div class="shape">
      <div class="fields">
        <UiField :label="word('kind')" for-id="shape-kind">
          <UiSelect id="shape-kind" :model-value="file.kind?.key ?? ''" :disabled="busy" :placeholder="word('choose')" :options="kinds.map((one) => ({ value: one.key, label: named(one) }))" @update:model-value="emit('look', { kind: $event })" />
        </UiField>
        <form class="line" @submit.prevent="emit('look', { ...(file.kind ? { kind: file.kind.key } : {}), headings_at: Number(line) })">
          <UiField :label="word('headingsAt')" for-id="shape-line"><UiInput id="shape-line" v-model="line" inputmode="numeric" numeric /></UiField>
          <UiButton type="submit" :disabled="busy || !/^[1-9]\d{0,3}$/.test(line)">{{ word('again') }}</UiButton>
        </form>
      </div>

      <ResourceState v-if="file.kind !== null" :resource="about">
        <template v-if="kind !== null && table !== null">
          <AlertBanner v-if="file.shape.open.length > 0" tone="info" :title="word('missing')"><ul class="open"><li v-for="one in file.shape.open" :key="one.code + one.about">{{ inLanguage(locale, one.text, one.text_ar) }}</li></ul></AlertBanner>

          <ul class="columns" :aria-label="word('title')">
            <li v-for="(column, at) in table.headings" :key="column" class="column">
              <div class="column__what">
                <strong :id="`column-${at}`"><bdi>{{ column }}</bdi></strong>
                <span class="column__stands"><bdi v-for="said in samples(column)" :key="said">{{ said }}</bdi></span>
              </div>
              <p v-if="isNever(column)" class="t-body-sm quiet">{{ word('never') }}</p>
              <div v-else class="column__means">
                <UiSelect v-for="(meaning, place) in chosenOf(column)" :key="place" :aria-labelledby="`column-${at}`" :model-value="meaning" :options="[{ value: '', label: word('nothing') }, ...meanings]" @update:model-value="mean(column, place, $event)" />
                <UiButton v-if="(form.means[column] ?? []).length > 0 && !adding.has(column)" size="sm" variant="ghost" :aria-label="`${word('another')}: ${column}`" @click="adding.add(column)">{{ word('another') }}</UiButton>
              </div>
            </li>
          </ul>

          <fieldset v-for="{ column, meaning, field, words } in explained" :key="meaning + column" class="words">
            <legend>{{ word('words', { column }) }}</legend>
            <label v-for="said in words" :key="said" class="words__one"><bdi>{{ said }}</bdi><UiSelect :model-value="form.words[meaning]?.[said] ?? ''" :options="[{ value: '', label: word('others') }, ...wordOptions(field)]" @update:model-value="explain(meaning, said, $event)" /></label>
            <label class="words__one">{{ word('others') }}<UiSelect :model-value="form.others[meaning] ?? ''" :options="[{ value: '', label: word('leaveOut') }, ...wordOptions(field)]" @update:model-value="form.others[meaning] = $event" /></label>
          </fieldset>

          <div class="fields">
            <UiField v-for="field in constant" :key="field.key" :label="`${named(field)}: ${word('always')}`" :for-id="`always-${field.key}`"><UiSelect :id="`always-${field.key}`" v-model="form.always[field.key]" :placeholder="word('choose')" :options="wordOptions(field)" /></UiField>
            <UiField :label="word('days')" for-id="shape-days"><UiSelect id="shape-days" v-model="form.days" :placeholder="word('choose')" :options="choices(kind.days, file.shape.days)" /></UiField>
            <UiField :label="word('amounts')" for-id="shape-amounts"><UiSelect id="shape-amounts" v-model="form.amounts" :placeholder="word('choose')" :options="choices(kind.amounts, file.shape.amounts)" /></UiField>
            <UiField :label="word('currency')" for-id="shape-currency"><UiInput id="shape-currency" v-model="form.currency" /></UiField>
            <UiField :label="word('name')" :hint="word('nameHint')" for-id="shape-name" required><UiInput id="shape-name" v-model="name" /></UiField>
          </div>
          <UiButton variant="primary" :loading="busy" :disabled="name.trim() === ''" @click="confirm">{{ word('confirm') }}</UiButton>
        </template>
      </ResourceState>
    </div>
  </PageSection>
</template>

<style scoped>
.shape { display: grid; gap: var(--space-4); padding: var(--space-4); }
.fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: var(--space-4); align-items: start; }
.line { display: flex; align-items: end; gap: var(--space-2); }
.line > :first-child { flex: 1; }
.open { margin: 0; padding-inline-start: var(--space-4); }
.columns { list-style: none; margin: 0; padding: 0; border-block: 1px solid var(--border); }
.column { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-2) var(--space-4); align-items: center; padding: var(--space-3) 0; }
.column + .column { border-block-start: 1px solid var(--border); }
.column__what { min-inline-size: 0; }
.column__what strong { display: block; font-size: var(--type-1); overflow-wrap: anywhere; }
.column__stands { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.column__stands bdi { max-inline-size: 24ch; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.column__means { display: grid; gap: var(--space-2); justify-items: start; }
.column__means > :deep(*:not(button)) { inline-size: 100%; }
.quiet { margin: 0; color: var(--text-muted); }
.words { margin: 0; padding: var(--space-3) 0 0; border: 0; border-block-start: 1px solid var(--border); display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-2) var(--space-4); }
.words legend { font-size: var(--type-1); font-weight: 500; float: inline-start; inline-size: 100%; margin-block-end: var(--space-1); }
.words__one { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: var(--space-2); align-items: center; font-size: var(--type-1); overflow-wrap: anywhere; }
@media (max-width: 640px) { .column { grid-template-columns: minmax(0, 1fr); } }
</style>
