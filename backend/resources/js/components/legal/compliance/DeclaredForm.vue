<script setup>
/*
 * A form whose fields the server declares, for everything the compliance pages record.
 *
 * The server checks what was entered and says what is wrong in sentences. The ones about a field of
 * this form are printed beside it and the rest above the buttons, so no rule is kept a second time
 * here.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import DeclaredField from './DeclaredField.vue';
import ResourceState from '../../ResourceState.vue';
import { loadChoices, optionsFor } from './choices.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';
import { besideFields, formPayload, formValues, leftEmpty, said } from '../../../lib/compliance.js';
import { formatList } from '../../../lib/format.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    entity: { type: Number, default: null },
    /**
     * `{ key, type, label, label_ar?, help?, help_ar?, required?, wide?, options?, when?, permission? }`.
     * `when(values)` leaves a field out until another one asks for it. `permission` leaves it out for
     * somebody whose answer would be refused.
     */
    fields: { type: Array, required: true },
    /** What an entry's `fields` say, or `{ key, value }` lines of the same shape. */
    held: { type: Array, default: () => [] },
    /** What to do with the payload; a promise. Its answer goes out with `saved`. */
    save: { type: Function, required: true },
    saveLabel: { type: String, default: null },
    note: { type: String, default: null },
    danger: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'saved']);

const { t, locale } = useI18n();
const { busy, refusals, error, run, forget } = useAct();
const auth = useAuthStore();

const body = ref(null);
const values = reactive({});
/** Required fields that were empty when somebody pressed save, by key. */
const empty = ref([]);

const lists = useResource((signal) => loadChoices(props.entity, props.fields, signal));

watch(() => props.open, (open) => {
    if (!open) return;

    for (const key of Object.keys(values)) delete values[key];
    Object.assign(values, formValues(props.fields.filter((field) => !field.permission || auth.can(field.permission)), props.held));
    forget();
    empty.value = [];
    lists.load();
}, { immediate: true });

const drawn = computed(() => props.fields
    .filter((field) => Object.hasOwn(values, field.key) && (!field.when || field.when(values)))
    .map((field) => ({ ...field, label: said(field, locale.value), help: said(field, locale.value, 'help') || null })));

const WIDE = new Set(['note', 'words', 'choices', 'records', 'documents', 'places', 'jurisdictions', 'steps', 'file']);
const beside = computed(() => besideFields(error.value, drawn.value.map((field) => field.key), locale.value));
const errorOf = (key) => beside.value[key] ?? (empty.value.includes(key) ? t('legal.compliance.form.needed') : null);
const rest = computed(() => refusals.value.filter((sentence) => !Object.values(beside.value).includes(sentence)));

/** What an entry can be saved without and is then called incomplete: said once, above the fields. */
const completes = computed(() => drawn.value.filter((field) => field.completes && !field.required).map((field) => field.label));

async function submit() {
    forget();
    empty.value = leftEmpty(drawn.value, values);

    let answer = null;
    const done = empty.value.length === 0
        && await run(async () => { answer = await props.save(formPayload(drawn.value, values)); });

    if (done) {
        emit('saved', answer);
        emit('close');
    } else {
        await nextTick();
        body.value?.querySelector?.('[aria-invalid="true"]')?.scrollIntoView({ block: 'center' });
    }
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="title"
    :action="saveLabel ?? t('app.save')"
    :body="note"
    :size="fields.length > 5 ? 'lg' : 'md'"
    :danger="danger"
    :disabled="lists.state.value !== 'ready'"
    :busy="busy"
    :refusals="rest"
    @close="$emit('close')"
    @done="submit"
  >
    <ResourceState v-if="fields.length > 0" :resource="lists">
      <p v-if="completes.length > 0" class="completes">{{ t('legal.compliance.form.completes', { fields: formatList(completes, locale) }) }}</p>
      <div ref="body" class="declared">
        <DeclaredField
          v-for="field in drawn"
          :key="field.key"
          v-model="values[field.key]"
          :class="{ declared__wide: field.wide || WIDE.has(field.type) }"
          :field="field"
          :options="optionsFor(field, lists.data.value, locale)"
          :error="errorOf(field.key)"
        />
      </div>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.completes { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.declared { display: grid; gap: var(--space-4) var(--space-4); }
.declared__wide { grid-column: 1 / -1; }
@media (min-width: 700px) { .declared { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; } }
</style>
