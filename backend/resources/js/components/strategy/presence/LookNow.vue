<script setup>
/* Has one site or channel looked at now. It is done in the background, so the button says that it was asked for and not what was found. */
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ place: { type: Number, required: true }, /** The one act of the page, on the piece that is lit. */ main: { type: Boolean, default: false } });
const { t } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const look = async () => { if (await run(() => center.post(`/presence/places/${props.place}/look`, {}))) useUiStore().toast(t('strategy.presence.look.asked'), 'success'); };
</script>

<template>
  <UiButton v-if="auth.can('strategy.manage_watchlists')" :variant="main ? 'primary' : 'secondary'" :loading="busy" @click="look">{{ t('strategy.presence.look.now') }}</UiButton>
  <RefusalNote :reasons="refusals" />
</template>
