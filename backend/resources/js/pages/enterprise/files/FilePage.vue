<script setup>
/*
 * What is in this file, and does it come in?
 *
 * The file leads as its own lines, with their days and what became of them; beside it stands the decision, or for one that is
 * done its course and the way back. Then the statements it holds, the lines that are left out and the first ones as they come
 * in. Where nobody has said yet what its columns mean, saying it is the page.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FileDecision from '../../../components/enterprise/files/FileDecision.vue';
import FileLines from '../../../components/enterprise/files/FileLines.vue';
import FileShape from '../../../components/enterprise/files/FileShape.vue';
import FileStatements from '../../../components/enterprise/files/FileStatements.vue';
import FirstLines from '../../../components/enterprise/files/FirstLines.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isUnderWay } from '../../../lib/enterprise/files.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const center = useEnterpriseApi();
const ui = useUiStore();
const route = useRoute();
const at = `/files/${route.params.id}`;

const read = useEnterpriseResource((ask) => ask(at));
/** What an act answered with stands for the file until it is read again. */
const answered = ref(null);
watch(read.data, () => { answered.value = null; });
const file = computed(() => (answered.value ?? read.data.value)?.data ?? null);
useWhileUnderWay(() => isUnderWay(file.value), () => read.load(), 3000);

const { busy, refusals, run } = useAct();
const doing = async (act, done = null) => { if (await run(async () => { answered.value = await act(); }) && done) ui.toast(done, 'success'); };

const may = (act) => file.value.may.includes(act);
const says = computed(() => file.value.findings.filter(({ level }) => level === 'says'));
const sourceTo = computed(() => (file.value.source ? { path: `/enterprise/integrations/sources/${file.value.source.id}`, query: route.query.entity ? { entity: route.query.entity } : {} } : null));

const kinds = useEnterpriseResource((ask) => ask('/files'), { ready: () => file.value?.shape != null });
const showsShape = ref(false);
const isUnexplained = computed(() => file.value.findings.some(({ code }) => ['shape_needed', 'headings_changed'].includes(code)));
const canExplain = computed(() => may('shape') && file.value.table !== null && kinds.data.value !== null);
const explains = computed(() => canExplain.value && (showsShape.value || isUnexplained.value));
const hasFirstLines = computed(() => (file.value.sample?.rows.length ?? 0) > 0);

const again = (body) => doing(() => center.put(at, body));
const confirmShape = (body) => doing(async () => { const answer = await center.put(`${at}/shape`, { ...body, ...(file.value.shape.used ? { instead: file.value.shape.used.id } : {}) }); showsShape.value = false; return answer; }, t('enterprise.files.shape.confirmed'));
const take = (body) => doing(() => center.post(`${at}/take`, { digest: file.value.digest, ...body }));

const dialog = useDialog((answer) => { answered.value = answer; });
/** The file goes for good, so it is asked once and named. */
const letGo = () => dialog.ask({
    title: word('letGoTitle', { name: asWritten(file.value.name) }), body: word('letGoBody'), action: word('letGo'), danger: true, said: word('letGoSaid'), send: () => center.delete(at),
});
const undo = () => dialog.ask({
    title: word('undoTitle', { name: asWritten(file.value.name) }), body: word('undoBody'), action: word('undo'), danger: true, said: null,
    fields: [{ key: 'because', type: 'long', required: true, label: word('undoWhy') }], send: (body) => center.post(`${at}/undo`, body),
});
</script>

<template>
  <ResourceState v-if="file === null" :resource="read" page />
  <EnterprisePage v-else :title="file.name" :whose="file.name">
    <FileShape v-if="explains" :file="file" :kinds="kinds.data.value.data.kinds" :busy="busy" :refusals="refusals" @look="again" @confirm="confirmShape" @let-go="letGo" @back="showsShape = false" />
    <div v-else class="file">
      <!-- What the columns mean is the next step, and it cannot be said without the kinds of table there are. -->
      <ResourceState v-if="isUnexplained && may('shape') && kinds.data.value === null && ['error', 'offline'].includes(kinds.state.value)" :resource="kinds" />
      <Gripping form="step" :wide="8" :rows="[200, 120]" aria-live="polite">
        <template #lead="{ grips }"><FileLines :file="file" :source-to="sourceTo" :grips="grips" /></template>
        <template #beside="{ grips }"><FileDecision :file="file" :busy="busy" :refusals="refusals" :explains="canExplain && !hasFirstLines" :grips="grips" @take="take" @look="again" @let-go="letGo" @undo="undo" @explain="showsShape = true" /></template>
        <Tile v-if="says.length > 0" :title="word('says')" :wide="12"><ul class="says"><li v-for="one in says" :key="one.code + one.text">{{ isolateFigures(inLanguage(locale, one.text, one.text_ar)) }}</li></ul></Tile>
      </Gripping>
      <FileStatements v-if="file.statements.length > 0" :statements="file.statements" />
      <FirstLines :file="file" :explains="canExplain" @explain="showsShape = true" />
    </div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.file { display: flex; flex-direction: column; gap: var(--space-2); }
.says { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
</style>
