<script setup>
/*
 * One notice: what it says, where that can be read, and who has taken it on.
 *
 * Reading it is not answering it. A matter that waits for somebody says so until one of those who
 * were told takes it on, and then says who.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import RefusalNote from '../legal/RefusalNote.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { isolateFigures } from '../figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { inLanguage, NOTICE_TONES, pageOf } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    item: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['open', 'take-on']);

const { t, locale } = useI18n();
const router = useRouter();

const say = (field) => inLanguage(props.item, field, locale.value);
const page = computed(() => pageOf(props.item, router));
const when = (date) => formatDateTime(date, locale.value);
const severity = computed(() => props.item.severity ?? 'info');
</script>

<template>
  <li class="notice" :class="{ 'notice--unread': !item.read_at }">
    <StatusChip class="notice__chip" :tone="NOTICE_TONES[severity] ?? 'neutral'" :label="t(`notifications.severities.${severity}`, {}, severity)" />
    <div class="notice__body">
      <p class="notice__title">
        <router-link v-if="page" :to="page" @click="$emit('open', $event)"><bdi>{{ say('title') }}</bdi></router-link>
        <bdi v-else>{{ say('title') }}</bdi>
        <span v-if="!item.read_at" class="sr-only">{{ t('notifications.isUnread') }}</span>
      </p>
      <p class="notice__text">{{ isolateFigures(say('body') ?? '') }}</p>
      <!-- An alert whose limit could not be applied says so on its own face: held back in silence,
           it would read as nothing having happened. -->
      <p v-if="item.data?.threshold_applied === false" class="notice__note">{{ item.data.threshold_note }}</p>
      <p v-if="item.level > 1" class="notice__quiet">{{ t('notifications.raised') }}</p>
      <p v-else-if="item.data?.asked_first" class="notice__quiet">{{ t('notifications.askedFirst') }}</p>
      <p v-if="item.acknowledged_by" class="notice__quiet">{{ isolateFigures(t('notifications.takenOn', { name: asWritten(item.acknowledged_by), date: when(item.acknowledged_at) })) }}</p>
      <div v-if="item.needs_answer" class="notice__act">
        <UiButton size="sm" :loading="busy" :aria-label="t('notifications.takeOnOf', { what: say('title') })" @click="$emit('take-on')">{{ t('notifications.takeOn') }}</UiButton>
        <RefusalNote :reasons="refusals" />
      </div>
    </div>
    <time class="notice__time" :datetime="item.created_at"><bdi>{{ when(item.created_at) }}</bdi></time>
  </li>
</template>

<style scoped>
.notice { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); align-items: baseline; padding: var(--space-4) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.notice + .notice { border-block-start: 1px solid var(--border); }
.notice--unread { background: var(--brand-50); }
.notice__chip { justify-self: start; }
.notice__body { display: grid; gap: var(--space-1); min-width: 0; }
.notice__body p { margin: 0; }
.notice__title { font-weight: 400; }
.notice--unread .notice__title { font-weight: 500; }
.notice__title a { color: var(--brand-ink); text-decoration-line: underline; }
.notice__text, .notice__quiet { color: var(--text-muted); }
.notice__quiet { font-size: var(--type-1); }
.notice__note { padding: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); background: var(--warning-tint); border-radius: var(--radius-md); }
.notice__act { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: var(--space-2); }
.notice__time { font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
@media (max-width: 720px) {
    .notice { grid-template-columns: minmax(0, 1fr) auto; padding: var(--space-3) var(--space-4); }
    .notice__body { grid-column: 1 / -1; order: 1; }
}
</style>
