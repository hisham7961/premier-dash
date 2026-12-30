<script setup>
/*
 * A pack brought in from a file: what the file holds is read first and shown, with nothing kept.
 *
 * Every rule comes in or none does, and what comes in is a draft: an approval given somewhere else
 * is not an approval here.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import ActDialog from '../ActDialog.vue';
import FactList from '../FactList.vue';
import FileChoice from '../FileChoice.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { isolateFigures } from '../../figureText.js';
import { legalPacks as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { CHANGE_TONES, versionLine } from '../../../lib/legalLaw.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['close']);

const { t, tn, locale } = useI18n();
const router = useRouter();
const { busy, refusals, error, run, forget } = useAct();

const file = ref(null);
const label = ref('');
const content = ref(null);
const read = ref(null);

watch(() => props.open, () => { file.value = null; label.value = ''; content.value = null; read.value = null; forget(); });
// Another file, or another name for the version, is another question.
watch([file, label], () => { read.value = null; forget(); });

const body = () => ({ file: content.value, ...(label.value.trim() ? { version_label: label.value.trim() } : {}) });

/** A refusal that names the rules that are wrong is still a reading of the file. */
const keep = (answer) => { if (answer?.data?.rules) read.value = { ...answer.data, may: answer.meta?.may_be_brought_in ?? true }; };

async function look() {
    try {
        content.value = JSON.parse(await file.value.text());
    } catch {
        // Not a file this platform wrote. The server says so in its own words.
        content.value = null;
    }
    const done = await run(async () => keep(await api.readFile(body())));
    if (!done) keep(error.value?.payload);
}

async function bring() {
    let answer = null;
    if (await run(async () => { answer = await api.bringIn(body()); })) {
        emit('close');
        router.push({ name: 'legal.pack', params: { pack: answer.data.pack.id }, query: { version: answer.data.version.id } });
    }
}

const next = () => (read.value?.may ? bring() : look());

const facts = computed(() => {
    const { place, pack, version, compared_with: before, rules, proposed_by_a_model: byModel } = read.value;

    return [
        { key: 'pack', label: t('legal.law.pack'), value: inOneLine([inLocale(pack, 'title', locale.value), inLocale(place, 'name', locale.value)], locale.value), note: pack.is_new ? t('legal.law.packIsNew') : null },
        { key: 'version', label: t('legal.law.version'), sentence: true, value: versionLine(version, { t, locale: locale.value }), note: before && t('legal.law.comparedWith', { name: asWritten(before.version_label) }) },
        { key: 'rules', label: t('legal.place.rules'), value: formatNumber(rules.length, { locale: locale.value }), note: byModel > 0 ? tn('legal.place.byModel', byModel) : null },
    ];
});
const rows = computed(() => {
    const { refused, rules } = read.value;
    const wrong = new Map(refused.map((one) => [one.key, one]));

    return [
        ...refused.map((one) => ({ key: one.key, name: inLocale(one, 'title', locale.value), about: one.problems.map((text) => ({ text: said(text, locale.value) || String(text), tone: 'danger' })), state: t('legal.law.refused'), tone: 'danger' })),
        ...rules.filter(({ key, change }) => !wrong.has(key) && change.code !== 'same').map((one) => ({ key: one.key, name: inLocale(one, 'title', locale.value), about: [said(one.kind, locale.value)], state: said(one.change, locale.value), tone: CHANGE_TONES[one.change.code] ?? 'neutral' })),
    ];
});
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.law.bringIn')"
    :body="t('legal.law.bringInBody')"
    :action="t(read?.may ? 'legal.law.bringInIt' : 'legal.law.readFile')"
    size="lg"
    :busy="busy"
    :missing="file === null"
    :disabled="read !== null && !read.may"
    :refusals="refusals"
    @close="$emit('close')"
    @done="next"
  >
    <FileChoice v-model:file="file" accept=".json" required />
    <UiField :label="t('legal.law.nameHere')" for-id="pack-label" :hint="t('legal.law.nameHereHint')"><UiInput id="pack-label" v-model="label" /></UiField>
    <div v-if="read" class="read">
      <StatusChip v-if="read.pack.test_only" tone="info" :label="t('legal.law.invented')" />
      <FactList :facts="facts" />
      <p v-if="read.texts_not_here.length > 0" class="read__note">{{ isolateFigures(tn('legal.law.textsNotHere', read.texts_not_here.length)) }}</p>
      <RowList v-if="rows.length > 0" :rows="rows" />
    </div>
  </ActDialog>
</template>

<style scoped>
.read { display: grid; gap: var(--space-3); justify-items: start; }
.read > :deep(*) { width: 100%; }
.read__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
</style>
