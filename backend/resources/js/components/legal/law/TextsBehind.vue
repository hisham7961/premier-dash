<script setup>
/*
 * Where a rule says it is written: each accepted text with the passage, how far it was checked and
 * whether it has changed since. A rule of a real place cannot be approved with nothing here.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import NothingYet from '../NothingYet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { legalRules as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { daysToSettle, toCompare } from '../../../lib/legalLaw.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    sheet: { type: Object, required: true },
    mayKeep: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const choices = useChoices();
const of = computed(() => [props.sheet.pack.id, props.sheet.rule.id, props.sheet.version.id]);

/** Whether somebody held it beside the original. One nobody has cannot carry a rule into force. */
const checked = (source) => {
    if (source.verification_state !== 'human_verified') return { text: said(source.verification, locale.value), tone: 'danger' };

    return source.compared_on
        ? t(`legal.source.comparedThen${source.compared_with ? '' : 'Itself'}`, { what: asWritten(source.compared_with ?? ''), date: formatDate(source.compared_on, locale.value) })
        : said(source.verification, locale.value);
};

/** The words a model said it took the rule from, under the text they stand in. */
const copied = (source) => (props.sheet.stands_on?.source_version_id === source.version_id ? props.sheet.stands_on : null);
const taken = (source) => (copied(source) ? [toCompare(copied(source), { t, locale: locale.value }), ...daysToSettle(copied(source), locale.value), t('legal.drafting.took')] : []);

const rows = computed(() => props.sheet.trust.sources.map((source) => ({
    key: source.version_id,
    name: inLocale(source, 'name', locale.value),
    to: source.undecided_change_id
        ? { name: 'legal.change', params: { change: source.undecided_change_id } }
        : { name: 'legal.source', params: { source: source.id } },
    about: [
        inOneLine([asWritten(source.version_label), source.article && asWritten(source.article)], locale.value),
        checked(source),
        source.last_read_at ? t('legal.place.readOn', { date: formatDate(source.last_read_at, locale.value) }) : t('legal.law.neverRead'),
        source.undecided_change_id && { text: t('legal.law.textChanged'), tone: 'danger' },
        ...taken(source),
    ].filter(Boolean),
    quote: copied(source)?.passage,
    ...(source.is_stale ? { state: said(source.health, locale.value), tone: 'warning' } : {}),
    source,
})));

const doing = ref(null);
const form = computed(() => {
    const { act, row } = doing.value ?? {};

    return act && {
        cite: () => ({
            title: t('legal.law.cite'),
            action: t('legal.law.cite'),
            fields: [
                choices.acceptedText({ hint: t('legal.law.citeHint'), required: true }),
                { key: 'article_note', type: 'text', wide: true, label: t('legal.law.passage'), hint: t('legal.law.passageHint') },
            ],
            send: (body) => api.cite(...of.value, body),
        }),
        uncite: () => ({ title: t('legal.law.unciteOf', { name: asWritten(row.name) }), action: t('legal.place.remove'), danger: true, send: () => api.uncite(...of.value, row.key) }),
    }[act]();
});
defineExpose({ cite: () => { doing.value = { act: 'cite' }; } });
</script>

<template>
  <SheetPart beside :title="t('legal.law.whereItSays')">
    <template v-if="mayKeep" #acts><UiButton size="sm" @click="doing = { act: 'cite' }">{{ t('legal.law.cite') }}</UiButton></template>
    <p v-if="rows.length === 0 || sheet.trust.is_stale || sheet.trust.has_undecided_change || rows.some(({ source }) => source.verification.code !== sheet.trust.verification.code)" class="checked" :class="{ 'is-watched': sheet.trust.is_stale || sheet.trust.has_undecided_change }">{{ said(sheet.trust.verification, locale) }}</p>
    <RowList v-if="rows.length > 0" :rows="rows" bare>
      <template v-if="mayKeep" #acts="{ row }"><UiButton variant="ghost" size="sm" :aria-label="t('legal.law.unciteOf', { name: row.name })" @click="doing = { act: 'uncite', row }">{{ t('legal.place.remove') }}</UiButton></template>
    </RowList>
    <NothingYet v-else :text="t(sheet.pack.test_only ? 'legal.law.inventedCitesNothing' : 'legal.law.citesNothing')" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </SheetPart>
</template>

<style scoped>
.checked { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.checked.is-watched { font-weight: var(--weight-name); color: var(--watch); }
</style>
