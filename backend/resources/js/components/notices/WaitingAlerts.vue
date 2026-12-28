<script setup>
/*
 * The alerts this person does not get yet, one line for the companies of each account, and what they
 * wait for.
 *
 * It stands above the notices, because without it a quiet list reads as a quiet business.
 */
import PageSection from '../PageSection.vue';
import { isolateFigures } from '../figureText.js';
import { formatList } from '../../lib/format.js';
import { inLanguage } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `meta.waiting` of `GET /notifications`. */
    waiting: { type: Array, required: true },
});

const { t, locale } = useI18n();

const named = (alerts) => formatList(alerts.map((alert) => inLanguage(alert, 'name', locale.value)), locale.value);
</script>

<template>
  <PageSection :title="t('notifications.waiting.title')">
    <ul class="waiting">
      <li v-for="(one, index) in waiting" :key="index">
        <p>{{ isolateFigures(inLanguage(one, 'message', locale)) }}</p>
        <p class="waiting__which">{{ t('notifications.waiting.which', { names: named(one.alerts) }) }}</p>
        <!-- Only somebody who may open the page of that account is told its name. -->
        <router-link v-if="one.account" :to="{ path: '/admin/sync', query: { connection: String(one.account.id) } }">
          <bdi>{{ t('notifications.waiting.open', { name: one.account.name }) }}</bdi>
        </router-link>
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.waiting { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); background: var(--surface); border-radius: var(--radius-lg); }
.waiting li { padding: var(--space-3) var(--space-5); }
.waiting li + li { border-block-start: 1px solid var(--border); }
.waiting p { margin: 0; max-inline-size: 90ch; }
.waiting__which { color: var(--text-muted); }
.waiting a { color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 720px) { .waiting li { padding: var(--space-3) var(--space-4); } }
</style>
