<script setup>
/*
 * What wants somebody: the reader's own work first, then what is late, has run out or waits for a
 * decision anywhere among the companies.
 */
import { computed } from 'vue';
import DueDay from '../DueDay.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine, periodName, said } from '../../../lib/legalDuty.js';

const props = defineProps({
    /** The `today` block of the answer: `{ items, waiting, link }`. */
    today: { type: Object, default: null },
    /** The `attention` block: `{ rows, none }`. */
    attention: { type: Object, default: null },
});

const { t, locale } = useI18n();

const yours = computed(() => (props.today?.items ?? []).map((item) => ({
    key: item.key,
    title: item.is_title_withheld ? t('legal.calendar.withheld') : said(item.title, locale.value),
    // Work that is about no record is read where it is listed.
    to: item.link ?? `${props.today.link}?task=${item.id}`,
    about: inOneLine([
        said(item.what ?? item.kind, locale.value),
        item.about && t('legal.inbox.forDuty', { duty: asWritten(said(item.about, locale.value)) }),
        item.period_key && periodName(item.period_key, { t, locale: locale.value }),
        asWritten(inLocale(item.entity, 'name', locale.value) ?? ''),
    ], locale.value),
    on: item.on,
    left: item.days_left,
})));

const wanted = computed(() => (props.attention?.rows ?? []).map((row) => ({
    key: row.key,
    said: said(row.said, locale.value),
    about: said(row.about, locale.value),
    late: row.pressing === 'late',
    to: row.link,
    companies: row.companies.map((company) => ({
        id: company.id,
        to: company.link,
        name: inLocale(company, 'name', locale.value),
        count: row.companies.length > 1 ? formatNumber(company.count, { locale: locale.value }) : null,
    })),
})));
</script>

<template>
  <TileGrid :aria-label="t('legal.tower.needsYou')" role="group">
    <Tile v-if="today" :title="t('legal.tower.yours')" :wide="attention ? 6 : 12">
      <p v-if="yours.length === 0" class="quiet">{{ t('legal.tower.yoursNone') }}</p>
      <ul v-else class="list">
        <li v-for="item in yours" :key="item.key" class="row">
          <div class="row__what">
            <OpenableName :to="item.to" class="row__name"><bdi>{{ item.title }}</bdi></OpenableName>
            <p class="quiet">{{ isolateFigures(item.about) }}</p>
          </div>
          <p class="row__when"><DueDay :on="item.on" :left="item.left" :soon="7">{{ t('legal.calendar.noDate') }}</DueDay></p>
        </li>
      </ul>
      <template v-if="yours.length > 0" #foot><router-link :to="today.link" class="all">{{ t('legal.tower.yoursAll') }}</router-link></template>
    </Tile>

    <Tile v-if="attention" :title="t('legal.tower.across')" :wide="today ? 6 : 12">
      <ul v-if="wanted.length > 0" class="list">
        <li v-for="row in wanted" :key="row.key" class="row">
          <div class="row__what">
            <p class="row__name" :class="{ 'row__name--late': row.late }">
              <router-link v-if="row.to" :to="row.to">{{ isolateFigures(row.said) }}</router-link>
              <template v-else>{{ isolateFigures(row.said) }}</template>
            </p>
            <p v-if="row.about" class="quiet">{{ isolateFigures(row.about) }}</p>
            <ul v-if="row.companies.length > 0" class="whose">
              <li v-for="company in row.companies" :key="company.id">
                <router-link :to="company.to"><bdi>{{ company.name }}</bdi></router-link>
                <span v-if="company.count" class="figures">{{ company.count }}</span>
              </li>
            </ul>
          </div>
        </li>
      </ul>
      <p v-if="attention.none" class="quiet">{{ said(attention.none, locale) }}</p>
    </Tile>
  </TileGrid>
</template>

<style scoped>
.list, .whose { margin: 0; padding: 0; list-style: none; }
.list { display: grid; gap: var(--space-4); }
.row { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.row__what { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.row p { margin: 0; line-height: var(--leading-body); }
.row__name { font-size: var(--type-2); color: var(--text); }
.row__name a { color: inherit; }
/* What is late is marked at its start, so that it is found without a red sentence on every other line. */
.row__name--late::before { content: ''; display: inline-block; inline-size: var(--space-2); block-size: var(--space-2); margin-inline-end: var(--space-2); border-radius: var(--corner-pill); background: var(--critical); }
.row .row__when { flex: none; text-align: end; font-size: var(--type-1); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.list + .quiet { margin-block-start: var(--space-4); }
.whose { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.whose li { display: inline-flex; gap: var(--space-2); }
.whose a { color: var(--text-2); }
.all { font-size: var(--type-1); color: var(--text-2); }
</style>
