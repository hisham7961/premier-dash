<script setup>
/* Which companies are put side by side. Several are never taken from what is chosen elsewhere: somebody names them here. */
import { computed, ref } from 'vue';
import TickList from '../legal/TickList.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What is in view, a store of `centerInView.js`. */
    store: { type: Object, required: true },
});
const emit = defineEmits(['close']);

const { t, locale } = useI18n();
const chosen = ref([...props.store.group ?? []]);

const options = computed(() => props.store.companies.map((one) => {
    const company = inLocale(one, 'name', locale.value);
    if (one.closed !== null) return { value: one.id, label: t('strategy.web.view.companyClosed', { company }), disabled: true };

    return { value: one.id, label: one.is_on ? company : t('strategy.web.view.companyOff', { company }), disabled: !one.is_on };
}));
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
    <RefusalNote :reasons="refusals" />
    <template #footer><UiButton variant="primary" @click="show">{{ t('strategy.web.several.show') }}</UiButton></template>
  </UiModal>
</template>

<style scoped>
.several__note { margin: 0 0 var(--space-3); color: var(--text-muted); }
</style>
