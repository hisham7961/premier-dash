<script setup>
/* Our channels as anybody sees them: how often each publishes, or why what it shows is not known. */
import { computed } from 'vue';
import ChannelLanes from '../../../components/strategy/presence/ChannelLanes.vue';
import ChannelRecord from '../../../components/strategy/presence/ChannelRecord.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import { dayOf, labelOf, lookOf } from '../../../lib/strategy/presence.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const opened = useOpened('channel');
const channels = useStrategyResource((ask) => ask('/presence/channels'), { ready: () => opened.id.value === null, also: () => opened.id.value === null });
const all = computed(() => channels.data.value?.data ?? []);
const nameOf = (one) => inLocale(one, 'name', locale.value) ?? one.host;
const stateOf = (one) => t(`strategy.presence.looks.${lookOf(one).key}`);
const rows = computed(() => all.value.map((one) => ({
    key: one.id, name: nameOf(one), to: opened.at(one.id), about: inOneLine([labelOf(one.kind, locale.value), stateOf(one)], locale.value),
    weeks: one.rhythm ? Math.min(16, one.rhythm.weeks) : null, lit: one.rhythm ? Math.round((one.rhythm.weeks_with_a_post / Math.max(1, one.rhythm.weeks)) * Math.min(16, one.rhythm.weeks)) : 0,
    figure: one.rhythm ? word('aWeek', { n: one.rhythm.a_week }) : word('unread'),
    says: one.rhythm ? [`${word('weeks')}: ${word('weeksOf', { some: one.rhythm.weeks_with_a_post, of: one.rhythm.weeks })}`, word('lastOn', { day: dayOf(one.rhythm.last_on, locale.value) })] : [sentenceOf(one.why_not_read, locale.value)].filter(Boolean),
})));
/** A channel of the profile that is not there or did not answer wants somebody; one whose network shows nothing to strangers does not. */
const broken = computed(() => all.value.filter((one) => lookOf(one).tone === 'danger').map((one) => ({
    key: one.id, kind: stateOf(one), to: opened.at(one.id), said: formatFacts([nameOf(one), labelOf(one.kind, locale.value)], locale.value), line: [sentenceOf(one.why, locale.value), one.tried_at ? t('strategy.presence.home.lastLook', { when: formatDateTime(one.tried_at, locale.value) }) : null].filter(Boolean).join(' '),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.channels')" :subtitle="word('subtitle')">
    <template v-if="opened.id.value === null" #actions><OpenableLink class="way" to="/strategy/assets">{{ word('toAssets') }}</OpenableLink></template>
    <ChannelRecord v-if="opened.id.value" :id="opened.id.value" :key="opened.id.value" @back="opened.close()" />
    <ResourceState v-else :resource="channels" :rows="4">
      <NothingYet v-if="rows.length === 0" :text="word('none')"><OpenableLink class="way" to="/strategy/assets">{{ word('toAssets') }}</OpenableLink></NothingYet>
      <Gripping v-else :form="broken.length > 0 ? 'step' : 'plain'" :wide="broken.length > 0 ? 8 : 12" :rows="[230, 40]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('rhythm')" :wide="12" :grips="grips"><ChannelLanes :channels="rows" :label="t('strategy.presence.home.channels')" /><template #foot><p class="note">{{ word('weeksNote') }}</p></template></Tile>
        </template>
        <template v-if="broken.length > 0" #beside="{ grips }">
          <NeedsYou :title="word('broken')" :items="broken" :nothing="word('none')" :grips="grips"><template #first="{ item }"><OpenableLink class="said" :to="item.to">{{ item.said }}</OpenableLink><p class="line">{{ isolateFigures(item.line) }}</p></template></NeedsYou>
        </template>
      </Gripping>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.said { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.said:hover { text-decoration: underline; }
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note { margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
</style>
