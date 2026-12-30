<script setup>
/* One event from the message or the reading it came by to what came of it, and every time it was played again. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TurnLines from '../../../components/enterprise/hub/TurnLines.vue';
import UiButton from '../../../components/UiButton.vue';
import { SEVERITY, STATE, aboutOf, factOf, say } from '../../../lib/enterprise/hub.js';
import { comma } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlayAgain } from '../../../composables/usePlayAgain.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.${key}`, values);
const id = useRoute().params.event;
const answer = useEnterpriseResource((ask) => ask(`/events/${id}`));
const event = computed(() => answer.data.value?.data ?? null);
const at = (given) => formatDateTime(given, locale.value);
const facts = computed(() => event.value.facts.map((fact) => ({ key: fact.key, label: say(fact.name, locale.value), value: factOf(fact, locale.value) })));
const read = computed(() => event.value.message?.read.map((one) => `${say(one, locale.value)}: ${formatNumber(one.count, { locale: locale.value })}`) ?? []);
const { dialog, play } = usePlayAgain(answer.load);
useWhileUnderWay(() => event.value?.turns.some(({ state }) => ['waiting', 'working'].includes(state.code)) ?? false, () => answer.load());
</script>

<template>
  <EnterprisePage :title="event ? say(event.type, locale) : word('pages.event')" :subtitle="event ? aboutOf(event, locale) : null">
    <template #actions><UiButton v-if="event?.may.includes('again') && event.turns.length > 0" variant="secondary" :loading="dialog.opening.value === 'again'" @click="play([event], event.hearers)">{{ word('again') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="8" page>
      <p class="stands"><StatusChip :tone="SEVERITY[event.severity.code]" :label="say(event.severity, locale)" /><span>{{ at(event.occurred_at) }}</span><bdi v-if="event.source">{{ event.source.name }}</bdi></p>

      <PageSection v-if="event.is_withheld || facts.length > 0" :title="word('facts')">
        <p v-if="event.is_withheld" class="quiet">{{ word('withheld') }}</p>
        <FactList v-else :facts="facts" />
      </PageSection>

      <PageSection :title="word('trace.title')">
        <ol class="trace">
          <li v-if="event.message">
            <h3>{{ word('trace.message') }}</h3>
            <p><StatusChip :tone="STATE[event.message.state.code]" :label="say(event.message.state, locale)" /> <bdi class="mono">{{ event.message.kind }}</bdi></p>
            <p class="quiet">{{ at(event.message.received_at) }}{{ comma(locale) }}{{ isolateFigures(tn('enterprise.hub.trace.times', event.message.times)) }}</p>
            <p v-if="read.length > 0" class="quiet">{{ isolateFigures(read.join(locale === 'ar' ? '، ' : ', ')) }}</p>
          </li>
          <li v-else-if="event.run_id"><h3>{{ word('trace.reading') }}</h3><p class="quiet">{{ word('trace.readingSays') }}</p></li>
          <li v-if="event.about"><h3>{{ word('trace.fact') }}</h3><p>{{ aboutOf(event, locale) }}</p></li>
          <li>
            <h3>{{ word('trace.event') }}</h3>
            <p class="quiet">{{ isolateFigures(word('trace.received', { at: at(event.received_at) })) }}</p>
            <p v-if="event.together > 0" class="quiet">{{ isolateFigures(tn('enterprise.hub.trace.together', event.together)) }}</p>
          </li>
          <li><h3>{{ word('heard') }}</h3><TurnLines v-if="event.turns.length > 0" :turns="event.turns" /><p v-else class="quiet">{{ word('trace.none') }}</p></li>
        </ol>
      </PageSection>

      <PageSection v-if="event.again.length > 0" :title="word('played')">
        <ul class="played">
          <li v-for="one in event.again" :key="one.id">
            <p class="played__why"><bdi>{{ one.why }}</bdi></p>
            <p class="quiet">{{ word('playedBy', { who: one.by?.name ?? '', at: at(one.at) }) }}</p>
            <p v-for="each in one.each" :key="each.hearer.code" class="quiet">{{ say(each.hearer, locale) }}: {{ say(each.what, locale) }}<template v-if="each.came && each.came.code !== 'unchanged'">{{ locale === 'ar' ? '، ' : ', ' }}{{ say(each.came, locale) }}</template></p>
          </li>
        </ul>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-1); }
.quiet { margin: 0; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.mono { font-family: var(--font-mono, monospace); font-size: var(--type-1); }
/* Each step rests on the one before it: a line leads down from it. */
.trace { margin: 0; padding: 0; list-style: none; }
.trace li { position: relative; padding: 0 0 var(--space-5); padding-inline-start: var(--space-5); border-inline-start: 1px solid var(--border); }
.trace li:last-child { padding-bottom: 0; border-inline-start-color: transparent; }
.trace li::before { content: ''; position: absolute; inset-block-start: 7px; inset-inline-start: -5px; inline-size: 9px; block-size: 9px; background: var(--surface); border: 2px solid var(--text-muted); border-radius: var(--corner-pill); }
.trace h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); }
.trace p { margin: 0 0 var(--space-1); }
.played { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.played__why { margin: 0; overflow-wrap: anywhere; }
</style>
