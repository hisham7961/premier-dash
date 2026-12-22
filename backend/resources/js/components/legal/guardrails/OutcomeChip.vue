<script setup>
/* What became of an operation, or what a policy does: a word, which the colour only repeats. */
import StatusChip from '../../StatusChip.vue';
import { toneOf } from '../../../lib/guardrails.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';

defineProps({
    /** The kind of word: `effect`, `would`, `posture`, `policy_state`, `version_state`. */
    kind: { type: String, required: true },
    code: { type: String, required: true },
});

const { word } = useGuardrailWords();
</script>

<template><StatusChip :tone="toneOf(code)" :label="word(kind, code)" /></template>
