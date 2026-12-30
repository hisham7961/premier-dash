<script setup>
/*
 * The memory of an office, in parts that are read one at a time: what is remembered, looking something up,
 * what an employee would be told, who was told what, and how long anything is kept. The part stands in the
 * address, and one the server does not open for this reader is not offered.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import KeptPart from '../../../components/workforce/memory/KeptPart.vue';
import KnownPart from '../../../components/workforce/memory/KnownPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PreviewPart from '../../../components/workforce/memory/PreviewPart.vue';
import ReadsPart from '../../../components/workforce/memory/ReadsPart.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TermsPart from '../../../components/workforce/memory/TermsPart.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useKnowledgeActs } from '../../../composables/useKnowledgeActs.js';
import { useMayHere } from '../../../composables/useMayHere.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { KEPT_LAYERS, KINDS, STANDS } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const router = useRouter();
const { filters } = useAddressFilters(['part', 'office']);

const list = useWorkforceList((ask, { stand, ...rest }) => ask('/knowledge', stand ? { ...rest, view: stand } : rest), ['stand', 'layer', 'kind', 'department_id', 'deployment_id', 'q'], { among: { stand: STANDS, layer: KEPT_LAYERS, kind: KINDS } });
/** The part that is read: what is drawn over the list is asked again with it. */
const read = ref(null);
const { dialog, add, act } = useKnowledgeActs(() => { list.resource.load(); read.value?.load?.(); });

const PARTS = { kept: KeptPart, known: KnownPart, preview: PreviewPart, reads: ReadsPart, terms: TermsPart };
const ASKS = { preview: 'preview', reads: 'read_the_log' };
const may = computed(() => list.meta.value?.may ?? []);
const { may: mayPropose, waits } = useMayHere(list.resource, () => may.value.includes('propose'));
const parts = computed(() => Object.keys(PARTS).filter((key) => !ASKS[key] || may.value.includes(ASKS[key])).map((value) => ({ value, label: t(`workforce.memory.parts.${value}`) })));
const part = computed(() => (parts.value.some(({ value }) => value === filters.value.part) ? filters.value.part : 'kept'));

/** Which parts are open to this reader comes with the first answer, so a part an address names waits for it. */
const isKnown = computed(() => list.meta.value !== null || !Object.hasOwn(PARTS, filters.value.part) || filters.value.part === 'kept');

/** What is remembered, by name: something to ask about for a reader who has no question yet. */
const subjects = computed(() => [...new Set(list.rows.value.map(({ about }) => about).filter(Boolean))].slice(0, 6));

/** On a phone the parts do not fit beside one another: the one being read is brought into view. */
const tabs = ref(null);
watch([part, isKnown], async () => {
    await nextTick();
    tabs.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
}, { immediate: true });

/** What narrows one part says nothing in the next. */
const go = (to) => router.push({ query: { ...(filters.value.office ? { office: filters.value.office } : {}), ...(to === 'kept' ? {} : { part: to }) } });
</script>

<template>
  <WorkforcePage :title="t('workforce.memory.pages.memory')" :subtitle="t('workforce.memory.subtitle')">
    <template v-if="isKnown && part === 'kept' && mayPropose" #actions>
      <UiButton variant="primary" :disabled="waits" @click="add(list.meta.value)">{{ t(`workforce.memory.list.${may.includes('keep') ? 'add' : 'propose'}`) }}</UiButton>
    </template>
    <ResourceState v-if="!isKnown" :resource="list.resource" />
    <template v-else>
      <div ref="tabs" class="parts"><SegmentedTabs :options="parts" :model-value="part" :aria-label="t('workforce.memory.parts.label')" @update:model-value="go" /></div>
      <component :is="PARTS[part]" ref="read" v-bind="part === 'kept' ? { list, onAct: act } : part === 'known' ? { subjects } : part === 'preview' ? { meta: list.meta.value, subjects } : { meta: list.meta.value }" />
    </template>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { max-width: 100%; overflow-x: auto; }
</style>
