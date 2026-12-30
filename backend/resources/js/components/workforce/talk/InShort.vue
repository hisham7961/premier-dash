<script setup>
/* What somebody who was away has to know of a meeting that ended, and what of it is theirs to do. It stands on the piece that says what came of the meeting (`CameOfIt`). */
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ short: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
</script>

<template>
    <div class="short">
      <p v-if="!short.was_there" class="short__away">{{ word('wasAway') }}</p>
      <ul class="short__lines"><FirstFew v-slot="{ rows }" :rows="short.lines" :most="10"><li v-for="(line, i) in rows" :key="i">{{ isolateFigures(saidIn(line, locale)) }}</li></FirstFew></ul>
      <div v-if="short.yours.length > 0" class="short__yours">
        <h3>{{ word('yours') }}</h3>
        <ul class="short__lines"><li v-for="one in short.yours" :key="one.id"><bdi>{{ one.words }}</bdi>{{ ' ' }}<span v-if="one.due_on">{{ isolateFigures(word('dueOn', { day: formatDate(one.due_on, locale) })) }}</span>{{ ' ' }}<OpenableLink v-if="one.order?.to" :to="one.order.to">{{ t('workforce.talk.came.openWork') }}</OpenableLink></li></ul>
      </div>
    </div>
</template>

<style scoped>
.short { display: grid; gap: var(--space-3); padding: 0; }
.short h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; }
.short__lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.short__away { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.short__yours { padding-block-start: var(--space-3); border-block-start: 1px solid currentColor; }
.short__yours a { font-weight: 500; color: inherit; text-decoration-line: underline; }
</style>
