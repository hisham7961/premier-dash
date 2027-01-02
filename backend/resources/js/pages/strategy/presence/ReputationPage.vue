<script setup>
/*
 * Public pages of others that name us. A fact, a possible issue and a question are told apart, each with the strength of its signs, and nobody
 * is accused. Each page is a ball on the month it was found, in amber where there is something to ask. The page that waits stands on the signal and a complaint that recurs under it; where there is neither, the months have the whole
 * width and one line each says so beside them.
 */
import { computed } from 'vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MentionList from '../../../components/strategy/presence/MentionList.vue';
import MentionMonths from '../../../components/strategy/presence/MentionMonths.vue';
import MentionRecord from '../../../components/strategy/presence/MentionRecord.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf } from '../../../lib/strategy/presence.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const opened = useOpened('mention');
const dialog = useDialog();
const word = (key, values) => t(`strategy.presence.mentions.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const list = useStrategyList((ask, params) => ask('/presence/mentions', params), ['state', 'issue', 'kind', 'words']);

const concerns = computed(() => (list.meta.value?.recurring ?? []).map((one) => word('concernOn', {
    label: labelOf(one, locale.value), pages: tn('strategy.presence.mentions.pagesOf', one.pages), sites: tn('strategy.presence.mentions.sitesOf', one.sites),
})));
const months = computed(() => {
    const all = list.meta.value?.months ?? [];

    return all.some(({ pages }) => pages > 0) ? all.map((one) => ({ key: one.month, name: formatBucket(`${one.month}-01`, 'month', locale.value), value: one.pages, asks: one.to_ask, more: `${word('toAsk')}: ${count(one.to_ask)}` })) : [];
});
const asks = computed(() => (list.meta.value?.months ?? []).reduce((all, one) => all + one.to_ask, 0));
/** What nobody has looked into yet and has something to ask, in the order of the list. */
const waiting = computed(() => list.rows.value.filter((one) => one.state.value === 'open' && one.issue).slice(0, 1).map((one) => ({
    key: one.id, kind: labelOf(one.issue, locale.value), to: opened.at(one.id), said: one.title ?? one.host,
    line: [labelOf(one.nature, locale.value), labelOf(one.strength, locale.value), one.title ? one.host : null].filter(Boolean).join('. '),
})));
/** What waits stands first in the whole list: that nothing does is said of its first page, and never of what a filter or a later page shows. */
const noneWaits = computed(() => (list.isNarrowed.value || (list.meta.value?.page ?? 1) > 1 ? t('strategy.presence.notAmongThese') : word('noneWaits')));
const name = () => dialog.ask({
    title: word('addTitle'), body: word('addBody'), action: word('read'), said: word('added'),
    fields: [{ key: 'address', type: 'text', label: word('address'), hint: word('addressHint'), required: true, wide: true }],
    send: (body) => center.post('/presence/mentions', body),
});
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.reputation')" :subtitle="word('subtitle')">
    <template v-if="auth.can('strategy.manage_watchlists') && opened.id.value === null" #actions><UiButton variant="primary" @click="name">{{ word('add') }}</UiButton></template>
    <MentionRecord v-if="opened.id.value" :id="opened.id.value" :key="opened.id.value" @back="opened.close(); list.resource.load()" />
    <ResourceState v-else :resource="list.resource" :rows="8">
      <Gripping v-if="months.length > 0" form="step" :rows="[200, 130]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('months')" :wide="12" :grips="grips">
            <div class="months" :class="{ 'months--alone': waiting.length === 0 && concerns.length === 0 }">
              <MentionMonths :months="months" :label="word('months')" />
              <div class="months__says">
                <p class="asks" :class="{ 'asks--some': asks > 0 }"><b class="num">{{ count(asks) }}</b> <span>{{ word('toAsk') }}</span></p>
                <!-- That nothing waits, and that nothing recurs, is a line each and no panel. -->
                <p v-if="waiting.length === 0" class="calm"><UiIcon v-if="noneWaits === word('noneWaits')" name="done" :size="16" />{{ noneWaits }}</p>
                <p v-if="concerns.length === 0" class="calm">{{ word('noneRecurs') }}</p>
                <p class="note">{{ word('monthsNote') }}</p>
              </div>
            </div>
          </Tile>
        </template>
        <template v-if="waiting.length > 0" #beside="{ grips }">
          <NeedsYou :title="t('strategy.presence.home.mentions')" :items="waiting" :nothing="word('noneWaits')" :grips="grips"><template #first="{ item }"><OpenableLink class="said" :to="item.to"><bdi dir="auto"><q>{{ item.said }}</q></bdi></OpenableLink><p class="line">{{ isolateFigures(item.line) }}</p></template></NeedsYou>
        </template>
        <template v-if="concerns.length > 0" #default><Tile :title="word('recurring')" :wide="12"><ul class="concerns"><li v-for="one in concerns" :key="one">{{ isolateFigures(one) }}</li></ul></Tile></template>
      </Gripping>
      <!-- A concern recurs also where no month of the last year has a page to draw. -->
      <Tile v-if="months.length === 0 && concerns.length > 0" :title="word('recurring')" :wide="12"><ul class="concerns"><li v-for="one in concerns" :key="one">{{ isolateFigures(one) }}</li></ul></Tile>
      <MentionList :list="list" :to="opened.at" />
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.concerns { margin: 0; list-style: disc; padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.asks { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-3); font-weight: var(--weight-word); line-height: var(--leading-head); }
.asks b { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.asks--some b { color: var(--amber-ink); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.months { display: grid; gap: var(--space-3); min-width: 0; }
.months__says { display: grid; align-content: end; gap: var(--space-2); min-width: 0; }
.calm { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 1000px) { .months--alone { grid-template-columns: minmax(0, 7fr) minmax(0, 4fr); gap: var(--space-6); } .months--alone .months__says { align-content: center; } }
.said { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.said:hover { text-decoration: underline; }
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
