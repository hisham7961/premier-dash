<script setup>
/*
 * Words that were or would be sent, each piece underlined in the hue of where it is from: whole in the profile, dashed for a common word, dotted
 * for a country, a double line for what a person typed. `OriginKey` says once what each line means; who listens hears it with the words.
 *
 *     <OriginWords words="Online shop news Kuwait" :origin="[{ text, from: { code, ar, en } }]" />
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ words: { type: String, required: true }, origin: { type: Array, default: () => [] } });
const { t, locale } = useI18n();
const pieces = computed(() => {
    const some = [];
    let rest = props.words;
    for (const { text, from } of props.origin) {
        const at = rest.indexOf(text);
        if (at < 0) continue;
        if (at > 0) some.push({ text: rest.slice(0, at), code: null });
        some.push({ text, code: from.code });
        rest = rest.slice(at + text.length);
    }

    return rest ? [...some, { text: rest, code: null }] : some;
});
const heard = computed(() => props.origin.map((part) => t('strategy.look.plan.from', { text: part.text, from: said(part.from, locale.value) })).join('. '));
</script>

<template>
  <span class="origin"><bdi><template v-for="(piece, index) in pieces" :key="index"><i v-if="piece.code" :class="`from-${piece.code}`">{{ piece.text }}</i><template v-else>{{ piece.text }}</template></template></bdi><span class="sr-only">{{ isolateFigures(heard) }}</span></span>
</template>

<style scoped>
.origin i { font-style: normal; text-decoration: underline var(--teal-hue) 3px; text-underline-offset: 6px; text-decoration-skip-ink: none; }
.origin .from-vocabulary { text-decoration-color: var(--amber-hue); text-decoration-style: dashed; }
.origin .from-place { text-decoration-color: var(--azure-hue); text-decoration-style: dotted; }
.origin .from-typed { text-decoration-color: var(--violet-hue); text-decoration-style: double; }
</style>
