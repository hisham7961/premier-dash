<script setup>
/*
 * Making a document of a filing. A format written in a taxonomy asks which one, and offers only
 * the versions of this authority that are approved for use here. A layout of the authority's own is
 * offered where one is approved for this form and period, and says itself what kind of file it is.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { filings as api, taxonomies } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { inLocale } from '../../../lib/bilingual.js';
import { filingName, formatName, versionName } from '../../../lib/filings.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    one: { type: Object, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const { busy, refusals, run, forget } = useAct();
/** What stands in the list of formats for the authority's own layout. */
const LAYOUT = 'layout';

const format = ref('pdf');
const taxonomy = ref('');
const layout = ref('');
const known = ref(null);

// One that was made up says so with its name.
const layouts = computed(() => (props.one.may.layouts ?? []).map((row) => ({
    value: String(row.id),
    label: t('legal.filing.documents.inLayout', { layout: inLocale(row, 'title', locale.value), format: formatName(row.format) }),
})));
const formats = computed(() => [
    ...['pdf', 'xlsx', 'csv', 'xml', 'json', 'xbrl', 'ixbrl']
        .filter((key) => props.one.may.formats.includes(key))
        .map((key) => ({ value: key, label: formatName(key) })),
    ...(layouts.value.length > 0 ? [{ value: LAYOUT, label: t('legal.filing.documents.ownLayout') }] : []),
]);
const inLayout = computed(() => format.value === LAYOUT);
const inTaxonomy = computed(() => props.one.may.taxonomy_formats.includes(format.value));
const versions = computed(() => (known.value ?? [])
    .filter((row) => row.status === 'approved' && row.effective_from <= props.one.period_to && (row.effective_to === null || row.effective_to >= props.one.period_to))
    .map((row) => ({ value: String(row.id), label: versionName(row, { t, locale: locale.value }) })));

watch(() => props.open, (open) => {
    if (!open) return;
    forget();
    [format.value, taxonomy.value, layout.value] = ['pdf', '', layouts.value.length === 1 ? layouts.value[0].value : ''];
});
watch(inTaxonomy, async (asked) => {
    if (!asked || known.value !== null) return;
    if (!await run(async () => { known.value = (await taxonomies.list(props.one.authority_id)).data; })) return;
    if (versions.value.length === 1) taxonomy.value = versions.value[0].value;
});

async function make() {
    const body = inLayout.value
        ? { layout_id: Number(layout.value) }
        : { format: format.value, ...(inTaxonomy.value ? { taxonomy_id: Number(taxonomy.value) } : {}) };
    if (!await run(() => api.make(props.one.id, body))) return;
    useUiStore().toast(t('legal.filing.documents.said'), 'success');
    emit('done');
}
</script>

<template>
  <ActDialog :open="open" :title="t('legal.filing.documents.make')" :about="filingName(one, locale)" :action="t('legal.filing.documents.make')" :body="t(inLayout ? 'legal.filing.documents.inLayoutBody' : 'legal.filing.documents.makeBody')" :missing="(inTaxonomy && !taxonomy) || (inLayout && !layout)" :disabled="inTaxonomy && versions.length === 0" :busy="busy" :refusals="refusals" @close="emit('close')" @done="make">
    <UiField :label="t('legal.filing.documents.format')" for-id="filing-format"><UiSelect id="filing-format" v-model="format" :options="formats" /></UiField>
    <template v-if="inTaxonomy && known !== null">
      <UiField v-if="versions.length > 0" :label="t('legal.filing.documents.taxonomy')" for-id="filing-taxonomy" required>
        <UiSelect id="filing-taxonomy" v-model="taxonomy" :options="versions" :placeholder="t('legal.frame.choose')" />
      </UiField>
      <p v-else class="note">{{ t('legal.filing.documents.noTaxonomy') }}</p>
    </template>
    <UiField v-if="inLayout" :label="t('legal.filing.documents.layout')" for-id="filing-layout" required>
      <UiSelect id="filing-layout" v-model="layout" :options="layouts" :placeholder="t('legal.frame.choose')" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
