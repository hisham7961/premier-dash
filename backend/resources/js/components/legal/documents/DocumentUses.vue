<script setup>
/*
 * What rests on this paper, in whichever of its versions: replacing one leaves whatever was judged on
 * it standing on the old text. A part this account may not open is counted and not named.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { together } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const uses = computed(() => props.document.relied_on_for?.entries ?? []);
const withheld = computed(() => props.document.relied_on_for?.withheld ?? 0);

const sortOf = (use) => together([inLocale(use, 'sort', locale.value), inLocale(use, 'area', locale.value)], locale.value);
const nameOf = (use) => together([inLocale(use, 'title', locale.value), use.period], locale.value);
const on = (use) => t('legal.compliance.evidence.addedOn', { date: formatDate(use.on, locale) });
const otherVersion = (use) => t('legal.document.restsOn.otherVersion', { n: formatNumber(use.version, { locale: locale.value }) });
</script>

<template>
  <PageSection v-if="uses.length > 0 || withheld > 0" :title="t('legal.document.restsOn.title')">
    <ul class="uses">
      <li v-for="use in uses" :key="use.key">
        <span class="quiet">{{ sortOf(use) }}</span>
        <router-link v-if="use.page" :to="use.page">{{ nameOf(use) }}</router-link>
        <span v-else class="uses__name">{{ nameOf(use) }}</span>
        <span v-if="use.on" class="quiet">{{ isolateFigures(on(use)) }}</span>
        <span v-if="use.accepted === false" class="quiet">{{ t('legal.document.restsOn.waiting') }}</span>
        <span v-if="use.document_id !== document.id && use.version !== null" class="uses__other">{{ isolateFigures(otherVersion(use)) }}</span>
      </li>
      <li v-if="withheld > 0" class="quiet">{{ isolateFigures(tn('legal.document.restsOn.withheld', withheld)) }}</li>
    </ul>
  </PageSection>
</template>

<style scoped>
.uses { display: grid; margin: 0; padding: 0; list-style: none; font-size: 14px; line-height: 1.7; }
.uses li { display: grid; min-width: 0; padding-block: 9px; border-block-end: 1px solid var(--border); }
.uses li:last-child { border-block-end: 0; }
.uses a { font-weight: 600; color: var(--brand-ink); overflow-wrap: anywhere; }
.uses__name { font-weight: 600; overflow-wrap: anywhere; }
.quiet { font-size: 13px; color: var(--text-muted); overflow-wrap: anywhere; }
.uses__other { font-size: 13px; color: var(--warning-text); }
</style>
