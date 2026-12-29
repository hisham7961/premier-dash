<script setup>
/* The reader's own work of the center, the day that presses first at the top. What waits among the companies is `Waits`. */
import { computed } from 'vue';
import DueDay from '../DueDay.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, periodName, said } from '../../../lib/legalDuty.js';

const props = defineProps({
    /** The `today` block of the answer: `{ items, waiting, link }`. */
    today: { type: Object, default: null },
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
</script>

<template>
  <Tile :title="t('legal.tower.yours')" :wide="7">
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
</template>

<style scoped>
.list { margin: 0; padding: 0; list-style: none; }
.list { display: grid; gap: var(--space-4); }
.row { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.row__what { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.row p { margin: 0; line-height: var(--leading-body); }
.row__name { font-size: var(--type-2); color: var(--text); }
.row__name a { color: inherit; }
.row .row__when { flex: none; text-align: end; font-size: var(--type-1); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.list + .quiet { margin-block-start: var(--space-4); }
.all { font-size: var(--type-1); color: var(--text-2); }
</style>
