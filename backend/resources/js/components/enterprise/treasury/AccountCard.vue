<script setup>
/*
 * One account at a bank, as a line of what leads the page: what can be used of it today in each currency, over a bar of what the
 * bank booked, with what is held back at its end, the day the bank told it, and its journal of the books. The bar is of its own
 * account alone: two accounts in two currencies have no measure in common.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ account: { type: Object, required: true }, may: { type: Boolean, default: false }, hasJournals: { type: Boolean, default: false } });
defineEmits(['restrict', 'connect']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.treasury.${key}`, values);
const day = (on) => formatDate(on, locale.value);

/** How much of what is booked can be used, of a hundred; nothing where one of the two is not known. */
const share = (one) => (isAvailable(one.free) && isAvailable(one.booked) && Number(one.booked.value) > 0 ? Math.min(100, Math.max(0, (Number(one.free.value) / Number(one.booked.value)) * 100)) : null);
const isMissing = ({ missing }) => isAvailable(missing) && Number(missing.value) > 0;
</script>

<template>
  <article class="account" :aria-label="account.name">
    <header class="account__head">
      <h3><bdi>{{ account.name }}</bdi></h3>
      <div v-if="may" class="account__acts">
        <UiButton size="sm" variant="secondary" @click="$emit('restrict')">{{ word('restrict.act') }}</UiButton>
        <UiButton v-if="hasJournals" size="sm" variant="ghost" @click="$emit('connect')">{{ word(account.journal ? 'journal.change' : 'journal.act') }}</UiButton>
      </div>
    </header>
    <p v-if="account.left_out" class="note">{{ sentenceOf(account.left_out.title, locale) }}</p>
    <p v-if="account.holds.length === 0" class="note">{{ word('neverTold') }}</p>
    <div v-for="one in account.holds" :key="one.currency" class="holds">
      <p class="holds__free"><ViewFigure :metric="one.free" /></p>
      <span v-if="share(one) !== null" class="holds__bar" aria-hidden="true"><i :style="{ inlineSize: `${share(one)}%` }"><Stretch hue="azure" :look="one.free.state === 'estimated' ? 'open' : 'full'" :round="0" /></i></span>
      <dl>
        <div><dt>{{ word('booked') }}</dt><dd><ViewFigure :metric="one.booked" /></dd></div>
        <div><dt>{{ word('restricted') }}</dt><dd><ViewFigure :metric="one.restricted" /></dd></div>
        <div v-if="isMissing(one)" class="holds__missing"><dt>{{ word('missing') }}</dt><dd><ViewFigure :metric="one.missing" /></dd></div>
        <div><dt>{{ word('day') }}</dt><dd>{{ one.day ? day(one.day) : word('neverTold') }}</dd></div>
      </dl>
    </div>
    <p v-if="account.journal" class="note">{{ isolateFigures(word('isJournal', { name: account.journal.name ?? account.journal.key })) }} <span v-if="account.journal.in_the_books" class="books">{{ word('inTheBooks') }}: <ViewFigure :metric="account.journal.in_the_books" /></span></p>
    <p v-else-if="hasJournals" class="note">{{ word('noJournal') }}</p>
  </article>
</template>

<style scoped>
.account { display: grid; gap: var(--space-2); padding-block: var(--space-4); }
.account + .account { border-block-start: 1px solid var(--border); }
.account__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.account h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.account__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.holds { display: grid; gap: var(--space-2); }
.holds p { margin: 0; }
.holds__free { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
/* What can be used is money in hand; the rest of what is booked is held back. */
.holds__bar { display: block; block-size: 16px; overflow: hidden; background: var(--amber-hue); border-radius: var(--corner-mark); }
.holds__bar i { display: block; block-size: 100%; position: relative; background: var(--surface); }
.holds dl { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; font-size: var(--type-1); }
.holds dl > div { display: flex; gap: var(--space-2); }
.holds dt, .note { color: var(--text-muted); }
.holds dd { margin: 0; }
.holds__missing dd { font-weight: var(--weight-name); color: var(--danger-text); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.books { white-space: nowrap; }
@media (max-width: 560px) { .holds__free { font-size: var(--type-5); } .books { white-space: normal; } }
</style>
