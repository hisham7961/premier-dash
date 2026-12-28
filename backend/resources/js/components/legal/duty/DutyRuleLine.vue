<script setup>
/*
 * One rule behind a duty: its name, the version that answered, and the texts that version rests on.
 *
 * A duty goes by its rule's name, so the name is said again only where there is another one to say.
 */
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    rule: { type: Object, required: true },
    /** No other rule asks for this duty, so its answer is the one beside it. */
    alone: { type: Boolean, default: true },
    named: { type: Boolean, default: true },
});

const { t, locale } = useI18n();

const version = ({ version_label: label, effective_from: from }) => (from
    ? t('legal.applies.versionSince', { version: label ?? '', date: formatDate(from, locale.value) })
    : t('legal.duty.version', { version: label ?? '' }));
</script>

<template>
  <div class="rule">
    <router-link v-if="named" :to="rule.version.to" class="rule__name"><bdi>{{ said(rule.title, locale) }}</bdi></router-link>
    <p v-if="!alone" class="rule__line">{{ said(rule.because, locale) }}</p>
    <p class="rule__line">
      <template v-if="named">{{ isolateFigures(version(rule.version)) }}</template>
      <router-link v-else :to="rule.version.to" class="rule__name">{{ isolateFigures(version(rule.version)) }}</router-link>
    </p>
    <p v-for="text in rule.texts" :key="text.source_version_id" class="rule__line">
      <router-link :to="text.to" class="rule__text"><bdi>{{ asWritten(inLocale(text, 'name', locale)) }}</bdi></router-link>
      <bdi v-if="text.article">{{ ' ' }}{{ asWritten(text.article) }}</bdi>
    </p>
  </div>
</template>

<style scoped>
.rule + .rule { margin-block-start: 8px; padding-block-start: 8px; border-block-start: 1px solid var(--border); }
.rule__name { font-size: 13.5px; line-height: 1.7; font-weight: 600; color: var(--brand-ink); text-decoration: none; }
.rule__name:hover { text-decoration: underline; }
.rule__line { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); overflow-wrap: anywhere; }
.rule__text { color: var(--brand-ink); }
</style>
