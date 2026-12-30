<script setup>
/*
 * Have a brief written of days that are over. A worker writes it, so this asks after it until it is there, has
 * failed, or takes longer than anybody would wait for.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import { briefAt, RHYTHMS } from '../../../lib/strategy/office.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyView } from '../../../composables/useStrategyView.js';

const props = defineProps({ every: { type: Number, default: 2500 }, /** It is what the page begins with. */ leads: { type: Boolean, default: false } });
/** It is there: the page asks for its list again. */
const emit = defineEmits(['written']);

const MOST = 48;
const { t } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { scope } = useStrategyView();
const word = (key) => t(`strategy.office.write.${key}`);

/** null, `waiting`, `ready`, `failed` or `long`. */
const state = ref(null);
const made = ref(null);
let turn = 0;
let timer = null;

function stop() {
    turn += 1;
    clearTimeout(timer);
}

async function lookFor({ kind, slot }, mine, left = MOST) {
    let answer = null;
    try {
        answer = await center.get('/office/briefs', { kind, slot, per_page: 1 });
    } catch {
        // It goes on being written. What failed is only the asking, and it is asked again.
    }
    if (mine !== turn) return;

    if (answer?.meta.asked === 'failed') state.value = 'failed';
    else if (answer && answer.meta.asked !== 'waiting' && answer.data.length > 0) {
        [made.value] = answer.data;
        state.value = 'ready';
        emit('written');
    } else if (left <= 1) state.value = 'long';
    else timer = setTimeout(() => lookFor({ kind, slot }, mine, left - 1), props.every);
}

const dialog = useDialog(({ data }) => {
    stop();
    state.value = 'waiting';
    made.value = null;
    lookFor(data, turn);
});
const ask = () => dialog.ask({
    title: word('title'), body: word('body'), action: word('action'), said: word('waiting'),
    fields: [
        { key: 'kind', type: 'choice', label: word('kind'), required: true, options: RHYTHMS.map((value) => ({ value, label: t(`strategy.office.kinds.${value}`) })) },
        { key: 'on', type: 'date', label: word('on'), hint: word('onHint') },
    ],
    send: (body) => center.post('/office/briefs', body),
});

watch(() => JSON.stringify(scope.value), () => { stop(); state.value = null; });
onBeforeUnmount(stop);
const tone = computed(() => ({ failed: 'danger', ready: 'success' }[state.value] ?? 'info'));
</script>

<template>
  <div v-if="auth.can('strategy.prepare')" class="write">
    <UiButton :size="leads ? 'md' : 'sm'" :variant="leads ? 'primary' : 'secondary'" :disabled="state === 'waiting'" @click="ask">{{ word('open') }}</UiButton>
    <div v-if="state" class="write__state" role="status">
      <AlertBanner :tone="tone" :body="word(state)" />
      <OpenableLink v-if="made" class="write__way" :to="briefAt(made.id)">{{ word('openIt') }}</OpenableLink>
    </div>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.write, .write__state { display: grid; justify-items: start; gap: var(--space-2); }
.write__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
