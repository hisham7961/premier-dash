<script setup>
/*
 * A form that can carry the authority's own paper: one already on the entity's file, or one added
 * now. What is added goes on the entity's file like any other document, and stays there.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import FileChoice from '../FileChoice.vue';
import FormFields from '../FormFields.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { filings as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { inLocale } from '../../../lib/bilingual.js';
import { openWith, sendable } from '../../../lib/formFields.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /**
     * `{ title, action, said, body?, fields, paper: { label, needed?(values) }, send(body, paper) }`,
     * or null while nothing is asked. `paper` in `send` is the id of the document, or null.
     */
    spec: { type: Object, default: null },
    entity: { type: Number, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();
const mayAdd = computed(() => useAuthStore().can('legal.manage_documents'));

const values = ref({});
const known = shallowRef([]);
const chosen = ref('');
const file = ref(null);
const names = ref({ title: '', title_ar: '' });
/** A paper that was added and then not used, because what it was for was refused. */
let added = null;

watch(() => props.spec, async (spec) => {
    if (spec === null) return;
    forget();
    [values.value, chosen.value, file.value, known.value, added] = [openWith(spec.fields), '', null, [], null];
    // Without the list one can still be added, or none named.
    try {
        known.value = (await api.papers(props.entity)).data.filter((row) => row.title && !row.withheld);
    } catch { /* nothing to choose from */ }
});
watch(file, (picked) => {
    added = null;
    const name = picked?.name.replace(/\.[^.]+$/, '') ?? '';
    names.value = { title: name, title_ar: name };
});

const papers = computed(() => known.value.map((row) => ({ value: String(row.id), label: inLocale(row, 'title', locale.value) })));
const NAMED = computed(() => [{ key: 'title', type: 'both', label: t('legal.filing.paper.called'), required: true }]);
const has = computed(() => chosen.value !== '' || (file.value !== null && names.value.title.trim() !== '' && names.value.title_ar.trim() !== ''));
const needed = computed(() => props.spec?.paper.needed?.(values.value) ?? false);
const asked = computed(() => props.spec?.paper.asked?.(values.value) ?? true);

async function send() {
    const { spec } = props;
    const done = await run(async () => {
        let paper = asked.value && chosen.value !== '' ? Number(chosen.value) : null;

        if (asked.value && file.value !== null) {
            added ??= (await api.addPaper(props.entity, file.value, names.value)).data.id;
            paper = added;
        }

        await spec.send(sendable(spec.fields, values.value), paper);
    });
    if (!done) return;
    useUiStore().toast(spec.said, 'success');
    emit('done');
}
</script>

<template>
  <ActDialog :open="spec !== null" :title="spec?.title ?? ''" :action="spec?.action ?? ''" :body="spec?.body" :disabled="needed && !has" :busy="busy" :refusals="refusals" @close="emit('close')" @done="send">
    <template v-if="spec">
      <FormFields v-if="spec.fields.length > 0" v-model="values" :fields="spec.fields" />
      <template v-if="asked">
        <UiField v-if="papers.length > 0 && file === null" :label="spec.paper.label" for-id="filing-paper">
          <UiSelect id="filing-paper" v-model="chosen" :options="papers" :placeholder="t(mayAdd ? 'legal.filing.paper.noneOrAdd' : 'legal.filing.paper.noneChosen')" />
        </UiField>
        <div v-if="mayAdd && chosen === ''" class="paper">
          <p v-if="papers.length === 0 || file !== null" class="paper__label">{{ spec.paper.label }}</p>
          <FileChoice v-model:file="file" />
          <FormFields v-if="file" v-model="names" :fields="NAMED" />
        </div>
        <p v-else-if="!mayAdd && papers.length === 0" class="paper__note">{{ t('legal.filing.paper.mayNotAdd') }}</p>
      </template>
    </template>
  </ActDialog>
</template>

<style scoped>
.paper { display: grid; gap: 8px; }
.paper__label { margin: 0; font-size: 13px; font-weight: 500; color: var(--text-muted); }
.paper__note { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
