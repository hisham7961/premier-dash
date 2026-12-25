<script setup>
/* What somebody who was away has to know of a meeting that ended, and what of it is theirs to do. */
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ short: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
</script>

<template>
  <WorkforceRegion :title="word('parts.short')" :subtitle="short.was_there ? null : word('wasAway')">
    <div class="short">
      <ul class="short__lines"><FirstFew v-slot="{ rows }" :rows="short.lines" :most="10"><li v-for="(line, i) in rows" :key="i">{{ isolateFigures(saidIn(line, locale)) }}</li></FirstFew></ul>
      <div v-if="short.yours.length > 0" class="short__yours">
        <h3>{{ word('yours') }}</h3>
        <ul class="short__lines"><li v-for="one in short.yours" :key="one.id"><bdi>{{ one.words }}</bdi>{{ ' ' }}<span v-if="one.due_on">{{ isolateFigures(word('dueOn', { day: formatDate(one.due_on, locale) })) }}</span>{{ ' ' }}<OpenableLink v-if="one.order?.to" :to="one.order.to">{{ t('workforce.talk.came.openWork') }}</OpenableLink></li></ul>
      </div>
    </div>
  </WorkforceRegion>
</template>

<style scoped>
.short { display: grid; gap: 14px; padding: 16px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.short h3 { margin: 0 0 4px; font-size: 14px; font-weight: 600; }
.short__lines { display: grid; gap: 4px; margin: 0; padding: 0; list-style: none; font-size: 14.5px; line-height: 1.75; color: var(--text); overflow-wrap: anywhere; }
.short__yours { padding-block-start: 12px; border-block-start: 1px solid var(--border); }
.short__yours span { color: var(--text-muted); }
.short__yours a { font-weight: 600; color: var(--brand-ink); }
</style>
