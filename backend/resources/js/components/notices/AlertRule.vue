<script setup>
/* One kind of alert: whether it is on, and the limits it can be given. */
import { computed, ref, useId, watch } from 'vue';
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiSwitch from '../UiSwitch.vue';
import { notifications as api } from '../../api/endpoints.js';
import { alertBody, inLanguage, limitsOf } from '../../lib/notices.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    entry: { type: Object, required: true },
    /** Every way an alert can arrive, connected or not. */
    ways: { type: Array, required: true },
});
const emit = defineEmits(['saved']);

const { t, locale } = useI18n();
const currency = useAuthStore().reportingCurrency;
const { busy, refusals, run } = useAct();
const id = useId();

const limits = computed(() => limitsOf(props.entry, { t, currency }));
const typed = ref({});
watch(limits, () => { typed.value = Object.fromEntries(limits.value.map(({ key, held }) => [key, String(held)])); }, { immediate: true });
const isChanged = computed(() => limits.value.some(({ key, held }) => typed.value[key] !== String(held)));

/** A switch that was refused is drawn anew, or it would stand where it was pushed and not where it is. */
const drawn = ref(0);

async function save(enabled = Boolean(props.entry.enabled)) {
    const body = alertBody(props.entry, { enabled, limits: typed.value, currency, ways: props.ways });

    if (await run(() => api.upsertRule(body))) {
        useUiStore().toast(t('app.saved'), 'success');
        emit('saved');
    } else {
        drawn.value += 1;
    }
}
</script>

<template>
  <li class="alert">
    <div class="alert__what">
      <UiSwitch :key="drawn" :model-value="Boolean(entry.enabled)" :disabled="busy" :label="inLanguage(entry, 'name', locale)" @update:model-value="save($event)" />
      <p>{{ inLanguage(entry, 'description', locale) }}</p>
      <RefusalNote :reasons="refusals" />
    </div>
    <form v-if="limits.length > 0" class="alert__limits" :class="{ 'alert__limits--off': !entry.enabled }" @submit.prevent="save()">
      <UiField v-for="limit in limits" :key="limit.key" :label="limit.label" :for-id="`${id}-${limit.key}`">
        <UiInput :id="`${id}-${limit.key}`" v-model="typed[limit.key]" :inputmode="limit.inputmode" :placeholder="t('notifications.everyCase')" numeric />
      </UiField>
      <UiButton v-if="isChanged" type="submit" :loading="busy">{{ t('app.save') }}</UiButton>
    </form>
  </li>
</template>

<style scoped>
.alert { --mark: 46px; display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.alert__what { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.alert__what :deep(.switch__label) { font-size: var(--type-2); }
/* What it tells and its limit stand under its name and not under the switch. */
.alert__what :deep(.switch) { display: grid; grid-template-columns: auto minmax(0, 1fr); }
.alert__what p, .alert__limits { padding-inline-start: calc(var(--mark) + var(--space-3)); }
.alert__what p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.alert__limits { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2) var(--space-3); }
.alert__limits :deep(.field) { width: 9rem; }
</style>
