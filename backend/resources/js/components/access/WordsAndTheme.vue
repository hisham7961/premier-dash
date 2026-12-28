<script setup>
/*
 * The language and the theme somebody reads in, each shown as it will be: a small window in the colours of that theme, and one that
 * begins on the side that language begins. The same two choices the person's menu in the command bar has.
 */
import ChoiceCards from '../ui/ChoiceCards.vue';
import { COLOUR, HUE } from '../../lib/designTokens.js';
import { useUiStore } from '../../stores/ui.js';
import { LOCALES, useI18n } from '../../i18n/index.js';

const ui = useUiStore();
const { t, locale, setLocale } = useI18n();
const languages = LOCALES.map(({ key, label }) => ({ value: key, label }));
const themes = () => ['dark', 'light', 'system'].map((value) => ({ value, label: t(`app.themes.${value}`) }));
const HELLO = { ar: 'مرحباً', en: 'Hello' };

/** The colours of a theme as they are, whichever one the page is in. */
const inks = (theme) => ({
    '--p-page': COLOUR.page[theme], '--p-tile': COLOUR.tile[theme], '--p-body': COLOUR.body[theme], '--p-text': COLOUR.text[theme],
    '--p-lead': COLOUR.tile.dark, '--p-lime': HUE.lime[theme][1], '--p-violet': HUE.violet[theme][1], '--p-teal': HUE.teal[theme][1],
});
const halves = (theme) => (theme === 'system' ? ['dark', 'light'] : [theme]);
</script>

<template>
  <div class="looks">
    <ChoiceCards :model-value="ui.theme" :legend="t('app.theme')" :options="themes()" @update:model-value="ui.setTheme">
      <template #picture="{ option }">
        <svg viewBox="0 0 160 100" class="small" aria-hidden="true">
          <g v-for="(theme, i) in halves(option.value)" :key="theme" :style="[inks(theme), i ? { clipPath: 'polygon(58% 0, 100% 0, 100% 100%, 42% 100%)' } : null]">
            <rect width="160" height="100" class="small__page" /><rect x="142" y="8" width="10" height="84" rx="5" class="small__tile" /><circle cx="147" cy="30" r="3.4" class="small__lime" />
            <path d="M66 17a7 7 0 0 1 7-7h56a7 7 0 0 1 7 7v32a7 7 0 0 1-7 7H73a7 7 0 0 1-7-7z" class="small__lead" /><path d="M74 46v-9M83 46V30M92 46v-6M101 46V26M110 46V34M119 46V22M128 46V31" class="small__bars" />
            <rect x="8" y="10" width="54" height="46" rx="7" class="small__violet" /><rect x="8" y="60" width="78" height="32" rx="7" class="small__tile" /><rect x="90" y="60" width="46" height="32" rx="7" class="small__tile" />
            <path d="M16 72h38M16 81h24" class="small__words" /><path d="M96 84c8 0 8-12 16-12s8 8 18 2" class="small__stream" />
          </g>
        </svg>
      </template>
    </ChoiceCards>
    <ChoiceCards :model-value="locale" :legend="t('app.language')" :options="languages" @update:model-value="setLocale">
      <template #picture="{ option }">
        <span class="page" :dir="option.value === 'ar' ? 'rtl' : 'ltr'" :lang="option.value" aria-hidden="true"><i class="page__rail" /><span class="page__words"><b>{{ HELLO[option.value] }}</b><i /><i /></span></span>
      </template>
    </ChoiceCards>
  </div>
</template>

<style scoped>
.looks { display: grid; gap: var(--space-5); }
.small { display: block; inline-size: 100%; block-size: auto; }
html[dir='ltr'] .small { transform: scaleX(-1); }
.small__page { fill: var(--p-page); }
.small__tile { fill: var(--p-tile); }
.small__lead { fill: var(--p-lead); }
.small__lime { fill: var(--p-lime); }
.small__violet { fill: var(--p-violet); }
.small__bars { stroke: var(--p-violet); stroke-width: 5; stroke-linecap: round; }
.small__words { stroke: var(--p-body); stroke-width: 4; stroke-linecap: round; }
.small__stream { fill: none; stroke: var(--p-teal); stroke-width: 4; stroke-linecap: round; }
.page { display: flex; gap: var(--space-3); block-size: 92px; padding: var(--space-3); background: var(--up); }
.page__rail { inline-size: 14px; border-radius: var(--corner-pill); background: linear-gradient(var(--teal-hue), var(--aqua-hue)); }
.page__words { display: grid; flex: 1; align-content: center; gap: var(--space-2); }
.page__words b { font-size: var(--type-4); line-height: var(--leading-head); }
.page__words i { block-size: 6px; inline-size: 74%; border-radius: var(--corner-pill); background: var(--body); }
.page__words i + i { inline-size: 48%; }
</style>
