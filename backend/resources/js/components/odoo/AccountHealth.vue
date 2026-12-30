<script setup>
/*
 * What one Odoo account last met with: the reason in words, what to do about it, and until when it is
 * left alone after failures.
 *
 * The word beside the account says only how it is doing. Every reading writes this, so it is about the
 * account as it is now and not as it was when somebody last tested it.
 */
import { computed } from 'vue';
import { formatDateTime, formatFacts } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The `health` of an account, as the server sends it. */
    health: { type: Object, default: null },
    /** What was answered is evidence for whoever administers the account, and for nobody else. */
    evidence: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const said = (pair) => (locale.value === 'ar' ? pair?.ar : pair?.en) ?? '';
const reason = computed(() => props.health?.reason ?? null);
const failures = computed(() => props.health?.consecutive_failures ?? 0);
const paused = computed(() => (props.health?.circuit_state ?? 'closed') !== 'closed');

const facts = computed(() => formatFacts([
    props.health?.checked_at ? t('admin.odoo.healthSaid.lastAsked', { when: formatDateTime(props.health.checked_at, locale.value) }) : null,
    failures.value > 0 ? tn('admin.odoo.healthSaid.inARow', failures.value) : null,
], locale.value));
</script>

<template>
    <div v-if="reason || paused || facts" class="health">
        <template v-if="reason">
            <p class="health__what">{{ said(reason.title) }}</p>
            <p>{{ said(reason.fix) }}</p>
        </template>
        <p v-if="paused">
            {{ health.retry_at
                ? t('admin.odoo.healthSaid.pausedUntil', { when: formatDateTime(health.retry_at, locale) })
                : t('admin.odoo.healthSaid.pausedTrying') }}
        </p>
        <p v-if="facts" class="health__facts">{{ facts }}</p>
        <p v-if="evidence && health.last_error" class="health__facts">
            {{ t('admin.sync.diagnosis.message') }}: <bdi>{{ health.last_error }}</bdi>
        </p>
    </div>
</template>

<style scoped>
.health { display: grid; gap: var(--space-1); max-inline-size: 46rem; }
/* What is told of the account after it is another matter. */
.health:not(:last-child) { margin-block-end: var(--space-3); }
.health p { margin: 0; line-height: var(--leading-body); }
.health .health__what { font-weight: 500; }
.health .health__facts { font-size: var(--type-1); color: var(--text-3); overflow-wrap: anywhere; }
</style>
