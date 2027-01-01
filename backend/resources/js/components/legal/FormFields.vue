<script setup>
/*
 * The fields of a form, drawn from the list `lib/formFields.js` describes, in the order a person thinks of them.
 *
 * What decides comes first and is in sight. Where a form asks for more than a few things, the run of boxes at its end
 * that nobody has to fill waits behind one line that names them, open wherever one of them holds something but what it
 * always begins with (`start`, which that line says) or was not taken. The line says apart which of them hold an answer already. A field says `rest: true` to wait there in any case and `rest: false` to stay in sight; `rest: 'held'` is one whose answer (its `start`) is known and named there, and it opens nothing.
 *
 * `at: [column, line]` lays a field where there is room for three beside each other; below that width they follow each other as they are written.
 */
import { computed, nextTick, ref, useId, watch } from 'vue';
import FileField from './FileField.vue';
import PickField from './PickField.vue';
import PickSeveral from './PickSeveral.vue';
import RowsField from './RowsField.vue';
import TwoLanguages from './TwoLanguages.vue';
import ChoiceCards from '../ui/ChoiceCards.vue';
import CodeInput from '../ui/CodeInput.vue';
import MoneyInput from '../ui/MoneyInput.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiIcon from '../UiIcon.vue';
import UiSelect from '../UiSelect.vue';
import UiTextArea from '../UiTextArea.vue';
import { inSightAndRest, isFilled, shownFields } from '../../lib/formFields.js';
import { isolateFigures } from '../figureText.js';
import { formatDate, formatList } from '../../lib/format.js';
import { leadTo } from '../../composables/useNeeded.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    fields: { type: Array, required: true },
    /** Why a box was not taken, by its key. */
    errors: { type: Object, default: () => ({}) },
});
/** The values by key, from `openWith()`. */
const values = defineModel({ type: Object, required: true });

const { t, locale } = useI18n();
const id = useId();

const shown = computed(() => shownFields(props.fields, values.value).filter(({ type }) => type !== 'kept'));
const parts = computed(() => {
    const { inSight, rest } = inSightAndRest(shown.value);

    return [{ key: 'sight', fields: inSight }, ...(rest.length > 0 ? [{ key: 'rest', fields: rest }] : [])];
});
const restOf = () => parts.value[1]?.fields ?? [];
/** Opened by what is held in it or was not taken, and by the reader. Nothing but the reader closes it. */
const isUsual = (field) => field.start !== undefined && field.start !== null && String(values.value[field.key]) === String(field.start);
const heldAtFirst = new Set(restOf().filter((field) => isFilled(field, values.value) && (!isUsual(field) || field.rest === 'held')).map(({ key }) => key));
const isOpen = ref(restOf().some(({ key, rest }) => heldAtFirst.has(key) && rest !== 'held'));
watch(() => restOf().some((field) => props.errors[field.key]), (isWrong) => { if (isWrong) isOpen.value = true; });
/** Refused, the hand is led to the first box that says why: in a long form it may stand far over the button that was pressed. */
const root = ref(null);
watch(() => Object.keys(props.errors), async (now, then) => {
    if (now.length === 0 || now.every((key) => then.includes(key))) return;
    await nextTick();
    const first = root.value?.querySelector('[aria-invalid="true"], .field__error, .fields__error');
    const box = first?.matches('[aria-invalid="true"]') ? first : (first?.closest('.field') ?? first?.previousElementSibling)?.querySelector('input, textarea, select, button');
    leadTo(box);
});
/** A box that begins with an answer says it beside its name, so that nobody has to open the rest to know it. */
const beginsWith = (field) => {
    if (!isUsual(field)) return null;
    if (field.type === 'date') return formatDate(field.start, locale.value);
    if (['number', 'text'].includes(field.type)) return String(field.start);
    const options = field.type === 'yes_no' ? yesNo.value : optionsOf(field);

    return options?.find(({ value }) => String(value) === String(field.start))?.label ?? null;
};
const listed = (key, fields) => (fields.length === 0 ? [] : [isolateFigures(t(`legal.form.${key}`, { names: formatList(fields.map((field) => { const name = field.label.replace(/[?؟]$/u, ''); return beginsWith(field) ? `${name} (${beginsWith(field)})` : name; }), locale.value) }))]);
/** What is there already comes first, and then what may be added to it. */
const named = (fields) => { const isHeld = (field) => heldAtFirst.has(field.key); return [...listed('held', fields.filter(isHeld)), ...listed('rest', fields.filter((field) => !isHeld(field)))].join(' '); };
const yesNo = computed(() => [{ value: 'yes', label: t('app.yes') }, { value: 'no', label: t('app.no') }]);

const WIDE = ['long', 'both', 'bothLong', 'several', 'words', 'pick', 'file'];
const optionsOf = ({ options }) => (typeof options === 'function' ? options(values.value) : options);
/** A list whose own first line is for none or for all shows that line, and no word that asks to choose. */
const hasNone = (field) => field.type === 'choice' && (optionsOf(field) ?? []).some(({ value }) => value === '' || value === null);
/** More than this is a list to choose from, not one to tick through. */
const TICKED = 12;
/** A card that says more than this about itself is wide enough to be read. */
const SHORT = 48;
const isTicked = (field) => field.type === 'several' && optionsOf(field).length <= TICKED;
/** These are not one box, so what is wrong with them is said beneath the whole. */
const isGroup = (field) => ['both', 'bothLong', 'rows'].includes(field.type) || Boolean(field.cards) || isTicked(field);
/** What a filled box comes to, where its field can say it (`reads`), and what to know before it is filled. */
const hintOf = (field) => (field.reads && isFilled(field, values.value) ? field.reads(values.value[field.key]) : null) ?? field.hint;
const idOf = (field) => `${id}-${field.key}`;

/** What stood in a box when the form was opened. One that was filled and says something else now is not saved yet, and is marked. */
const before = JSON.parse(JSON.stringify(values.value, (key, held) => (typeof File !== 'undefined' && held instanceof File ? null : held)));
const isChanged = (field) => isFilled(field, before) && JSON.stringify(before[field.key]) !== JSON.stringify(values.value[field.key]);

function tick(field, value, on) {
    const held = values.value[field.key];
    values.value[field.key] = on ? [...held, value] : held.filter((one) => one !== value);
}
</script>

<template>
  <div ref="root">
    <component :is="part.key === 'rest' ? 'details' : 'div'" v-for="part in parts" :key="part.key" :class="`fields__${part.key}`" :open="part.key === 'rest' ? isOpen || null : null" @toggle="part.key === 'rest' && $event.target === $event.currentTarget ? isOpen = $event.target.open : null">
      <summary v-if="part.key === 'rest'">{{ named(part.fields) }}</summary>
      <div class="fields">
      <template v-for="field in part.fields" :key="field.key">
        <TwoLanguages
          v-if="field.type === 'both' || field.type === 'bothLong'"
          v-model:english="values[field.key]"
          v-model:arabic="values[`${field.key}_ar`]"
          class="fields__wide"
          :label="field.label"
          :hint="field.hint"
          :long="field.type === 'bothLong'"
          :required="field.required ?? false"
          :wrong="Boolean(errors[field.key])"
        />
        <RowsField
          v-else-if="field.type === 'rows'"
          v-model="values[field.key]"
          class="fields__wide"
          :label="field.label"
          :hint="field.hint"
          :required="Boolean(field.required)"
          :of="field.of"
          :add="field.add"
          :starts-empty="Boolean(field.startsEmpty)"
        />
        <ChoiceCards v-else-if="field.cards" v-model="values[field.key]" class="fields__wide" :class="{ 'fields__cards': optionsOf(field).some(({ body }) => body?.length > SHORT) }" :legend="field.label" :required="Boolean(field.required)" :options="optionsOf(field)" />
        <fieldset v-else-if="isTicked(field)" class="fields__wide several">
          <legend class="t-label several__label">{{ field.label }} <span v-if="field.required" aria-hidden="true" class="several__required">*</span></legend>
          <div class="several__all">
            <label v-for="option in optionsOf(field)" :key="option.value" class="several__one">
              <input type="checkbox" :checked="values[field.key].includes(option.value)" @change="tick(field, option.value, $event.target.checked)" />
              <bdi>{{ option.label }}</bdi>
            </label>
          </div>
          <p v-if="field.hint" class="t-body-sm several__hint">{{ field.hint }}</p>
        </fieldset>
        <UiField
          v-else
          :class="{ fields__wide: field.wide || WIDE.includes(field.type), fields__laid: field.at }"
          :style="field.at ? { '--column': field.at[0], '--line': field.at[1] } : null"
          :label="field.label"
          :hint="hintOf(field)"
          :error="errors[field.key]"
          :for-id="idOf(field)"
          :required="Boolean(field.required)"
          :changed="isChanged(field)"
        >
          <UiTextArea v-if="field.type === 'long' || (field.type === 'secret' && field.lines)" :id="idOf(field)" v-model="values[field.key]" :autocomplete="field.type === 'secret' ? 'off' : null" :spellcheck="field.type === 'secret' ? 'false' : null" />
          <UiInput v-else-if="field.type === 'secret'" :id="idOf(field)" v-model="values[field.key]" type="password" autocomplete="new-password" spellcheck="false" dir="ltr" :invalid="Boolean(errors[field.key])" />
          <PickSeveral
            v-else-if="field.type === 'several' || field.type === 'words'"
            :id="idOf(field)"
            v-model="values[field.key]"
            :options="optionsOf(field)"
            :free="field.type === 'words'"
          />
          <FileField v-else-if="field.type === 'file'" :id="idOf(field)" v-model="values[field.key]" :accept="field.accept" />
          <PickField v-else-if="field.type === 'pick'" :id="idOf(field)" v-model="values[field.key]" :search="field.search" :known="field.options" />
          <UiSelect
            v-else-if="field.type === 'choice' || field.type === 'yes_no'"
            :invalid="Boolean(errors[field.key])"
            :id="idOf(field)"
            v-model="values[field.key]"
            :options="field.type === 'yes_no' ? yesNo : optionsOf(field)"
            :placeholder="field.placeholder ?? (hasNone(field) ? null : t('legal.frame.choose'))"
          />
          <MoneyInput v-else-if="field.type === 'money'" :id="idOf(field)" v-model="values[field.key]" v-model:currency="values[field.currency]" :says="`${field.label}: ${t('legal.frame.currency')}`" :invalid="Boolean(errors[field.key])" />
          <div v-else-if="field.type === 'share' || field.type === 'percent'" class="share">
            <UiInput :id="idOf(field)" v-model="values[field.key]" inputmode="decimal" numeric :invalid="Boolean(errors[field.key])" />
            <span class="share__sign" aria-hidden="true">%</span>
          </div>
          <CodeInput v-else-if="field.type === 'code' && field.oneTime" :id="idOf(field)" v-model="values[field.key]" :invalid="Boolean(errors[field.key])" />
          <template v-else>
            <UiInput
              :id="idOf(field)"
              v-model="values[field.key]"
              :type="{ date: 'date', password: 'password', moment: 'datetime-local' }[field.type] ?? 'text'"
              :inputmode="{ number: 'decimal', code: 'numeric' }[field.type] ?? null"
              :autocomplete="field.autocomplete ?? { password: 'current-password' }[field.type] ?? null"
              :numeric="['number', 'code'].includes(field.type)"
              :placeholder="field.placeholder"
              :dir="field.type === 'text' ? 'auto' : null"
              :list="field.options ? `${idOf(field)}-known` : null"
            />
            <datalist v-if="field.options" :id="`${idOf(field)}-known`">
              <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label === option.value ? null : option.label }}</option>
            </datalist>
          </template>
        </UiField>
        <p v-if="errors[field.key] && isGroup(field)" class="t-body-sm fields__wide fields__error" role="alert"><UiIcon name="alert" :size="15" class="fields__sign" /><span>{{ errors[field.key] }}</span></p>
      </template>
      </div>
    </component>
  </div>
</template>

<style scoped>
.fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
    gap: var(--space-4);
}
.fields__rest { min-width: 0; margin-block-start: var(--space-4); }
.fields__rest > summary { min-height: 44px; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.fields__rest > summary:hover { color: var(--text); }
.fields__rest > .fields { padding-block-start: var(--space-3); }
.fields__wide { grid-column: 1 / -1; }
/* Fields that ask the same of several things stand as a table where there is room, and one thing after the other where there is none. */
@media (min-width: 800px) { .fields__laid { grid-area: var(--line) / var(--column); } }
.fields__error { display: flex; align-items: flex-start; gap: var(--space-2); margin: calc(-1 * var(--space-3)) 0 0; padding-inline: var(--space-1); color: var(--danger-text); }
.fields__sign { flex: none; block-size: 1lh; }
.share { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); }
.share__sign { color: var(--text-3); }
.several { margin: 0; padding: 0; border: 0; min-width: 0; }
.several__label { padding: 0 var(--space-1); color: var(--text-2); }
.several__required { color: var(--critical); }
.several__all {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr));
    gap: 0 var(--space-4);
    margin-block-start: var(--space-1);
}
.several__one { display: flex; align-items: center; gap: var(--space-2); min-height: 44px; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.fields__cards { --card: 17rem; }
.several__hint { margin: var(--space-1) 0 0; color: var(--text-3); }
</style>
