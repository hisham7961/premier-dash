<script setup>
/*
 * What the filing says, field by field, in the order its form gives them.
 *
 * A field nobody has settled says why where its value would be. Once the filing was handed in the
 * values are the ones that were, and what the books say now stands beside any that differs.
 */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { filings as api } from '../../../api/endpoints.js';
import { useFilingActs } from '../../../composables/useFilingActs.js';
import { inLocale } from '../../../lib/bilingual.js';
import { answered, bySection, nextOf } from '../../../lib/filings.js';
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
const sections = computed(() => bySection(props.one.lines ?? [], (line) => said(line, 'section')));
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
        action: t('app.save'),
        body: t(forms.length > 0 ? 'legal.filing.lines.chooseFormBody' : 'legal.filing.lines.noForms'),
        fields: [{
            key: 'form', type: 'choice', label: t('legal.filing.form'), wide: true, placeholder: t('legal.filing.noForm'),
            options: forms.map((form) => ({ value: form.id, label: t('legal.filing.formVersion', { form: said(form, 'title'), version: form.version }) })),
        }],
        held: { form: props.one.form_definition_id },
        send: ({ form }) => api.chooseForm(props.one.id, form ? Number(form) : null),
    };
}
</script>

<template>
  <PageSection :title="t('legal.filing.lines.title')" :subtitle="one.lines && t(filed ? 'legal.filing.lines.asFiled' : one.form_definition_id ? 'legal.filing.lines.asNow' : 'legal.filing.lines.withoutForm')">
    <template v-if="one.may.change" #actions>
      <UiButton variant="ghost" size="sm" :loading="dialog.opening.value === 'form'" @click="dialog.ask(chooseForm, 'form')">{{ t('legal.filing.lines.chooseForm') }}</UiButton>
      <UiButton v-if="answered(one).length > 0 && nextOf(one) !== 'fill'" variant="secondary" size="sm" @click="dialog.ask(acts.fill)">{{ t('legal.filing.lines.fill') }}</UiButton>
    </template>

    <NothingYet v-if="one.lines === null" :text="one.withheld[locale] ?? one.withheld.en" />
    <table v-else class="lines">
      <caption class="sr-only">{{ t('legal.filing.lines.title') }}</caption>
      <thead class="sr-only"><tr><th scope="col">{{ t('legal.filing.lines.field') }}</th><th scope="col">{{ t('legal.filing.lines.value') }}</th></tr></thead>
      <tbody v-for="(section, at) in sections" :key="at">
        <tr v-if="section.title"><th colspan="2" scope="rowgroup" class="lines__section"><bdi>{{ section.title }}</bdi></th></tr>
        <tr v-for="line in section.lines" :key="line.key">
          <th scope="row">
            <div class="lines__field">
              <span class="lines__key"><bdi>{{ line.key }}</bdi></span>
              <span class="lines__label">{{ isolateFigures(said(line, 'label')) }}</span>
              <span v-if="said(line, 'basis')" class="lines__note">{{ isolateFigures(said(line, 'basis')) }}</span>
            </div>
          </th>
          <td class="lines__value">
            <bdi v-if="line.state === 'filled'" :class="{ num: line.type === 'money' || line.type === 'number' }">{{ shown(line.type, line) }}</bdi>
            <template v-else>
              <span class="lines__open" :class="{ 'lines__open--must': line.required }">{{ said(line, 'state_label') }}</span>
              <span class="lines__note">{{ isolateFigures(said(line, 'why')) }}</span>
            </template>
            <span v-if="line.differs_from" class="lines__beside">{{ beside(line) }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </PageSection>
</template>

<style scoped>
.lines {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    font-size: 14px;
    line-height: 1.7;
}
.lines th { font-weight: 400; text-align: start; }
.lines td { text-align: end; }
.lines th, .lines td { padding: 10px 16px; vertical-align: top; }
.lines tbody + tbody tr:first-child > *, .lines tr + tr > * { border-block-start: 1px solid var(--border); }
.lines .lines__section { padding-block: 14px 8px; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.lines .lines__section bdi { display: inline-block; }
.lines__field { display: grid; grid-template-columns: 4.5rem minmax(0, 1fr); gap: 0 12px; }
.lines__key { font-size: 12.5px; line-height: 1.9; color: var(--text-muted); overflow-wrap: anywhere; }
.lines__label { color: var(--text); }
.lines__field .lines__note { grid-column: 2; }
.lines__note { display: block; font-size: 12.5px; line-height: 1.65; color: var(--text-muted); }
.lines__value { width: 42%; color: var(--text); overflow-wrap: anywhere; }
.lines__value > bdi { font-weight: 600; }
.lines__value > .num { white-space: nowrap; }
.lines__open { display: block; color: var(--text-muted); }
.lines__open--must { font-weight: 600; color: var(--warning-text); }
.lines__beside { display: block; font-size: 12.5px; line-height: 1.65; color: var(--warning-text); }
@media (max-width: 640px) {
    .lines__field { grid-template-columns: minmax(0, 1fr); }
    .lines__field .lines__note { grid-column: 1; }
    .lines th, .lines td { padding-inline: 12px; }
    .lines__value { width: auto; max-width: 48vw; }
}
</style>
