<script setup>
/*
 * Choosing what a statement rests on.
 *
 * For a paper the words it rests on are chosen from what was read off it, or typed exactly as they
 * stand there: the server looks for them in the paper and says when they are not in it.
 */
import { computed, ref, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ResourceState from '../../ResourceState.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { inLanguage, titleOf } from '../../../lib/legalWords.js';
import { legal as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';
import { inOneLine } from '../../../lib/bilingual.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** What may be cited here, as `useResource()` holds it. */
    sources: { type: Object, required: true },
    entity: { type: Number, required: true },
});
const emit = defineEmits(['close', 'chosen']);

const { t, locale } = useI18n();
const id = useId();

const kind = ref('document');
const document = ref('');
const rule = ref('');
const quote = ref('');

const offered = computed(() => props.sources.data.value?.data ?? { letter: false, case: false, documents: [], rules: [] });
/** One of a kind here, so naming the kind names the source. */
const ONE_OF_A_KIND = ['letter', 'case'];
const kinds = computed(() => ['document', 'letter', 'case', 'rule'].filter((one) => !ONE_OF_A_KIND.includes(one) || offered.value[one])
    .map((one) => ({ value: one, label: t(`legal.letter.reply.source.${one}`) })));
const papers = computed(() => offered.value.documents.map((row) => ({ value: row.id, label: titleOf(row, locale.value) ?? t('legal.document.nameWithheld') })));
const rules = computed(() => offered.value.rules.map((row) => ({ value: row.rule_version_id, label: inOneLine([inLanguage(locale.value, row.title, row.title_ar), row.version], locale.value) })));

/** What was read off the paper chosen, as passages to quote. */
const paper = useResource((signal) => api.document(props.entity, Number(document.value), signal));
const passages = computed(() => {
    const { values = [], clauses = [] } = paper.data.value?.data ?? {};
    const quotes = [...values, ...clauses].map((row) => row.quote).filter(Boolean);

    return [...new Set(quotes)].map((words) => ({ value: words, label: words }));
});

watch(() => props.open, (open) => {
    if (!open) return;
    kind.value = 'document';
    document.value = '';
    rule.value = '';
    quote.value = '';
    paper.clear();
});
watch(document, (chosen) => {
    quote.value = '';
    paper.clear();
    if (chosen) paper.load();
});

const ready = computed(() => ({ document: document.value !== '', rule: rule.value !== '' })[kind.value] ?? true);

function use() {
    if (ONE_OF_A_KIND.includes(kind.value)) return emit('chosen', { kind: kind.value });

    const from = kind.value === 'rule'
        ? offered.value.rules.find((row) => row.rule_version_id === Number(rule.value))
        : offered.value.documents.find((row) => row.id === Number(document.value));
    const named = { title: from.title, title_ar: from.title_ar, version: from.version };

    return emit('chosen', kind.value === 'rule'
        ? { kind: 'rule', rule_version_id: from.rule_version_id, ...named }
        : { kind: 'document', document_id: from.id, quote: quote.value.trim() || null, ...named });
}
</script>

<template>
  <ActDialog :open="open" :title="t('legal.letter.write.addSource')" :action="t('legal.letter.write.use')" :missing="!ready" @close="emit('close')" @done="use">
    <ResourceState :resource="sources" :rows="2">
      <UiField :label="t('legal.letter.write.sourceKind')" :for-id="`${id}-kind`">
        <UiSelect :id="`${id}-kind`" v-model="kind" :options="kinds" />
      </UiField>
      <template v-if="kind === 'document'">
        <UiField :label="t('legal.letter.write.document')" :for-id="`${id}-document`" required>
          <UiSelect :id="`${id}-document`" v-model="document" :placeholder="t('legal.document.choice.choose')" :options="papers" />
        </UiField>
        <UiField v-if="passages.length > 0" :label="t('legal.letter.write.passages')" :for-id="`${id}-passage`">
          <UiSelect :id="`${id}-passage`" :model-value="passages.some((one) => one.value === quote) ? quote : ''" :placeholder="t('legal.frame.choose')" :options="passages" @update:model-value="quote = $event" />
        </UiField>
        <UiField v-if="document" :label="t('legal.letter.write.passage')" :hint="t('legal.letter.write.passageHint')" :for-id="`${id}-quote`">
          <UiTextArea :id="`${id}-quote`" v-model="quote" />
        </UiField>
      </template>
      <template v-else-if="kind === 'rule'">
        <p v-if="rules.length === 0" class="none">{{ t('legal.letter.write.noRules') }}</p>
        <UiField v-else :label="t('legal.letter.write.rule')" :for-id="`${id}-rule`" required>
          <UiSelect :id="`${id}-rule`" v-model="rule" :placeholder="t('legal.frame.choose')" :options="rules" />
        </UiField>
      </template>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
