<script setup>
/*
 * What was recorded in one field: words, money, a link, other entries.
 *
 * A value kept from this reader says so, one that was erased says that, and one nobody recorded is
 * told apart from both.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import StatusChip from '../../StatusChip.vue';
import { useI18n } from '../../../i18n/index.js';
import { recordPlace, said, toneOf, valueWords } from '../../../lib/compliance.js';

const props = defineProps({
    field: { type: Object, required: true },
    /** `{ value, withheld, erased }` as an entry sends it. */
    line: { type: Object, default: null },
    /** `{ workspace, entity }`: where a value that is another entry is opened. */
    place: { type: Object, required: true },
});

const { t, locale } = useI18n();

const value = computed(() => props.line?.value ?? null);
const none = computed(() => value.value === null || value.value === '' || (Array.isArray(value.value) && value.value.length === 0));
const words = computed(() => valueWords(props.field, value.value, { t, locale: locale.value }));
</script>

<template>
  <span v-if="line?.withheld" class="quiet">{{ t('legal.compliance.withheld') }}</span>
  <span v-else-if="none && line?.erased" class="quiet">{{ t('legal.compliance.erased') }}</span>
  <span v-else-if="none" class="quiet">{{ t('legal.compliance.notRecorded') }}</span>
  <MoneyText v-else-if="field.type === 'amount'" :value="value.amount" :currency="value.currency" />
  <a v-else-if="field.type === 'url'" :href="value" target="_blank" rel="noopener noreferrer" dir="ltr" class="link">{{ value }}</a>
  <p v-else-if="field.type === 'note'" class="note" dir="auto">{{ value }}</p>
  <ul v-else-if="field.type === 'records'" class="list">
    <li v-for="one in value" :key="one.id">
      <router-link :to="recordPlace(place.workspace, one.module, one.id, place.entity)" class="link"><bdi>{{ said(one, locale) }}</bdi></router-link>
      <StatusChip v-if="one.standing !== 'current'" :tone="toneOf(one.standing)" :label="said(one, locale, 'standing_label')" />
    </li>
  </ul>
  <ul v-else-if="words.length > 1" class="list list--words">
    <li v-for="word in words" :key="word"><bdi>{{ word }}</bdi></li>
  </ul>
  <bdi v-else>{{ words[0] }}</bdi>
</template>

<style scoped>
.quiet { color: var(--text-muted); }
.note { margin: 0; white-space: pre-line; line-height: var(--leading-read); }
/* It stands under the name of its field, whichever way its own words run. */
html[dir='rtl'] .note { text-align: right; }
.list { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.list li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.link { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
</style>
