<script setup>
/*
 * Lines of one's own, each in the reader's language, and the other language behind a press: duties and goals.
 *
 * Neither language is filled in from the other. Where a line was changed and its other language was not, that is
 * said beside it, because both are shown to somebody.
 */
import { ref, useId } from 'vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';
import UiIcon from '../../UiIcon.vue';

const props = defineProps({
    legend: { type: String, required: true },
    hint: { type: String, default: null },
    /** What one line is called: "Duty". */
    one: { type: String, required: true },
    add: { type: String, required: true },
    /** For goals: what can be measured, `[{ value, label }]`. */
    measures: { type: Array, default: null },
});
/** `[{ en, ar }]`, a goal with `measure` and `target` beside. */
const lines = defineModel({ type: Array, required: true });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.lines.${key}`, values);
const id = useId();
const own = locale.value === 'ar' ? 'ar' : 'en';
const other = own === 'ar' ? 'en' : 'ar';
const begun = JSON.parse(JSON.stringify(lines.value));
const open = ref([]);

/** A line that only the other language has is shown in it, and is written in one's own beside it. */
const shows = (line, at) => open.value.includes(at) || (Boolean(line[other]) && !line[own]);
const isBehind = (line) => Boolean(line[other]) && begun.some((before) => before[other] === line[other] && before[own] !== line[own]);
const opens = (line) => word(isBehind(line) ? 'behindOpen' : line[other] ? `open_${other}` : `add_${other}`);
const change = (at, said) => { lines.value = lines.value.map((line, n) => (n === at ? { ...line, ...said } : line)); };
const orNone = (said) => (said === '' ? null : said);

function drop(at) {
    lines.value = lines.value.filter((_, n) => n !== at);
    open.value = open.value.filter((n) => n !== at).map((n) => (n > at ? n - 1 : n));
}
const addOne = () => { lines.value = [...lines.value, { en: null, ar: null, ...(props.measures ? { measure: null, target: null } : {}) }]; };
</script>

<template>
  <fieldset class="lines">
    <legend>{{ legend }}</legend>
    <p v-if="hint" class="lines__hint">{{ hint }}</p>
    <ol>
      <li v-for="(line, at) in lines" :key="at" class="lines__one">
        <div class="lines__row">
          <UiInput :id="`${id}-${at}`" :model-value="line[own] ?? ''" dir="auto" :aria-label="`${one} ${at + 1}`" @update:model-value="(said) => change(at, { [own]: orNone(said) })" />
          <button type="button" class="lines__drop" :aria-label="t('legal.form.remove', { name: `${one} ${at + 1}` })" @click="drop(at)"><UiIcon name="close" :size="14" /></button>
        </div>
        <div v-if="measures" class="lines__measure">
          <UiField :label="word('measure')" :for-id="`${id}-${at}-m`"><UiSelect :id="`${id}-${at}-m`" :model-value="line.measure ?? ''" :options="measures" :placeholder="word('noMeasure')" @update:model-value="(said) => change(at, { measure: orNone(said), ...(said === '' ? { target: null } : {}) })" /></UiField>
          <UiField v-if="line.measure" :label="word('target')" :for-id="`${id}-${at}-t`"><UiInput :id="`${id}-${at}-t`" :model-value="line.target ?? ''" inputmode="decimal" numeric @update:model-value="(said) => change(at, { target: orNone(said) })" /></UiField>
        </div>
        <UiField v-if="shows(line, at)" :label="word(`in_${other}`)" :for-id="`${id}-${at}-o`" :hint="isBehind(line) ? word('behind') : null">
          <UiInput :id="`${id}-${at}-o`" :model-value="line[other] ?? ''" :dir="other === 'ar' ? 'rtl' : 'ltr'" @update:model-value="(said) => change(at, { [other]: orNone(said) })" />
        </UiField>
        <button v-else type="button" class="lines__other" :aria-label="`${opens(line)}: ${one} ${at + 1}`" @click="open = [...open, at]">{{ opens(line) }}</button>
      </li>
    </ol>
    <UiButton size="sm" @click="addOne">{{ add }}</UiButton>
  </fieldset>
</template>

<style scoped>
.lines { margin: 0; padding: 0; border: 0; min-width: 0; }
.lines + .lines { margin-block-start: var(--space-5); }
legend { padding: 0; font-weight: 500; }
.lines__hint { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
ol { list-style: none; margin: var(--space-2) 0 var(--space-3); padding: 0; display: grid; gap: var(--space-3); }
.lines__one { display: grid; gap: var(--space-2); min-width: 0; }
.lines__row { display: grid; grid-template-columns: minmax(0, 1fr) 40px; gap: var(--space-2); align-items: center; }
.lines__drop { width: 40px; height: 40px; border: 0; border-radius: var(--radius-sm); background: none; color: var(--text-muted); font-size: var(--type-4); line-height: var(--leading-tight); cursor: pointer; }
.lines__drop:hover { background: var(--surface-sunken); color: var(--text); }
.lines__measure { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: var(--space-2); }
.lines__other { justify-self: start; min-height: 32px; padding: 0; border: 0; background: none; color: var(--brand-ink); font: inherit; font-size: var(--type-1); cursor: pointer; }
.lines__other:hover { text-decoration: underline; }
</style>
