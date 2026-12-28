<script setup>
/* One version of what is agreed on a process: what it says in words, who proposed it, who else approved it, and why. */
import ApprovalsLink from '../../legal/ApprovalsLink.vue';
import FactList from '../../legal/FactList.vue';
import { computed } from 'vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ version: { type: Object, required: true }, waits: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.ops.${key}`, values);
const day = (at) => formatDate(at, locale.value);
const facts = computed(() => props.version.said.map(({ label, lines }) => ({ key: label, label, value: lines.join(locale.value === 'ar' ? '، ' : ', '), sentence: true })));
const who = computed(() => {
    const { proposed_by: by, proposed_at: at, approved_by: also, approved_at: since } = props.version;

    return also ? word('byBoth', { by: by ?? word('somebody'), also, day: day(since) }) : word('proposedBy', { by: by ?? word('somebody'), day: day(at) });
});
</script>

<template>
  <div class="version">
    <FactList :facts="facts" />
    <p class="version__why"><bdi>{{ version.why }}</bdi></p>
    <p class="version__who">{{ isolateFigures(who) }} <template v-if="waits">{{ word('waitsFor') }} <ApprovalsLink /></template></p>
  </div>
</template>

<style scoped>
.version { display: grid; gap: var(--space-2); }
.version__why, .version__who { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.version__who { color: var(--text-muted); }
</style>
