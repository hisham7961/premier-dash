<script setup>
/* The company as a stranger finds it, at one glance: whether its sites answer, what to mend first, and which channels can be seen at all. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import Dial from '../../../components/marks/Dial.vue';
import FindingList from '../../../components/strategy/presence/FindingList.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SiteLights from '../../../components/strategy/presence/SiteLights.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import WorstFinding from '../../../components/strategy/presence/WorstFinding.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { SEVERITIES, dayOf, labelOf, lookOf } from '../../../lib/strategy/presence.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.home.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const presence = useStrategyResource((ask) => ask('/presence'));
const now = computed(() => presence.data.value?.data ?? null);
const isBare = computed(() => now.value.sites.length === 0 && now.value.channels.length === 0);

const stateOf = (one) => t(`strategy.presence.looks.${lookOf(one).key}`);
const sites = computed(() => now.value.sites.map((one) => ({
    id: one.id, name: inLocale(one, 'name', locale.value) ?? one.host, host: one.host, to: `/strategy/presence/${one.id}`,
    percent: one.answered.percent, visits: one.answered.visits, known: one.answered.known,
    says: one.answered.percent === null ? stateOf(one) : tn('strategy.presence.home.answersOf', one.answered.known),
    open: one.open_findings, openSays: tn('strategy.presence.home.openCount', one.open_findings), worst: one.worst, worstName: one.worst ? t(`strategy.presence.severities.${one.worst}`) : null,
    about: [
        one.walked_at ? word('read', { day: dayOf(one.walked_at, locale.value), pages: tn(`strategy.presence.home.${one.is_walk_whole ? 'whole' : 'partly'}`, one.pages_read) }) : `${word('walked')}: ${word('never')}`,
        word('until', { day: dayOf(one.certificate_until, locale.value) ?? t('strategy.presence.notKnown') }),
    ].join('. '),
})));
const HUES = { positive: 'teal', danger: 'coral', warning: 'amber', neutral: 'graphite' };
const channels = computed(() => now.value.channels.map((one) => ({
    key: one.id, name: inLocale(one, 'name', locale.value) ?? one.host, to: `/strategy/channels?channel=${one.id}`, hue: HUES[lookOf(one).tone], isRead: lookOf(one).tone === 'positive',
    state: inOneLine([labelOf(one.kind, locale.value), stateOf(one)], locale.value),
    why: [sentenceOf(one.why_not_read, locale.value), one.tried_at ? word('lastLook', { when: formatDateTime(one.tried_at, locale.value) }) : null].filter(Boolean),
})));
/** How many findings are open, by how much they weigh: the worst first, and none that is not there. */
const open = computed(() => formatList(SEVERITIES.filter((one) => now.value.open_findings[one] > 0).map((one) => word('openOf', { n: count(now.value.open_findings[one]), severity: t(`strategy.parts.severity.${one}`) })), locale.value));
const score = computed(() => (now.value.score?.value ? now.value.score : null));
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.presence')" :subtitle="word('subtitle')">
    <ResourceState :resource="presence" :rows="6">
      <div class="parts">
        <NothingYet v-if="isBare" :text="word('nothing')"><OpenableLink class="way" to="/strategy/onboarding">{{ word('toProfile') }}</OpenableLink></NothingYet>
        <template v-else>
          <Gripping form="step" :rows="[218, 210]">
            <template #lead="{ grips }">
              <Tile rank="lead" :title="word('found')" :wide="12" :grips="grips">
                <SiteLights v-if="sites.length > 0" :sites="sites" :label="word('sites')" />
                <p v-else class="note">{{ word('noSite') }}</p>
                <template v-if="sites.length > 0" #foot><p class="note"><b>{{ word('openFindings') }}:</b> {{ isolateFigures(open || word('noneOpen')) }}</p></template>
              </Tile>
            </template>
            <template v-if="sites.length > 0" #beside="{ grips }"><WorstFinding :grips="grips" /></template>
            <Tile :title="word('elsewhere')" :wide="12">
              <div class="stand">
                <OpenableLink to="/strategy/brand-score" class="stand__score" plain>
                  <Dial :value="score ? score.value : null" hue="violet" :label="word('score')" :size="150" :thick="20" :open="score === null"><b v-if="score" class="num">{{ pointsOf(score.value, locale) }}</b></Dial>
                  <span><b>{{ word('score') }}</b><small>{{ isolateFigures(score ? `${word('scoreIs', { value: pointsOf(score.value, locale) })}. ${word('scoreOn', { day: dayOf(score.on, locale) })}` : word('noScore')) }}</small></span>
                </OpenableLink>
                <ul class="stand__ways">
                  <li><b class="num">{{ count(now.advice_to_decide) }}</b><OpenableLink to="/strategy/presence-advice?state=proposed">{{ word('advice') }}</OpenableLink></li>
                  <li><b class="num">{{ count(now.mentions_to_look_at) }}</b><OpenableLink to="/strategy/reputation?issue=any&state=open">{{ word('mentions') }}</OpenableLink></li>
                </ul>
              </div>
            </Tile>
          </Gripping>
          <CenterRegion :title="word('channels')" :is-empty="() => channels.length === 0" :empty="word('noChannel')">
            <ul class="channels">
              <li v-for="one in channels" :key="one.key" :class="[`hue-${one.hue}`, { 'is-read': one.isRead }]"><i aria-hidden="true" /><div><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink><span>{{ one.state }}</span><small v-for="line in one.why" :key="line">{{ isolateFigures(line) }}</small></div></li>
            </ul>
          </CenterRegion>
          <FindingList v-if="sites.length > 0" />
        </template>
        <section v-if="now.readiness.state !== 'ready' && !isBare" class="open">
          <p>{{ word('exploratory') }}</p>
          <GapsNote :gaps="now.readiness.gaps" />
          <OpenableLink class="way" to="/strategy/onboarding">{{ word('toProfile') }}</OpenableLink>
        </section>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); min-width: 0; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note b { font-weight: var(--weight-word); color: var(--text-2); }
.stand { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4) var(--space-6); margin-block: auto; }
.stand__score { display: flex; align-items: center; gap: var(--space-4); color: var(--text); text-decoration: none; }
.stand__score > span { display: grid; max-width: 11rem; font-size: var(--type-2); line-height: var(--leading-head); }
.stand__score > span b { font-weight: var(--weight-name); }
.stand__score .num { font-size: var(--type-4); font-weight: var(--weight-lead); }
.stand small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.stand__ways { flex: 1 1 12rem; display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.stand__ways li { display: grid; grid-template-columns: 2.5rem minmax(0, 1fr); align-items: center; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-head); }
.stand__ways b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.stand__ways a { color: var(--text-2); }
.channels { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.channels li { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.channels i { block-size: 44px; border-radius: 50%; background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); }
.channels .is-read i { background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.channels div { display: grid; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.channels a { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; }
.channels a:hover { text-decoration: underline; }
.channels small { font-size: var(--type-0); color: var(--text-3); }
.open { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.open p { margin: 0 0 var(--space-2); }
</style>
