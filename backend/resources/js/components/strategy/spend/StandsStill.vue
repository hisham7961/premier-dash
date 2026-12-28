<script setup>
/* What of the research stands still, since when and why, and the act that stops it or lets it go on. */
import { computed, ref } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import AlertBanner from '../../AlertBanner.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { pauseFields } from '../../../lib/strategy/spend.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** `{ everywhere, company, used_up }` as the server sends it. */
    pauses: { type: Object, required: true },
    mayManage: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const api = useStrategyApi();
const ui = useUiStore();
const { busy, refusals, run } = useAct();
const isAsking = ref(false);

const since = (one) => (one.since && one.by ? t('strategy.spend.still.since', { date: formatDate(one.since, locale.value), name: asWritten(one.by) }) : '');
const said = (one, key) => ({ key, title: t(`strategy.spend.still.${key}`), body: [since(one), one.because && asWritten(one.because), t('strategy.spend.still.internal')].filter(Boolean).join(' ') });
const banners = computed(() => {
    const { everywhere, company, used_up: usedUp } = props.pauses;

    return [
        ...(everywhere ? [said(everywhere, everywhere.what === 'reading' ? 'everywhereReading' : 'everywhere')] : []),
        ...(company ? [{ ...said(company, company.what === 'reading' ? 'companyReading' : 'company'), ends: true }] : []),
        ...usedUp.map((one) => ({
            key: `used-${one.id}`, ends: true, body: one.watchlist ? asWritten(inLocale(one.watchlist, 'name', locale.value)) : null,
            title: t(`strategy.spend.still.${one.cause === 'asks' ? 'asks' : 'usedUp'}`, { work: asWritten(inLocale(one.work, 'name', locale.value)) }),
        })),
    ];
});

async function goOn() {
    if (!await run(() => api.put('/research-pause', { what: null }))) return;
    ui.toast(t('strategy.spend.still.goesOn'));
    emit('changed');
}
</script>

<template>
  <div class="still">
    <AlertBanner v-for="(one, at) in banners" :key="one.key" :title="one.title" :body="one.body">
      <p v-if="at === 0 && refusals.length > 0" role="alert">{{ refusals.join(' ') }}</p>
      <template #actions><UiButton v-if="mayManage && one.ends" size="sm" :loading="busy" @click="goOn">{{ t('strategy.spend.still.goOn') }}</UiButton></template>
    </AlertBanner>
    <UiButton v-if="mayManage && !pauses.company" class="still__stop" size="sm" @click="isAsking = true">{{ t('strategy.spend.still.pause') }}</UiButton>

    <ActForm
      :open="isAsking" :title="t('strategy.spend.still.pauseTitle')" :body="t('strategy.spend.still.pauseBody')" :action="t('strategy.spend.still.pause')" :fields="pauseFields(t)"
      :send="(body) => api.put('/research-pause', body)" :said="t('strategy.spend.still.paused')" @close="isAsking = false" @done="emit('changed')"
    />
  </div>
</template>

<style scoped>
.still { display: grid; gap: var(--space-2); }
.still__stop { justify-self: end; }
</style>
