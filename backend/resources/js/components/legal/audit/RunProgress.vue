<script setup>
/* A run of the checks that is still going: how far it is, when it last moved, and a way to stop it. */
import { computed } from 'vue';
import ProgressBar from '../../ProgressBar.vue';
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
  <div class="run" role="status">
    <p class="run__said">{{ said }}</p>
    <ProgressBar class="run__bar" :percent="percent" :height="6" :label="said" />
    <p v-if="last" class="run__last">{{ last }}</p>
    <UiButton v-if="mayStop" size="sm" :loading="stopping" @click="$emit('stop')">{{ t('legal.audit.stop') }}</UiButton>
  </div>
</template>

<style scoped>
.run {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px 16px;
    padding: 12px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.run__said { grid-column: 1; margin: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.run__bar { grid-column: 1; grid-row: 2; }
.run__last { grid-column: 1; margin: 0; font-size: 13px; line-height: 1.65; color: var(--text-muted); }
.run > .btn { grid-column: 2; grid-row: 1 / span 2; }
</style>
