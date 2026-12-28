<script setup>
/*
 * The office is arranged: in the model or on the light plan, by hand, by keys and by fields. All of it is a draft that
 * keeps itself and becomes the house when it is published. Whoever may not arrange, a house that is not there yet and a
 * draft that was not begun are said before any tool is shown.
 */
import { computed, ref, watch } from 'vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import Workshop from '../../../components/workforce/arrange/Workshop.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key, values) => t(`workforce.arrange.workshop.${key}`, values);
const office = useWorkforceApi();
const { busy, refusals, run } = useAct();

/** The house, and for whoever may arrange it all that the tools are offered with. */
const read = useWorkforceResource(async (ask) => {
    const house = (await ask('/layout')).data;
    if (!house.may.arrange || !house.layout) return { house };
    const [choices, sets, departments, draft] = await Promise.all([ask('/layout/choices'), ask('/room-sets'), ask('/departments'), house.draft ? ask('/layout/draft') : null]);

    return { house, choices: choices.data, sets: sets.data, departments: departments.data.departments, draft: draft?.data ?? null };
});
const told = computed(() => read.data.value);
const begin = () => run(async () => { await office.post('/layout/draft', {}); await read.load(); });
watch(told, () => { refusals.value = []; });
/** Loaded again, the workshop begins with what is there now, also where its version is the same. */
const round = ref(0);
const loadAgain = async () => { const before = told.value; await read.load(); if (told.value !== before) round.value += 1; };
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.arrange')" :subtitle="told?.draft ? null : word('subtitle')">
    <StateBlock v-if="told && !told.house.may.arrange" state="forbidden" :title="t('workforce.arrange.rooms.notYours')" :body="t('workforce.arrange.rooms.notYoursBody')" />
    <Workshop v-else-if="told?.draft" :key="`${told.draft.from} ${told.house.version.number} ${round}`" v-bind="told" @again="loadAgain" />
    <WorkforceRegion v-else :title="word('begin')" quiet :resource="read" :rows="6" :is-empty="(answer) => !answer.house.layout" :empty="t('workforce.arrange.rooms.none')">
      <template #empty><UiButton size="sm" @click="read.load()">{{ t('workforce.arrange.rooms.again') }}</UiButton></template>
      <div class="begin">
        <h2>{{ word('begin') }}</h2>
        <p>{{ word('beginBody') }}</p>
        <RefusalNote :reasons="refusals" />
        <UiButton variant="primary" :loading="busy" @click="begin">{{ word('beginIt') }}</UiButton>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.begin { display: grid; justify-items: start; gap: var(--space-3); max-width: 64ch; padding: var(--space-5) var(--space-6); border-radius: var(--corner-tile); background: var(--surface); }
h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); }
p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); }
</style>
