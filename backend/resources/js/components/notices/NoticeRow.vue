<script setup>
/*
 * One notice: what it says, where that can be read, and who has taken it on.
 *
 * Reading it is not answering it. A notice nobody has read yet carries a mark before it and a heavier name. A matter that waits for somebody says so until one of those who
 * were told takes it on, and then says who.
 *
 * `follows` stands on a notice that says the same as the one straight over it: the name is not written twice, and what differs is the way in.
 */
import { computed } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import RefusalNote from '../legal/RefusalNote.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { isolateFigures } from '../figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateTime, formatTime } from '../../lib/format.js';
import { inLanguage, NOTICE_TONES, pageOf } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    item: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    follows: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['open', 'take-on']);

const { t, locale } = useI18n();
const router = useRouter();

const say = (field) => inLanguage(props.item, field, locale.value);
const page = computed(() => pageOf(props.item, router));
const when = (date) => formatDateTime(date, locale.value);
const severity = computed(() => props.item.severity ?? 'info');
/** A notice for information is the usual one, and says no more of itself than whoever hears the page needs. */
const isUsual = computed(() => (NOTICE_TONES[severity.value] ?? 'info') === 'info');
const kind = computed(() => t(`notifications.severities.${severity.value}`, {}, severity.value));
</script>

<template>
  <li class="notice" :class="{ 'notice--unread': !item.read_at, 'notice--asks': item.needs_answer, 'notice--follows': follows }">
    <time class="notice__time" :datetime="item.created_at" :title="when(item.created_at)"><bdi>{{ formatTime(item.created_at, locale) }}</bdi></time>
    <div class="notice__body">
      <p v-if="isUsual || follows" class="sr-only">{{ kind }}</p>
      <div class="notice__head">
        <StatusChip v-if="!isUsual && !follows" class="notice__kind" :tone="NOTICE_TONES[severity]" :label="kind" />
        <p class="notice__title">
          <component :is="page ? RouterLink : 'span'" v-bind="page ? { to: page, onClick: (event) => $emit('open', event) } : {}">
            <bdi :class="{ 'sr-only': follows }">{{ say('title') }}</bdi>
            <template v-if="follows">{{ ' ' }}<span>{{ isolateFigures(say('body')) }}</span></template>
          </component>
          <span v-if="!item.read_at" class="sr-only">{{ t('notifications.isUnread') }}</span>
        </p>
      </div>
      <p v-if="!follows" class="notice__text">{{ isolateFigures(say('body') ?? '') }}</p>
      <!-- An alert whose limit could not be applied says so on its own face: held back in silence,
           it would read as nothing having happened. -->
      <p v-if="item.data?.threshold_applied === false" class="notice__note"><UiIcon name="watch" :size="16" />{{ item.data.threshold_note }}</p>
      <p v-if="item.level > 1" class="notice__quiet">{{ t('notifications.raised') }}</p>
      <p v-else-if="item.data?.asked_first" class="notice__quiet">{{ t('notifications.askedFirst') }}</p>
      <p v-if="item.acknowledged_by" class="notice__quiet">{{ isolateFigures(t('notifications.takenOn', { name: asWritten(item.acknowledged_by), date: when(item.acknowledged_at) })) }}</p>
    </div>
    <div v-if="item.needs_answer" class="notice__act">
      <UiButton :loading="busy" :aria-label="t('notifications.takeOnOf', { what: say('title') })" @click="$emit('take-on')">{{ t('notifications.takeOn') }}</UiButton>
      <RefusalNote :reasons="refusals" />
    </div>
  </li>
</template>

<style scoped>
.notice { position: relative; display: grid; grid-template-columns: 3.5rem minmax(0, 64ch) minmax(0, 1fr); gap: var(--space-1) var(--space-4); align-items: start; padding: var(--space-2) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
/* A matter that waits for somebody is known by the step beside its words, not at the far end of the line, and has more room around it: the rows lie on one ground. */
.notice--asks { padding-block: var(--space-3); }
.notice__body { display: grid; gap: var(--space-1); min-width: 0; }
.notice__body p { margin: 0; }
/* How grave it is stands behind the name, and is heard before it: the names begin on one line with their time. */
.notice__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.notice__kind { order: 1; }
.notice__title { font-size: var(--type-2); overflow-wrap: anywhere; }
/* Its name stands over it once, so what differs is read in one line. */
.notice--follows { padding-block: 0; }
.notice--follows.notice--unread::before { inset-block-start: 0.7em; }
.notice--follows .notice__title { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.notice--unread:not(.notice--follows) .notice__title { font-weight: var(--weight-name); }
.notice__title a { color: inherit; text-decoration: none; }
/* The whole notice is the way to its page; what can be pressed on it lies above that. */
.notice__title a { position: static; }
.notice__title a::after { content: ''; position: absolute; inset: 0; border-radius: var(--corner-inner); }
.notice:has(a:hover) { border-radius: var(--corner-inner); background: var(--up); }
.notice__title a:hover { text-decoration: underline; }
.notice__text { color: var(--text-2); overflow-wrap: anywhere; }
.notice__quiet { color: var(--text-3); }
.notice__note { display: flex; align-items: baseline; gap: var(--space-2); color: var(--watch); }
.notice__act { position: relative; z-index: 1; display: grid; justify-items: start; gap: var(--space-2); }
.notice__time { position: relative; line-height: calc(var(--type-2) * var(--leading-body)); color: var(--text-3); font-variant-numeric: tabular-nums; }
.notice--unread .notice__time { color: var(--text); }
.notice--unread::before { content: ''; position: absolute; inset-block-start: 1.35em; inset-inline-start: calc(-1 * var(--space-1)); width: 6px; height: 6px; border-radius: var(--corner-pill); background: var(--signal-ink); }
.notice--asks.notice--unread::before { inset-block-start: 1.7em; }
/* Where there is no room for a third column, the step and what is said of it stand under the words. */
@media (max-width: 1100px) {
    .notice { grid-template-columns: 3.5rem minmax(0, 1fr); }
    .notice__act { grid-column: 2; margin-block-start: var(--space-2); }
}
@media (max-width: 640px) {
    .notice { grid-template-columns: 3rem minmax(0, 1fr); column-gap: var(--space-2); padding-inline: var(--space-2) 0; }
}
</style>
