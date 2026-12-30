<script setup>
/* Which companies are put side by side. Several are never taken from what is chosen elsewhere: somebody names them here. */
import { computed, ref } from 'vue';
import TickList from '../legal/TickList.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What is in view, a store of `centerInView.js`. */
    store: { type: Object, required: true },
});
const emit = defineEmits(['close']);

const { t, locale } = useI18n();
const chosen = ref([...props.store.group ?? []]);

const nameOf = (one) => inLocale(one, 'name', locale.value);
/** Those the center is off for cannot be ticked, and are said once under the ones that can. One that is closed has a reason of its own. */
const isOff = (one) => one.closed === null && !one.is_on;
const options = computed(() => props.store.companies.filter((one) => !isOff(one)).map((one) => (one.closed === null
    ? { value: one.id, label: nameOf(one) }
    : { value: one.id, label: t('strategy.web.view.companyClosed', { company: nameOf(one) }), disabled: true })));
const off = computed(() => props.store.companies.filter(isOff).map(nameOf));
const refusals = ref([]);

function show() {
    refusals.value = chosen.value.length < 2 ? [t('strategy.web.several.least')] : [];
    if (refusals.value.length > 0) return;
    props.store.chooseSeveral(chosen.value);
    emit('close');
}
</script>

<template>
  <UiModal lightly open :title="t('strategy.web.several.title')" @close="$emit('close')">
    <p class="t-body-sm several__note">{{ t('strategy.web.several.body') }}</p>
    <TickList v-model="chosen" :legend="t('strategy.web.several.legend')" :options="options" />
    <p v-if="off.length > 0" class="t-body-sm several__off">{{ t('strategy.web.several.off', { companies: formatList(off, locale) }) }}</p>
    <RefusalNote :reasons="refusals" />
    <template #footer><UiButton variant="primary" @click="show">{{ t('strategy.web.several.show') }}</UiButton></template>
  </UiModal>
</template>

<style scoped>
.several__note { margin: 0 0 var(--space-3); color: var(--text-muted); }
.several__off { margin: var(--space-2) 0 var(--space-3); color: var(--text-3); overflow-wrap: anywhere; }
</style>
