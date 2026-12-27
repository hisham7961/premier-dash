<script setup>
/*
 * What wants somebody: the reader's own work first, then what is late, has run out or waits for a
 * decision anywhere among the companies.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { howFar, inOneLine, periodName, said } from '../../../lib/legalDuty.js';

const props = defineProps({
    /** The `today` block of the answer: `{ items, waiting, link }`. */
    today: { type: Object, default: null },
    /** The `attention` block: `{ rows, none }`. */
    attention: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();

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
    when: item.on ? howFar(item.days_left, { t, tn }) : t('legal.calendar.noDate'),
    late: item.due.code === 'overdue',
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
  <PageSection :title="t('legal.tower.needsYou')">
    <div class="wants">
      <section v-if="today" class="wants__part" :aria-label="t('legal.tower.yours')">
        <h3 class="wants__head">{{ t('legal.tower.yours') }}</h3>
        <p v-if="yours.length === 0" class="wants__quiet">{{ t('legal.tower.yoursNone') }}</p>
        <ul v-else class="wants__list">
          <li v-for="item in yours" :key="item.key" class="wants__row">
            <div class="wants__what">
              <router-link :to="item.to" class="wants__name"><bdi>{{ item.title }}</bdi></router-link>
              <p class="wants__line">{{ isolateFigures(item.about) }}</p>
            </div>
            <p class="wants__when figures" :class="{ 'wants__when--late': item.late }">{{ isolateFigures(item.when) }}</p>
          </li>
        </ul>
        <router-link v-if="yours.length > 0" :to="today.link" class="wants__all">{{ t('legal.tower.yoursAll') }}</router-link>
      </section>

      <section v-if="attention" class="wants__part" :aria-label="t('legal.tower.across')">
        <h3 class="wants__head">{{ t('legal.tower.across') }}</h3>
        <ul v-if="wanted.length > 0" class="wants__list">
          <li v-for="row in wanted" :key="row.key" class="wants__row">
            <div class="wants__what">
              <p class="wants__said" :class="{ 'wants__said--late': row.late }">
                <router-link v-if="row.to" :to="row.to">{{ isolateFigures(row.said) }}</router-link>
                <template v-else>{{ isolateFigures(row.said) }}</template>
              </p>
              <p v-if="row.about" class="wants__line">{{ isolateFigures(row.about) }}</p>
              <ul v-if="row.companies.length > 0" class="wants__whose">
                <li v-for="company in row.companies" :key="company.id">
                  <router-link :to="company.to"><bdi>{{ company.name }}</bdi></router-link>
                  <span v-if="company.count" class="figures">{{ company.count }}</span>
                </li>
              </ul>
            </div>
          </li>
        </ul>
        <p v-if="attention.none" class="wants__quiet">{{ said(attention.none, locale) }}</p>
      </section>
    </div>
  </PageSection>
</template>

<style scoped>
.wants {
    display: grid;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.wants__part { min-width: 0; padding: var(--space-4); }
.wants__part + .wants__part { border-block-start: 1px solid var(--border); }
.wants__head { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-muted); }
.wants__list, .wants__whose { margin: 0; padding: 0; list-style: none; }
.wants__row { display: flex; align-items: flex-start; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); }
.wants__row + .wants__row { border-block-start: 1px solid var(--border); }
.wants__what { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.wants__what p { margin: 0; line-height: var(--leading-body); }
.wants__name { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.wants__said { font-size: var(--type-1); color: var(--text); }
.wants__said--late { font-weight: 500; }
.wants__said a { color: inherit; }
.wants__name:hover, .wants__whose a:hover { text-decoration: underline; }
.wants__line { font-size: var(--type-1); color: var(--text-muted); }
.wants__when { flex: none; margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.wants__when--late { font-weight: 500; color: var(--danger-text); }
.wants__whose { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.wants__whose li { display: inline-flex; gap: var(--space-2); }
.wants__whose a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.wants__quiet { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.wants__all { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }

@media (min-width: 900px) {
    .wants { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .wants__part { padding: var(--space-4) var(--space-5); }
    .wants__part + .wants__part { border-block-start: 0; border-inline-start: 1px solid var(--border); }
    .wants__part:only-child { grid-column: 1 / -1; }
}
</style>
