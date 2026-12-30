<script setup>
/*
 * What the filing says, field by field, in the order its form gives them.
 *
 * A field nobody has settled says why where its value would be. Once the filing was handed in the
 * values are the ones that were, and what the books say now stands beside any that differs.
 */
import { computed } from 'vue';
import FormSheet from './FormSheet.vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { filings as api } from '../../../api/endpoints.js';
import { useFilingActs } from '../../../composables/useFilingActs.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { answered, filingName, nextOf, versionName } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const acts = useFilingActs(() => props.one);

const said = (row, key) => inLocale(row, key, locale.value);
/** Which days it is of, where they are not the filing's own, and how it was reached. */
const noteOf = (line) => [said(line, 'days') && t('legal.filing.lines.of', { days: said(line, 'days') }), said(line, 'basis')].filter(Boolean).join(' ');
const lines = computed(() => (props.one.lines ?? []).map((line) => ({ ...line, label: said(line, 'label'), section: said(line, 'section'), note: noteOf(line) })));
const filed = computed(() => props.one.lines_are === 'as_filed');

/** Every decimal the server sent: a filing is copied from here, digit by digit. */
const amount = (value) => formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value });
function shown(type, { value, currency }) {
    if (value === null || value === undefined) return null;
    if (type === 'money') return figure(amount(value), currency);
    if (type === 'number') return figure(amount(value));

    return type === 'date' ? formatDate(value, locale.value) : value;
}
const beside = (line) => t(filed.value ? 'legal.filing.lines.nowSays' : 'legal.filing.lines.documentSays', {
    value: shown(line.type, line.differs_from) ?? t('legal.filing.lines.nothing'),
});

/* ── Which form it is on ───────────────────────────────────────────────────────────────── */

async function chooseForm() {
    const { data } = await api.options(props.one.legal_entity_id);
    const forms = data.obligations.find(({ id }) => id === props.one.legal_obligation_id)
        ?.authorities.find(({ id }) => id === props.one.authority_id)?.forms ?? [];

    return {
        title: t('legal.filing.lines.chooseForm'),
        about: filingName(props.one, locale.value),
        action: t('app.save'),
        body: t(forms.length > 0 ? 'legal.filing.lines.chooseFormBody' : 'legal.filing.lines.noForms'),
        fields: [{
            key: 'form', type: 'choice', label: t('legal.filing.form'), wide: true, placeholder: t('legal.filing.noForm'),
            options: forms.map((form) => ({ value: form.id, label: versionName(form, { t, locale: locale.value }) })),
        }],
        held: { form: props.one.form_definition_id },
        send: ({ form }) => api.chooseForm(props.one.id, form ? Number(form) : null),
    };
}
</script>

<template>
  <Sheet :title="t('legal.filing.lines.title')" :notes="[one.lines && t(filed ? 'legal.filing.lines.asFiled' : one.form_definition_id ? 'legal.filing.lines.asNow' : 'legal.filing.lines.withoutForm')].filter(Boolean)">
    <template v-if="one.may.change" #acts>
      <UiButton variant="ghost" size="sm" :loading="dialog.opening.value === 'form'" @click="dialog.ask(chooseForm, 'form')">{{ t('legal.filing.lines.chooseForm') }}</UiButton>
      <UiButton v-if="answered(one).length > 0 && nextOf(one) !== 'fill'" variant="secondary" size="sm" @click="dialog.ask(acts.fill)">{{ t('legal.filing.lines.fill') }}</UiButton>
    </template>

    <SheetPart v-if="one.lines === null"><NothingYet :text="saidIn(one.withheld, locale)" /></SheetPart>
    <FormSheet v-else :lines="lines" :caption="t('legal.filing.lines.title')" :heads="[t('legal.filing.lines.field'), t('legal.filing.lines.value')]">
      <template #value="{ line }">
        <bdi v-if="line.state === 'filled'" class="filled" :class="{ num: line.type === 'money' || line.type === 'number' }">{{ shown(line.type, line) }}</bdi>
        <template v-else>
          <span class="open" :class="{ 'open--must': line.required }">{{ said(line, 'state_label') }}</span>
          <span v-if="line.state !== 'unanswered' || line.explains" class="note">{{ isolateFigures(said(line, 'why')) }}</span>
        </template>
        <span v-if="line.differs_from" class="beside">{{ beside(line) }}</span>
      </template>
    </FormSheet>
  </Sheet>
</template>

<style scoped>
.filled { font-size: var(--type-3); font-weight: var(--weight-figure); }
.filled.num { white-space: nowrap; }
.open { display: block; color: var(--text-2); }
.open--must { font-weight: var(--weight-name); color: var(--watch); }
.note, .beside { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.beside { color: var(--watch); }
</style>
