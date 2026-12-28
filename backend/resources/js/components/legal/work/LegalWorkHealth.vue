<script setup>
/*
 * Whether the legal work is running: what is counted every hour, the number somebody is told from and
 * who that is, and the work that gave up after its last try.
 *
 * What cannot be counted says so. A nought would say that all is well.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { admin } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`admin.errors.legalWork.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const watched = useResource((signal) => admin.legalWork(signal), { immediate: true });
/* What has reached its limit is read first; after it the order the server gives. */
const rows = computed(() => [...(watched.data.value?.data ?? [])].sort((a, b) => Number(Boolean(b.over)) - Number(Boolean(a.over))));
const days = computed(() => watched.data.value?.meta.days ?? 0);

/** What is counted, whose it is, and who is told from which number: all of it about the name, so all of it under the name. */
const about = (row) => [
    said(row.counts, locale.value),
    row.of_your_entities && row.none_because === null ? words('yours') : null,
    words('tells', { who: said(row.told_to, locale.value), from: number(row.told_from) }),
].filter(Boolean);

const gaveUp = computed(() => (watched.data.value?.gave_up ?? []).map((one) => ({
    key: `${one.work.key}:${one.on}`,
    name: said(one.work, locale.value),
    about: [`${tn('admin.errors.legalWork.times', one.times)}. ${words('last', { when: formatDateTime(one.last_at, locale.value) })}.`],
})));
</script>

<template>
  <Sheet :title="words('title')" :notes="[words('subtitle')]">
    <SheetPart :title="words('what')">
      <ResourceState :resource="watched" :rows="5">
        <ul class="watched">
          <li v-for="row in rows" :key="row.key">
            <p class="watched__name">{{ said(row.name, locale) }}</p>
            <p class="watched__now" :class="{ 'watched__now--over': row.over }">
              <span v-if="row.count === null" class="quiet">{{ words(row.none_because === 'withheld' ? 'withheld' : 'cannotBeCounted') }}</span>
              <template v-else><FigureText :value="row.count" kind="count" /><span v-if="row.over" class="watched__over">{{ words('over') }}</span></template>
            </p>
            <p v-for="line in about(row)" :key="line" class="watched__about quiet">{{ line }}</p>
          </li>
        </ul>
      </ResourceState>
    </SheetPart>
    <SheetPart v-if="watched.isReady.value" :title="words('gaveUp')" :note="tn(gaveUp.length > 0 ? 'admin.errors.legalWork.gaveUpBody' : 'admin.errors.legalWork.nobodyGaveUp', days)">
      <RowList v-if="gaveUp.length > 0" :rows="gaveUp" bare />
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.watched { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.watched li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); }
.watched p { margin: 0; line-height: var(--leading-body); }
.watched__name { font-weight: 500; }
.watched__now { text-align: end; }
.watched__now--over { color: var(--critical); }
.watched__over { display: block; font-size: var(--type-1); }
.watched__about { grid-column: 1; }
.quiet { font-size: var(--type-1); color: var(--text-3); }
</style>
