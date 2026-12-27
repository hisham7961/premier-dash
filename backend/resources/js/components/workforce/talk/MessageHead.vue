<script setup>
/* What kind of message it is, who wrote it to whom and for whom, and when. An AI employee writes for a person, and both are named. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ message: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.message.${key}`, values);
const name = (one) => `${asWritten(inLocale(one, 'name', locale.value))}${one.being === 'ai' ? ` (${t('workforce.parts.being.ai')})` : ''}`;
const whom = computed(() => {
    const { from, to, on_behalf_of: behalf } = props.message;
    const by = behalf ? word('onBehalf', { name: name(from), person: name(behalf) }) : from ? name(from) : t('workforce.parts.nobody');

    return word(to === null ? 'toTeam' : 'fromTo', { from: by, to: to === null ? '' : name(to) });
});
</script>

<template>
  <p class="head">
    <StatusChip :tone="['request', 'escalation', 'review'].includes(message.kind) ? 'warning' : 'neutral'" :label="t(`workforce.talk.kinds.${message.kind}`)" />
    <span class="head__who">{{ whom }}</span>
    <span class="head__when">{{ isolateFigures(formatDateTime(message.at, locale)) }}</span>
  </p>
</template>

<style scoped>
.head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.head__who { color: var(--text); overflow-wrap: anywhere; }
.head__when { color: var(--text-muted); }
</style>
