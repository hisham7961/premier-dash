<script setup>
/*
 * The alerts this person does not get yet, one line for the companies of each account, and what they
 * wait for.
 *
 * It stands above the notices, because without it a quiet list reads as a quiet business.
 */
import UiIcon from '../UiIcon.vue';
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
  <section class="waiting" aria-labelledby="alerts-that-wait">
    <h2 id="alerts-that-wait" class="waiting__name"><UiIcon name="watch" :size="18" />{{ t('notifications.waiting.title') }}</h2>
    <ul>
      <li v-for="(one, index) in waiting" :key="index">
        <p>{{ isolateFigures(inLanguage(one, 'message', locale)) }}</p>
        <p class="waiting__which">{{ t('notifications.waiting.which', { names: named(one.alerts) }) }}</p>
        <!-- Only somebody who may open the page of that account is told its name. -->
        <router-link v-if="one.account" :to="{ path: '/admin/sync', query: { connection: String(one.account.id) } }">
          <bdi>{{ t('notifications.waiting.open', { name: one.account.name }) }}</bdi>
        </router-link>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.waiting { display: grid; grid-template-columns: 9rem minmax(0, 1fr); gap: var(--space-2) var(--space-4); padding: var(--space-5) var(--table-inset); border-block-end: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-body); }
.waiting__name { display: flex; align-self: start; align-items: center; gap: var(--space-2); margin: 0; color: var(--watch); font-size: var(--type-2); font-weight: 400; line-height: var(--leading-body); }
.waiting__name svg { flex: none; }
.waiting ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.waiting p { margin: 0; max-inline-size: 80ch; }
.waiting__which { color: var(--text-3); }
.waiting a { display: inline-flex; align-items: center; min-height: 40px; color: inherit; text-decoration: underline var(--edge); text-underline-offset: 4px; }
@media (max-width: 900px) { .waiting { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-4); } }
</style>
