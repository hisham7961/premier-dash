<script setup>
/*
 * The towers of all offices of the reader under each other: of each its open work along the stations of its way, what is wrong and
 * what waits there. Each number is the one the tower of its office tells and leads to its list there. Nothing is added up over two
 * offices, and an office whose counts are not known says so in their place.
 */
import { computed } from 'vue';
import CountLinks from './CountLinks.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import Tile from '../../layout/Tile.vue';
import TablePager from '../../TablePager.vue';
import UiIcon from '../../UiIcon.vue';
import WorkWay from './WorkWay.vue';
import { asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { besideIn, clockOf, clockStands, listOf, waitsForSomebody, waitsForYou, wrongIn } from '../../../lib/workforce/ops.js';
import { digitsFor } from '../../../lib/workforce/cost.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.beside.${key}`, words);
const list = useWorkforceList((ask, params) => ask('/tower', params), [], { of: 'mine' });
const now = computed(() => list.resource.data.value?.data ?? null);
const meta = computed(() => list.resource.data.value?.meta ?? null);
/** The clock of the server is one for all of them: while it stands no number of what is wrong can be trusted. */
const stands = computed(() => clockStands(now.value.clock, t, locale.value));
/** What has its station on the way of the work is not said again beside it. */
const offTheWay = (some) => some.filter(({ key }) => !['work.stuck', 'work.needs_answer', 'work.needs_approval'].includes(key));
const rows = computed(() => now.value.offices.map((office) => ({
    ...office, called: asWritten(inLocale(office, 'name', locale.value)), to: `/workforce/tower?office=${office.id}`,
    ...(office.counts === null ? {} : { wrong: offTheWay(wrongIn(office.counts)), yours: [...waitsForYou(office.counts), ...offTheWay(waitsForSomebody(office.counts))], beside: besideIn(office.counts) }),
})));
const digits = ({ total, actual, estimated, held }) => digitsFor(total, actual, estimated, held);

useWhileUnderWay(() => now.value !== null, () => list.resource.again(), 60000);
</script>

<template>
  <ResourceState :resource="list.resource" :rows="8">
    <div v-if="now" class="towers">
      <p v-if="stands" class="towers__stands" role="alert"><UiIcon name="alert" :size="20" />{{ isolateFigures(stands) }}</p>
      <p v-if="rows.length === 0" class="quiet">{{ word('none') }}</p>
      <Tile v-for="(row, at) in rows" :key="row.id" :title="row.called" :period="inOneLine([row.kind === 'group' ? word('group') : null, clockOf(row.zone, locale)], locale)" :to="row.to" :rank="at === 0 ? 'lead' : null" :wide="12">
        <p v-if="row.held" class="held">{{ word(`held.${row.held.scope}.${row.held.kind}`) }} <SinceWhen :since="row.held.since" :zone="row.zone" /></p>
        <p v-if="row.why" class="unknown">{{ saidIn(row.why, locale) }}</p>
        <div v-else class="office">
          <div class="office__work">
            <p class="office__open"><router-link :to="listOf('work.open', row.id)"><strong class="num">{{ formatNumber(row.counts.work.open, { locale }) }}</strong> {{ t('workforce.ops.counts.work.open') }}</router-link></p>
            <WorkWay :counts="row.counts" :office="row.id" small />
          </div>
          <section :aria-label="word('wrong')">
            <CountLinks v-if="row.wrong.length > 0" :counts="row.wrong" :office="row.id" small />
            <p v-else-if="stands" class="quiet">{{ word('notKnown') }}</p>
            <p v-else-if="row.counts.work.stuck === 0" class="well"><UiIcon name="check" :size="18" />{{ word('nothingWrong') }}</p>
          </section>
          <section :aria-label="word('yours')">
            <CountLinks v-if="row.yours.length > 0" :counts="row.yours" :office="row.id" small />
            <p v-else class="quiet">{{ t('workforce.ops.tower.nothingYours') }}</p>
          </section>
        </div>
        <template #foot>
          <p class="beside">
            <template v-if="!row.why"><router-link v-for="one in row.beside" :key="one.key" :to="listOf(one.key, row.id)"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong> <span>{{ t(`workforce.ops.counts.${one.key}`) }}</span></router-link></template>
            <span v-if="row.why">{{ word('cost') }} {{ word('notKnown') }}</span>
            <span v-else-if="row.cost_today === null">{{ word('cost') }} {{ saidIn(row.cost_why, locale) }}</span>
            <template v-else>
              <OpenableLink :to="`/workforce/costs?office=${row.id}`"><span>{{ word('cost') }}</span> <MoneyText :value="row.cost_today.total" :currency="row.cost_today.currency" :decimals="digits(row.cost_today)" /></OpenableLink>
              <span v-if="row.cost_today.unmeasured > 0">{{ isolateFigures(tn('workforce.ops.tower.unmeasured', row.cost_today.unmeasured)) }}</span>
            </template>
          </p>
        </template>
      </Tile>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="list.set({ page: $event })" />
      <p class="towers__counted" role="status">{{ isolateFigures(word('counted', { when: formatDateTime(meta.as_of, locale) })) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.towers { display: flex; flex-direction: column; gap: var(--space-2); }
.towers > * { min-width: 0; }
.towers__stands { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; padding: var(--space-3) var(--space-5); border-radius: var(--corner-tile); background: color-mix(in srgb, var(--critical) 14%, transparent); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-word); color: color-mix(in srgb, var(--critical) 76%, var(--text)); }
.towers__counted { margin: 0; padding-inline: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.held, .unknown, .quiet, .well { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.held { margin-block-end: var(--space-3); color: var(--watch); }
.unknown { font-size: var(--type-2); color: var(--text); }
.well { display: flex; align-items: center; gap: var(--space-2); color: var(--good); }
.office { display: grid; gap: var(--space-4) var(--space-6); }
.office > * { min-width: 0; }
.office__work { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-3) var(--space-6); }
.office__work > :last-child { flex: 1 1 260px; }
.office__open { margin: 0; font-size: var(--type-1); }
.office__open a { display: grid; color: var(--text-2); text-decoration: none; }
.office__open strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.beside { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-5); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.beside a { display: inline-flex; align-items: baseline; gap: var(--space-1); min-height: 32px; color: var(--text-2); text-decoration: none; }
.beside a:hover, .beside a:focus-visible, .office__open a:hover { text-decoration: underline; text-underline-offset: 3px; }
.beside strong { font-size: var(--type-2); color: var(--text); }
@media (min-width: 900px) { .office { grid-template-columns: minmax(0, 6fr) minmax(0, 3fr) minmax(0, 3fr); } }
</style>
