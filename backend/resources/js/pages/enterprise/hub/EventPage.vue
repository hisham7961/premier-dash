<script setup>
/*
 * What is this one, how did we come to know of it, and what came of it?
 *
 * What it is about leads with its amount; under it its way from the day it happened to the moment it was told, on one
 * thread. Whoever heard stands beside, and the piece has the hue of how it ended: teal where all of it is done, lime where
 * a person has to play it again. Every time it was played again is told under both.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HowItCame from '../../../components/enterprise/hub/HowItCame.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import Tile from '../../../components/layout/Tile.vue';
import TurnLines from '../../../components/enterprise/hub/TurnLines.vue';
import UiButton from '../../../components/UiButton.vue';
import { SEVERITY, aboutOf, factOf, isUnsettled, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlayAgain } from '../../../composables/usePlayAgain.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.${key}`, values);
const route = useRoute();
const id = route.params.event;
const answer = useEnterpriseResource((ask) => ask(`/events/${id}`));
const event = computed(() => answer.data.value?.data ?? null);
const at = (given) => formatDateTime(given, locale.value);
const amount = computed(() => event.value.facts.find(({ kind }) => kind === 'amount') ?? null);
const facts = computed(() => event.value.facts.filter((fact) => fact !== amount.value).map((fact) => ({ key: fact.key, label: say(fact.name, locale.value), value: factOf(fact, locale.value) })));
const read = computed(() => event.value.message?.read.map((one) => isolateFigures(`${say(one, locale.value)}: ${formatNumber(one.count, { locale: locale.value })}`)) ?? []);

const stations = computed(() => {
    const { message, run_id: run, occurred_at: happened, received_at: told, together } = event.value;

    return [
        { key: 'happened', name: word('trace.happened'), at: at(happened), says: [] },
        message ? { key: 'message', name: word('trace.message'), at: at(message.received_at), code: message.kind, look: isUnsettled(message.state) ? 'open' : null, says: [inOneLine([say(message.state, locale.value), isolateFigures(tn('enterprise.hub.trace.times', message.times))], locale.value), ...read.value] }
            : run ? { key: 'reading', name: word('trace.reading'), says: [word('trace.readingSays')] } : null,
        { key: 'event', name: word('trace.event'), at: at(told), says: together > 0 ? [isolateFigures(tn('enterprise.hub.trace.together', together))] : [] },
    ].filter(Boolean);
});

const mayAgain = computed(() => event.value.may.includes('again') && event.value.turns.length > 0);
const stuck = computed(() => event.value.turns.some(({ state }) => ['set_aside', 'held_back'].includes(state.code)));
const look = computed(() => (event.value.turns.length === 0 ? {} : stuck.value ? (mayAgain.value ? { rank: 'signal' } : { hue: 'amber' }) : { hue: event.value.turns.some(({ state }) => isUnsettled(state)) ? 'aqua' : 'teal' }));
const sourceTo = computed(() => (event.value.source ? { path: `/enterprise/integrations/sources/${event.value.source.id}`, query: route.query.entity ? { entity: route.query.entity } : {} } : null));
const { dialog, play } = usePlayAgain(answer.load);
useWhileUnderWay(() => event.value?.turns.some(({ state }) => ['waiting', 'working'].includes(state.code)) ?? false, () => answer.load());
</script>

<template>
  <EnterprisePage :title="event ? say(event.type, locale) : word('pages.event')">
    <ResourceState :resource="answer" :rows="8" page>
      <Gripping form="step" :beside-first="stuck && mayAgain" :wide="8" :rows="[200, 120]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('facts')" :wide="12" :grips="grips">
            <div class="says">
              <div class="says__what">
                <h3 v-if="aboutOf(event, locale)">{{ isolateFigures(aboutOf(event, locale)) }}</h3>
                <p v-if="amount" class="says__sum"><FigureText :value="amount.value" :currency="amount.currency" :decimals="amount.decimals" :kind="amount.currency ? 'money' : 'decimal'" /></p>
                <p v-if="event.is_withheld" class="says__held">{{ word('withheld') }}</p>
                <p class="says__of"><StatusChip :tone="SEVERITY[event.severity.code]" :label="say(event.severity, locale)" /><OpenableLink v-if="event.source" :to="sourceTo"><bdi>{{ event.source.name }}</bdi></OpenableLink></p>
              </div>
              <FactList v-if="!event.is_withheld && facts.length > 0" class="says__facts" :facts="facts" />
            </div>
            <HowItCame class="way" :stations="stations" :label="word('trace.title')" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-bind="look" :title="word('heard')" :wide="12" :grips="grips">
            <TurnLines v-if="event.turns.length > 0" :turns="event.turns" />
            <p v-else class="nobody">{{ word('trace.none') }}</p>
            <div v-if="mayAgain" class="acts"><UiButton :variant="stuck ? 'primary' : 'secondary'" :loading="dialog.opening.value === 'again'" @click="play([event], event.hearers)">{{ word('again') }}</UiButton></div>
          </Tile>
        </template>
      </Gripping>
      <Tile v-if="event.again.length > 0" class="played" :title="word('played')" :wide="12">
        <ul>
          <li v-for="one in event.again" :key="one.id">
            <div><h3><bdi dir="auto"><q>{{ one.why }}</q></bdi></h3><p>{{ isolateFigures(word('playedBy', { who: one.by?.name ?? '', at: at(one.at) })) }}</p></div>
            <div><p v-for="each in one.each" :key="each.hearer.code"><b>{{ say(each.hearer, locale) }}</b>{{ ' ' }}{{ inOneLine([say(each.what, locale), each.came && each.came.code !== 'unchanged' ? say(each.came, locale) : null], locale) }}</p></div>
          </li>
        </ul>
      </Tile>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.says { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.says h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.says p { margin: 0; }
.says__what { display: grid; gap: var(--space-3); }
.says__sum { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says__held { max-inline-size: 30ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says__of { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); }
.says__facts { flex: 0 1 20rem; }
.way { margin-block-start: var(--space-7); }
.nobody { margin: 0; max-inline-size: 24ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { margin-block-start: var(--space-5); }
.played { margin-block-start: var(--space-2); }
.played ul { display: grid; gap: var(--space-5); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.played li { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-2) var(--space-6); }
.played h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.played p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
