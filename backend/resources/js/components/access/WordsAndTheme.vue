<script setup>
/* The language and the theme somebody reads in. The same two choices the person's menu in the command bar has. */
import SegmentedTabs from '../SegmentedTabs.vue';
import { useUiStore } from '../../stores/ui.js';
import { LOCALES, useI18n } from '../../i18n/index.js';

const ui = useUiStore();
const { t, locale, setLocale } = useI18n();
const languages = LOCALES.map(({ key, label }) => ({ value: key, label }));
const themes = () => ['dark', 'light', 'system'].map((value) => ({ value, label: t(`app.themes.${value}`) }));
</script>

<template>
  <div class="looks">
    <div class="looks__one"><span class="looks__name">{{ t('app.language') }}</span><SegmentedTabs :model-value="locale" :options="languages" :aria-label="t('app.language')" @update:model-value="setLocale" /></div>
    <div class="looks__one"><span class="looks__name">{{ t('app.theme') }}</span><SegmentedTabs :model-value="ui.theme" :options="themes()" :aria-label="t('app.theme')" @update:model-value="ui.setTheme" /></div>
  </div>
</template>

<style scoped>
.looks { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); }
.looks__one { display: grid; gap: var(--space-2); }
.looks__name { font-size: var(--type-1); color: var(--text-3); }
</style>
