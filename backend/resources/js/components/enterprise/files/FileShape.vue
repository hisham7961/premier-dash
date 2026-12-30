<script setup>
/*
 * What the columns of a table mean, told by whoever brought it. What a line is comes first; then each column stands with what
 * is written in it on one side of a thread and what it means on the other, and where it is a word the words are explained at that
 * place. What no column says follows. Beside it stands what is still open and how many columns are read, over the act. Nothing
 * of the file is looked through before that.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import FactList from '../../legal/FactList.vue';
import FormAndEffect from '../../layout/FormAndEffect.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiIcon from '../../UiIcon.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { fieldOf, meaningsOf, openShape, wordsIn, writeShape } from '../../../lib/enterprise/fileShape.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** The kinds of table there are, as the list of files names them. */
    kinds: { type: Array, required: true },
    busy: { type: Boolean, default: false },
    /** Why the last press was refused. */
    refusals: { type: Array, default: () => [] },
});
const emit = defineEmits(['look', 'confirm', 'let-go', 'back']);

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
/** Columns whose words have to be explained: `[{ meaning, field, words }]`. */
const explainedIn = (column) => (form.means[column] ?? []).map((meaning) => ({ meaning, field: fieldOf(kind.value, meaning) }))
    .filter(({ field }) => field?.type === 'one_of').map((one) => ({ ...one, words: wordsIn(column, table.value, form.words[one.meaning]) }));
/** What a line has to say, or may say once for all, and no column says. */
const constant = computed(() => kind.value.fields.filter(({ key, type, is_required: needed }) => !key.includes('.') && type === 'one_of' && !taken.value.has(key) && (needed || kind.value.needs.includes(key) || form.always[key] !== undefined)));

const explain = (meaning, said, is) => { form.words[meaning] = { ...form.words[meaning], [said]: is }; if (is === '') delete form.words[meaning][said]; };
const wordOptions = (field) => field.words.map((one) => ({ value: one.key, label: named(one) }));
const choices = (list, among) => list.filter(({ key }) => !among?.length || among.includes(key)).map((one) => ({ value: one.key, label: named(one) }));

/** What stands beside the form: how many of the columns that may be read have a meaning, and what is still to be said. */
const mayBeRead = computed(() => table.value.headings.filter((column) => !isNever(column)));
const used = computed(() => mayBeRead.value.filter((column) => (form.means[column] ?? []).length > 0).length);
const count = (value) => formatNumber(value, { locale: locale.value });
const usedSaid = computed(() => isolateFigures(word('used', { n: count(used.value), all: count(mayBeRead.value.length) })));
const said = (one) => isolateFigures(inLanguage(locale.value, one.text, one.text_ar));
/** What is still to be said, and before all of it what a line is. */
const open = computed(() => (props.file.kind === null ? [word('kind')] : kind.value === null ? [] : props.file.shape.open.map(said)));
const noticed = computed(() => props.file.findings.filter(({ code }) => code !== 'shape_needed'));
const isAsked = computed(() => props.file.findings.some(({ code }) => ['shape_needed', 'headings_changed'].includes(code)));
const facts = computed(() => {
    const { source, format, looked } = props.file;
    const its = (key) => t(`enterprise.files.file.${key}`);

    return [
        { key: 'about', label: its('about'), value: source?.name }, { key: 'format', label: its('format'), value: format && named(format) },
        { key: 'brought', label: its('brought'), value: looked && inOneLine([looked.by, formatDateTime(looked.at, locale.value)], locale.value), sentence: true },
    ];
});

const mayAgain = computed(() => !props.busy && /^[1-9]\d{0,3}$/.test(line.value));
const readFrom = () => { if (mayAgain.value) emit('look', { ...(props.file.kind ? { kind: props.file.kind.key } : {}), headings_at: Number(line.value) }); };
const isUnnamed = ref(false);
watch(name, () => { isUnnamed.value = false; });

async function confirm() {
    if (kind.value === null || props.busy) return;
    if (name.value.trim() === '') { isUnnamed.value = true; await nextTick(); globalThis.document?.getElementById?.('shape-name')?.focus?.(); return; }
    const asked = [...new Set([...form.asked, ...kind.value.asks])];
    emit('confirm', { name: name.value, kind: props.file.kind.key, shape: writeShape(kind.value, found.value, { ...form, asked }) });
}
</script>

<template>
  <FormAndEffect :label="word('title')" :effect-label="open.length > 0 ? word('missing') : named(file.state)" @send="confirm">
    <Sheet :title="word('title')" :notes="[word('note')]">
      <SheetPart><div class="first">
        <UiField :label="word('kind')" for-id="shape-kind">
          <UiSelect id="shape-kind" :model-value="file.kind?.key ?? ''" :disabled="busy" :placeholder="word('choose')" :options="kinds.map((one) => ({ value: one.key, label: named(one) }))" @update:model-value="emit('look', { kind: $event })" />
        </UiField>
        <div class="line">
          <UiField :label="word('headingsAt')" for-id="shape-line"><UiInput id="shape-line" v-model="line" inputmode="numeric" numeric @keydown.enter.prevent="readFrom" /></UiField>
          <UiButton :disabled="!mayAgain" @click="readFrom">{{ word('again') }}</UiButton>
        </div>
      </div></SheetPart>

      <!-- What stands in the table helps to say what a line of it is. -->
      <SheetPart v-if="file.kind === null" :title="word('columns')">
        <ul class="stands"><li v-for="column in table.headings" :key="column" class="column__what"><strong><bdi>{{ column }}</bdi></strong><span class="column__stands"><bdi v-for="one in samples(column)" :key="one">{{ one }}</bdi></span></li></ul>
      </SheetPart>
      <ResourceState v-else :resource="about">
        <template v-if="kind !== null && table !== null">
          <SheetPart :title="word('columns')">
            <ul class="columns">
              <li v-for="(column, at) in table.headings" :key="column" class="column" :class="isNever(column) ? 'is-never' : (form.means[column] ?? []).length > 0 ? 'is-read' : 'is-unused'">
                <div class="column__what">
                  <strong :id="`column-${at}`"><bdi>{{ column }}</bdi></strong>
                  <span class="column__stands"><bdi v-for="one in samples(column)" :key="one">{{ one }}</bdi></span>
                </div>
                <i class="column__thread" aria-hidden="true" />
                <p v-if="isNever(column)" class="column__never">{{ word('never') }}</p>
                <div v-else class="column__means">
                  <div class="column__all"><UiSelect v-for="(meaning, place) in chosenOf(column)" :key="place" :aria-labelledby="`column-${at}`" :model-value="meaning" :options="[{ value: '', label: word('nothing') }, ...meanings]" @update:model-value="mean(column, place, $event)" /></div>
                  <button v-if="(form.means[column] ?? []).length > 0 && !adding.has(column)" type="button" class="column__more" :aria-label="`${word('another')}: ${column}`" :title="word('another')" @click="adding.add(column)"><UiIcon name="plus" :size="18" /></button>
                </div>
                <fieldset v-for="{ meaning, field, words } in explainedIn(column)" :key="meaning" class="words">
                  <legend>{{ word('words', { column }) }}</legend>
                  <label v-for="one in words" :key="one" class="words__one"><bdi>{{ one }}</bdi><UiSelect :model-value="form.words[meaning]?.[one] ?? ''" :options="[{ value: '', label: word('others') }, ...wordOptions(field)]" @update:model-value="explain(meaning, one, $event)" /></label>
                  <label class="words__one">{{ word('others') }}<UiSelect :model-value="form.others[meaning] ?? ''" :options="[{ value: '', label: word('leaveOut') }, ...wordOptions(field)]" @update:model-value="form.others[meaning] = $event" /></label>
                </fieldset>
              </li>
            </ul>
          </SheetPart>
          <SheetPart beside :title="word('always')">
            <UiField v-for="field in constant" :key="field.key" :label="named(field)" :for-id="`always-${field.key}`"><UiSelect :id="`always-${field.key}`" v-model="form.always[field.key]" :placeholder="word('choose')" :options="wordOptions(field)" /></UiField>
            <UiField :label="word('days')" for-id="shape-days"><UiSelect id="shape-days" v-model="form.days" :placeholder="word('choose')" :options="choices(kind.days, file.shape.days)" /></UiField>
            <UiField :label="word('amounts')" for-id="shape-amounts"><UiSelect id="shape-amounts" v-model="form.amounts" :placeholder="word('choose')" :options="choices(kind.amounts, file.shape.amounts)" /></UiField>
            <UiField :label="word('currency')" for-id="shape-currency"><UiInput id="shape-currency" v-model="form.currency" /></UiField>
          </SheetPart>
          <SheetPart>
            <UiField :label="word('name')" :hint="word('nameHint')" :error="isUnnamed ? word('unnamed') : null" for-id="shape-name" required><UiInput id="shape-name" v-model="name" /></UiField>
          </SheetPart>
        </template>
      </ResourceState>
    </Sheet>

    <template #summary>{{ open.length > 0 ? count(open.length) : usedSaid }}</template>
    <template #effect>
      <div class="effect">
        <ul v-if="open.length > 0" class="open"><li v-for="one in open" :key="one">{{ one }}</li></ul>
        <div v-if="kind !== null" class="used"><p>{{ usedSaid }}</p><DotCount :count="used" :of="mayBeRead.length" hue="teal" :lines="3" /></div>
        <ul v-if="noticed.length > 0" class="noticed"><li v-for="one in noticed" :key="one.code + one.text">{{ said(one) }}</li></ul>
        <FactList :facts="facts" />
        <div v-if="refusals.length > 0" class="wrong" role="alert"><p v-for="one in refusals" :key="one">{{ one }}</p></div>
        <div class="until">
          <p v-if="file.kept_until">{{ isolateFigures(t('enterprise.files.file.keptUntil', { when: formatDateTime(file.kept_until, locale) })) }}</p>
          <UiButton v-if="!isAsked" size="sm" @click="emit('back')">{{ t('app.cancel') }}</UiButton>
          <UiButton v-else-if="file.may.includes('let_go')" size="sm" :disabled="busy" @click="emit('let-go')">{{ t('enterprise.files.file.letGo') }}</UiButton>
        </div>
      </div>
    </template>
    <template #acts>
      <UiButton variant="primary" :loading="busy" :disabled="kind === null" @click="confirm">{{ word('confirm') }}</UiButton>
    </template>
  </FormAndEffect>
</template>

<style scoped>
.first { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: var(--space-4) var(--space-5); align-items: end; }
.line { display: flex; align-items: end; gap: var(--space-2); }
.line > :first-child { flex: 1; }
.columns { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.column { display: grid; grid-template-columns: minmax(0, 1fr) minmax(48px, .5fr) minmax(0, 1.2fr); gap: var(--space-3) var(--space-3); align-items: center; }
/* Before it is known what a line is: the columns as they stand. */
.stands { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.column__what { min-inline-size: 0; }
.column__what strong { display: block; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.column__stands { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.column__stands bdi { max-inline-size: 24ch; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
/* What a column says runs over to its meaning; where it has none the thread hangs loose, and what is never read is cut off. */
.column__thread { position: relative; block-size: 12px; }
.column__thread::before { content: ''; position: absolute; inset-block-start: 4px; inset-inline: 6px; border-block-start: 3px dashed var(--border-control); }
.column__thread::after { content: ''; position: absolute; inset-block-start: 0; inset-inline-end: 0; box-sizing: border-box; inline-size: 12px; block-size: 12px; border: 3px solid var(--border-control); border-radius: var(--corner-pill); }
.is-read .column__thread::before { border-block-start: 4px solid var(--teal-hue); }
.is-read .column__thread::after { background: var(--teal-hue); border-color: var(--teal-hue); }
.is-never .column__thread::before { inset-inline-end: 50%; border-block-start: 3px solid var(--coral-hue); }
.is-never .column__thread::after { inset-inline-end: calc(50% - 2px); inline-size: 4px; block-size: 14px; border: 0; background: var(--coral-hue); }
.column__means { display: grid; grid-template-columns: minmax(0, 1fr) 40px; gap: var(--space-2); align-items: center; }
.column__all { display: grid; gap: var(--space-2); }
.column__more { display: grid; place-items: center; inline-size: 40px; block-size: 40px; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.column__more:hover { background: var(--up); color: var(--text); }
.column__never { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.words { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: var(--space-2) var(--space-5); margin: 0; padding: var(--space-1) 0 0 var(--space-4); padding-inline: var(--space-4) 0; border: 0; border-inline-start: 4px solid var(--teal-hue); }
.words legend { float: inline-start; grid-column: 1 / -1; inline-size: 100%; margin-block-end: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); }
.words__one { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: var(--space-2); align-items: center; font-size: var(--type-1); overflow-wrap: anywhere; }
.effect { display: grid; gap: var(--space-5); }
.effect p { margin: 0; }
.open { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.open li { position: relative; padding-inline-start: var(--space-6); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.open li::before { content: ''; position: absolute; inset-block-start: 2px; inset-inline-start: 0; box-sizing: border-box; inline-size: 16px; block-size: 16px; border: 3px dashed var(--amber-hue); border-radius: var(--corner-pill); }
.used { display: grid; gap: var(--space-2); font-size: var(--type-1); }
.noticed { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.wrong { padding-inline-start: var(--space-3); border-inline-start: 4px solid var(--coral-hue); font-size: var(--type-2); line-height: var(--leading-body); }
.until { display: grid; gap: var(--space-3); justify-items: start; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 640px) { .column { grid-template-columns: minmax(0, 1fr); } .column__thread { inline-size: 40%; } }
</style>
