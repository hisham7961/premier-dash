<script setup>
/* A run of the checks that is still going: how far it is, when it last moved, and a way to stop it. */
import { computed } from 'vue';
import StillGoing from './StillGoing.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    run: { type: Object, required: true },
    mayStop: { type: Boolean, default: false },
    stopping: { type: Boolean, default: false },
});
defineEmits(['stop']);

const { t, locale } = useI18n();

const said = computed(() => {
    const figures = {
        done: formatNumber(props.run.checks_settled, { locale: locale.value }),
        total: formatNumber(props.run.checks_asked, { locale: locale.value }),
        from: formatDate(props.run.from, locale.value),
    };

    return isolateFigures(t(props.run.span === 'history' ? 'legal.audit.runningBack' : 'legal.audit.running', figures));
});
const last = computed(() => (props.run.last_advanced_at
    ? isolateFigures(t('legal.audit.runningLast', { when: formatDateTime(props.run.last_advanced_at, locale.value) }))
    : null));
const percent = computed(() => (props.run.checks_asked > 0 ? (100 * props.run.checks_settled) / props.run.checks_asked : 0));
</script>

<template>
  <StillGoing :said="said" :percent="percent" :note="last">
    <UiButton v-if="mayStop" size="sm" :loading="stopping" @click="$emit('stop')">{{ t('legal.audit.stop') }}</UiButton>
  </StillGoing>
</template>
