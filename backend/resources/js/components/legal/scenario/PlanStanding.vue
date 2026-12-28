<script setup>
/*
 * Whether a scenario is the plan: put forward by its author, agreed to where every other approval
 * is, and then adopted.
 *
 * Adopting one says that it was chosen. It says nothing about what the law requires.
 */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { simulations as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { formatDateTime } from '../../../lib/format.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    scenario: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['changed', 'removed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const removal = useAct();
const auth = useAuthStore();

const adoption = computed(() => props.scenario.adoption);
const sentence = computed(() => {
    const { state, decided_by: by, decided_at: at } = adoption.value;

    return isolateFigures(t(`legal.scenario.plan.${state}`, {
        by: by ? nameIn(by) : t('legal.scenario.plan.somebody'),
        date: at ? formatDateTime(at, locale.value) : '',
    }));
});

const mayAsk = computed(() => props.mayWrite && props.scenario.runnable && ['not_asked', 'rejected'].includes(adoption.value.state));
const mayAdopt = computed(() => props.mayWrite && props.scenario.runnable && adoption.value.state === 'approved');

const act = async (request) => { if (await run(request)) emit('changed'); };
const ask = () => act(() => api.ask(props.scenario.id));
const adopt = () => act(() => api.adopt(props.scenario.id, { approval_id: adoption.value.approval_id }));

const removing = ref(false);
async function remove() {
    if (await removal.run(() => api.remove(props.scenario.id))) emit('removed');
}
</script>

<template>
  <div class="plan">
    <p class="plan__state">{{ sentence }}</p>
    <p v-if="adoption.state === 'waiting' && auth.can('legal.view')" class="plan__link">
      <router-link :to="{ name: 'legal.approvals' }">{{ t('legal.scenario.plan.openApprovals') }}</router-link>
    </p>
    <div v-if="mayWrite" class="plan__acts">
      <UiButton v-if="mayAdopt" :loading="busy" @click="adopt">{{ t('legal.scenario.plan.adopt') }}</UiButton>
      <UiButton v-if="mayAsk" variant="secondary" :loading="busy" @click="ask">{{ t(adoption.state === 'rejected' ? 'legal.scenario.plan.askAgain' : 'legal.scenario.plan.ask') }}</UiButton>
      <UiButton variant="ghost" @click="removing = true">{{ t('legal.scenario.plan.remove') }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />

    <ActDialog
      :open="removing"
      size="sm"
      danger
      :title="t('legal.scenario.plan.remove')"
      :action="t('legal.scenario.plan.remove')"
      :body="t('legal.scenario.plan.removeNote', { name: nameIn(scenario.name) })"
      :busy="removal.busy.value"
      :refusals="removal.refusals.value"
      @close="removing = false"
      @done="remove"
    />
  </div>
</template>

<style scoped>
.plan { display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.plan p { margin: 0; max-width: 46rem; }
.plan__link a { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.plan__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
