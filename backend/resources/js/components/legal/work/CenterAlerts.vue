<script setup>
/*
 * What this person was told about the center and has not read, beside the work that waits for them.
 *
 * Only the latest stand here. All of them, read or not, are on the notifications page.
 */
import NoticeRow from '../../notices/NoticeRow.vue';
import PageSection from '../../PageSection.vue';
import { useI18n } from '../../../i18n/index.js';
import { useNotices } from '../../../composables/useNotices.js';

defineProps({
    /** `meta.alerts` of `GET /legal/inbox`. */
    alerts: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, tn } = useI18n();
const { open, takeOn, busyWith, refusedOn } = useNotices(() => emit('changed'));
</script>

<template>
  <PageSection :title="t('legal.inbox.alerts.title')" :subtitle="tn('notifications.unread', alerts.unread)">
    <template #actions><router-link class="all" to="/notifications">{{ t('legal.inbox.alerts.all') }}</router-link></template>
    <ul class="alerts">
      <NoticeRow
        v-for="item in alerts.latest"
        :key="item.id"
        :item="item"
        :busy="busyWith(item)"
        :refusals="refusedOn(item)"
        @open="open(item, $event)"
        @take-on="takeOn(item)"
      />
    </ul>
  </PageSection>
</template>

<style scoped>
.alerts { margin: 0; padding: 0; overflow: hidden; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.all { font-size: 13.5px; font-weight: 600; line-height: 1.7; color: var(--brand-ink); text-decoration: none; }
.all:hover { text-decoration: underline; }
</style>
