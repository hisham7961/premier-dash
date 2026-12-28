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
.about { margin: 0; border-block-start: 1px solid var(--border); }
.about__row {
    display: grid;
    grid-template-columns: minmax(7rem, 1fr) minmax(0, 2.4fr);
    gap: var(--space-1) var(--space-4);
    padding-block: var(--space-2);
    border-block-end: 1px solid var(--border);
}
.about dt { color: var(--text-muted); }
.about dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
/* What somebody wrote, in the direction and the lines they wrote it in. */
.about p { margin: 0; white-space: pre-line; }
.about ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.about__more { color: var(--text-muted); }
@media (max-width: 520px) { .about__row { grid-template-columns: minmax(0, 1fr); } }
</style>
