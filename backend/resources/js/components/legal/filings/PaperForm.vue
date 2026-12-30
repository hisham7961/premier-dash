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
     * `{ title, about?, action, said, body?, fields, paper: { label, needed?(values) }, without?, send(body, paper, without) }`,
     * or null while nothing is asked. `paper` in `send` is the id of the document, or null.
     * `without` is `{ label, when(values) }`: what has to be said in as many words where no paper is
     * named and `when` says that nothing else stands for one. `send` is told whether it was.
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
const conceded = ref(false);
/** A paper that was added and then not used, because what it was for was refused. */
let added = null;

watch(() => props.spec, async (spec) => {
    if (spec === null) return;
    forget();
    [values.value, chosen.value, file.value, known.value, conceded.value, added] = [openWith(spec.fields), '', null, [], false, null];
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
const bare = computed(() => chosen.value === '' && file.value === null && (props.spec?.without?.when(values.value) ?? false));

async function send() {
    const { spec } = props;
    const done = await run(async () => {
        let paper = asked.value && chosen.value !== '' ? Number(chosen.value) : null;

        if (asked.value && file.value !== null) {
            added ??= (await api.addPaper(props.entity, file.value, names.value)).data.id;
            paper = added;
        }

        await spec.send(sendable(spec.fields, values.value), paper, bare.value && conceded.value);
    });
    if (!done) return;
    useUiStore().toast(spec.said, 'success');
    emit('done');
}
</script>

<template>
  <ActDialog :open="spec !== null" :title="spec?.title ?? ''" :about="spec?.about" :action="spec?.action ?? ''" :body="spec?.body" :missing="(needed && !has) || (bare && !conceded)" :busy="busy" :refusals="refusals" @close="emit('close')" @done="send">
    <template v-if="spec">
      <FormFields v-if="spec.fields.length > 0" v-model="values" :fields="spec.fields" />
      <template v-if="asked">
        <UiField v-if="papers.length > 0 && file === null" :label="spec.paper.label" for-id="filing-paper">
          <UiSelect id="filing-paper" v-model="chosen" :options="papers" :placeholder="t(mayAdd ? 'legal.filing.paper.noneOrAdd' : 'legal.filing.paper.noneChosen')" />
        </UiField>
        <div v-if="mayAdd && chosen === ''" class="paper">
          <p v-if="papers.length === 0 || file !== null" class="paper__label">{{ spec.paper.label }}</p>
          <FileChoice v-model:file="file" :required="needed" />
          <FormFields v-if="file" v-model="names" :fields="NAMED" />
        </div>
        <p v-else-if="!mayAdd && papers.length === 0" class="paper__note">{{ t('legal.filing.paper.mayNotAdd') }}</p>
      </template>
      <label v-if="bare" class="paper__without"><input v-model="conceded" type="checkbox" /><span>{{ spec.without.label }}</span></label>
    </template>
  </ActDialog>
</template>

<style scoped>
.paper { display: grid; gap: var(--space-2); }
.paper__label { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.paper__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.paper__without { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); cursor: pointer; }
.paper__without input { width: 16px; height: 16px; margin-block-start: var(--space-1); accent-color: var(--brand-600); }
</style>
