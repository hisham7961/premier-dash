<script setup>
/*
 * Giving a piece of work to somebody: only to people who can open what it is about, and never to
 * whoever has it now.
 */
import { computed, ref, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ResourceState from '../../ResourceState.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { isolateFigures } from '../../figureText.js';
import { legalWork as api } from '../../../api/endpoints.js';
import { asWritten, calledApart } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** `{ id, kind, title, entity?, company?, holder }`, or null while nothing is handed over. */
    work: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const { busy, refusals, run, forget } = useAct();
const id = useId();
const chosen = ref('');

const people = useResource((signal) => {
    const { id: task, kind, entity, company } = props.work;

    return api.holders({ kind, entity, company, task }, signal);
});
const others = computed(() => (people.data.value?.data ?? []).filter((person) => person.id !== props.work?.holder));
const nobody = computed(() => people.isReady.value && others.value.length === 0);

watch(() => props.work?.id ?? null, (task) => {
    chosen.value = '';
    forget();
    people.clear();
    if (task !== null) people.load();
}, { immediate: true });

async function give() {
    const to = others.value.find((person) => String(person.id) === chosen.value);
    if (!to || !await run(() => api.handOver(props.work.id, to.id))) return;

    useUiStore().toast(isolateFigures(t('legal.handOver.done', { name: asWritten(to.name) })), 'success');
    emit('done');
}
</script>

<template>
  <ActDialog :open="work !== null" :title="t('legal.handOver.title')" :action="t('legal.handOver.give')" :body="nobody ? null : t('legal.handOver.body')" :busy="busy" :refusals="refusals" :missing="chosen === ''" :disabled="nobody || !people.isReady.value" @close="emit('close')" @done="give">
    <p v-if="work" class="what"><bdi>{{ work.title ?? t('legal.calendar.withheld') }}</bdi></p>
    <ResourceState :resource="people" :rows="1">
      <p v-if="nobody" class="nobody">{{ t('legal.handOver.nobody') }}</p>
      <UiField v-else :label="t('legal.handOver.to')" :for-id="`${id}-to`" required>
        <UiSelect :id="`${id}-to`" v-model="chosen" :options="others.map((person) => ({ value: String(person.id), label: calledApart(person) }))" :placeholder="t('legal.frame.choose')" />
      </UiField>
    </ResourceState>
  </ActDialog>
</template>

<style scoped>
.what { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.nobody { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
</style>
