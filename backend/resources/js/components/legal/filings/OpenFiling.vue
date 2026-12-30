<script setup>
/*
 * Opening a filing: what is owed, who takes it, from which books and on which form.
 *
 * Each choice narrows the next, and one that leaves nothing to choose is not asked for.
 */
import { computed, reactive, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { filings as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { inLocale } from '../../../lib/bilingual.js';
import { versionName } from '../../../lib/filings.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { bookKey, OWN_BOOKS } from '../../../lib/legalEntities.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** `filing-options` of the entity. */
    options: { type: Object, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();
const chosen = reactive({ obligation: '', authority: '', book: '', form: '', from: '', to: '' });

const named = (row, key = 'title') => inLocale(row, key, locale.value);
const find = (rows, id) => rows.find((row) => String(row.id) === String(id)) ?? null;
const only = (rows) => (rows.length === 1 ? String(rows[0].id) : '');

/** What is owed and has not been opened for every one of the books. */
const owed = computed(() => props.options.obligations.filter(({ filings }) => filings.length < Math.max(1, props.options.books.length)));
const duty = computed(() => find(owed.value, chosen.obligation));
const authorities = computed(() => duty.value?.authorities ?? []);
const books = computed(() => props.options.books
    .filter(({ id }) => !(duty.value?.filings ?? []).some((filing) => filing.company_id === id))
    .map((row) => ({ ...row, id: bookKey(row.id) })));
const forms = computed(() => find(authorities.value, chosen.authority)?.forms ?? []);

const asOptions = (rows, label) => rows.map((row) => ({ value: String(row.id), label: label(row) }));
const duties = computed(() => asOptions(owed.value, (row) => [
    [named(row), named(row, 'period') ?? named(row, 'jurisdiction')].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
    row.due_on && `(${t('legal.filing.open.due', { date: formatDate(row.due_on, locale.value) })})`,
].filter(Boolean).join(' ')));

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    Object.assign(chosen, { obligation: only(owed.value), authority: '', book: '', form: '', from: '', to: '' });
}, { immediate: true });
watch(duty, () => Object.assign(chosen, { authority: only(authorities.value), book: only(books.value), from: '', to: '' }), { immediate: true });
watch(forms, () => { chosen.form = only(forms.value); }, { immediate: true });

/** Why there is nothing to open, where there is not. */
const nothing = computed(() => {
    if (props.options.books.length > 0) return owed.value.length === 0 ? t('legal.filing.open.nothing') : null;
    const names = props.options.books_not_shown;

    if (names.length > 0) return t('legal.filing.open.chooseBooks', { names: formatList(names, locale.value) });

    return t(props.options.books_closed > 0 ? 'legal.frame.closedBooks' : 'legal.filing.open.noBooks');
});

const needsDays = computed(() => duty.value !== null && !duty.value.period_from);
const ready = computed(() => Boolean(chosen.obligation && chosen.authority && chosen.book && (!needsDays.value || (chosen.from && chosen.to))));
const made = ref(null);

async function send() {
    const done = await run(async () => {
        made.value = await api.open({
            legal_obligation_id: Number(chosen.obligation),
            authority_id: Number(chosen.authority),
            company_id: chosen.book === OWN_BOOKS ? null : Number(chosen.book),
            ...(chosen.form ? { form_definition_id: Number(chosen.form) } : {}),
            ...(needsDays.value ? { period_from: chosen.from, period_to: chosen.to } : {}),
        });
    });
    if (done) emit('done', made.value.data);
}
</script>

<template>
  <ActDialog :open="open" :title="t('legal.filing.open.title')" :action="t('legal.filing.open.action')" :missing="!ready" :busy="busy" :refusals="refusals" @close="emit('close')" @done="send">
    <p v-if="nothing" class="note">{{ nothing }}</p>
    <UiField v-else :label="t('legal.filing.open.duty')" for-id="filing-duty" required>
      <UiSelect id="filing-duty" v-model="chosen.obligation" :options="duties" :placeholder="t('legal.frame.choose')" />
    </UiField>
    <UiField v-if="authorities.length > 1" :label="t('legal.filing.authority')" for-id="filing-authority" required>
      <UiSelect id="filing-authority" v-model="chosen.authority" :options="asOptions(authorities, (row) => named(row, 'name'))" :placeholder="t('legal.frame.choose')" />
    </UiField>
    <p v-else-if="duty && authorities.length === 0" class="note">{{ t('legal.filing.open.noAuthority') }}</p>
    <UiField v-if="books.length > 1" :label="t('legal.filing.open.books')" for-id="filing-books" required>
      <UiSelect id="filing-books" v-model="chosen.book" :options="asOptions(books, (row) => named(row, 'name'))" :placeholder="t('legal.frame.choose')" />
    </UiField>
    <UiField v-if="forms.length > 1" :label="t('legal.filing.form')" for-id="filing-form" required>
      <UiSelect id="filing-form" v-model="chosen.form" :options="asOptions(forms, (row) => versionName(row, { t, locale }))" :placeholder="t('legal.filing.open.noForm')" />
    </UiField>
    <div v-if="needsDays" class="days">
      <UiField :label="t('legal.filing.open.from')" for-id="filing-from" required><UiInput id="filing-from" v-model="chosen.from" type="date" /></UiField>
      <UiField :label="t('legal.filing.open.to')" for-id="filing-to" required><UiInput id="filing-to" v-model="chosen.to" type="date" /></UiField>
    </div>
    <p v-if="duty && authorities.length > 0 && forms.length === 0" class="note">{{ t('legal.filing.open.noFormYet') }}</p>
  </ActDialog>
</template>

<style scoped>
.days { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: var(--space-3); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
