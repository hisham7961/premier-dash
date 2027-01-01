<script setup>
/*
 * What a request for approval is about, in the server's own words: what, whose, for when, which version
 * and which figures. It is drawn from what was signed, so nothing here adds to it.
 */
import MoneyText from '../MoneyText.vue';
import OpenableName from '../OpenableName.vue';
import { formatDate, formatNumber } from '../../lib/format.js';
import { inLanguage } from '../../lib/legalRisk.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `{ label: {en, ar}, kind, … }` for each line, as `LegalApprovalController::show` sends them. */
    lines: { type: Array, required: true },
});

const { t, locale } = useI18n();
const say = (words) => inLanguage(locale.value, words?.en, words?.ar) ?? '';
const day = (value) => formatDate(value, locale.value);

/** No last day is said, because what has none holds until somebody ends it. */
const span = ({ from, to }) => (from && to
    ? t('legal.record.heldBetween', { from: day(from), to: day(to) })
    : from ? t('legal.approval.withNoEnd', { from: day(from) }) : t('legal.record.heldUntil', { on: day(to) }));
</script>

<template>
  <dl class="about">
    <div v-for="(line, at) in lines" :key="at" class="about__row">
      <dt>{{ say(line.label) }}</dt>
      <dd>
        <MoneyText v-if="line.kind === 'money'" :value="line.amount" :currency="line.currency" :decimals="line.decimals" />
        <span v-else-if="line.kind === 'count'" class="figures">{{ formatNumber(line.count, { locale }) }}</span>
        <span v-else-if="line.kind === 'day'" class="figures">{{ isolateFigures(day(line.on)) }}</span>
        <span v-else-if="line.kind === 'days'" class="figures">{{ isolateFigures(span(line)) }}</span>
        <ul v-else-if="line.kind === 'list'">
          <li v-for="(one, index) in line.items" :key="index">
            <OpenableName v-if="one.href" :to="one.href"><bdi>{{ isolateFigures(say(one)) }}</bdi></OpenableName>
            <bdi v-else>{{ isolateFigures(say(one)) }}</bdi>
          </li>
          <li v-if="line.more" class="about__more">{{ isolateFigures(t('legal.approval.andMore', { n: formatNumber(line.more, { locale }) })) }}</li>
        </ul>
        <p v-else-if="line.kind === 'typed'"><bdi>{{ say(line.text) }}</bdi></p>
        <OpenableName v-else-if="line.href" :to="line.href"><bdi>{{ isolateFigures(say(line.text)) }}</bdi></OpenableName>
        <bdi v-else>{{ isolateFigures(say(line.text)) }}</bdi>
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.about { container-type: inline-size; display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.about__row { display: grid; gap: 0 var(--space-5); }
.about dt { font-size: var(--type-1); color: var(--text-3); }
.about dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
/* The first line is what the request is about, and is read before any other. */
.about__row:first-child dd { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
/* What somebody wrote, in the direction and the lines they wrote it in. */
.about p { margin: 0; white-space: pre-line; }
.about ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.about__more { color: var(--text-3); }
@container (min-width: 28rem) { .about__row { grid-template-columns: minmax(7rem, 1fr) minmax(0, 2.4fr); align-items: baseline; } }
/* A list of six and more is read down two columns where the answer stands beside it, so that it is no taller; in a hand it keeps the whole line. */
@container (min-width: 28rem) {
  .about ul:has(> :nth-child(6)) { display: block; columns: 2 8.5rem; column-gap: var(--space-4); }
  .about ul:has(> :nth-child(6)) > li { break-inside: avoid; padding-block-end: var(--space-1); }
}
</style>
