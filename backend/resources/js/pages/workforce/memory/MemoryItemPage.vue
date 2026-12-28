<script setup>
/*
 * One thing an office remembers: its words, whether they can still be relied on, where they come from, its
 * versions, what was made from it and who was told. What may be done with it is what the server offers.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import FactList from '../../../components/legal/FactList.vue';
import ItemStanding from '../../../components/workforce/memory/ItemStanding.vue';
import KnowledgeRow from '../../../components/workforce/memory/KnowledgeRow.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { calledOf, placeOf, wordOf } from '../../../lib/workforce/memory.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useKnowledgeActs } from '../../../composables/useKnowledgeActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const id = Number(useRoute().params.knowledge);
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const moment = (value) => formatDateTime(value, locale.value);

const read = useWorkforceResource((ask) => ask(`/knowledge/${id}`));
const item = computed(() => read.data.value?.data ?? null);
const { dialog, act } = useKnowledgeActs(() => read.load());

/** In the order they are most often wanted, the ones that take something away last. */
const ORDER = ['approve', 'correct', 'refuse', 'end', 'hold', 'release', 'forget'];
const acts = computed(() => ORDER.filter((one) => item.value.may.includes(one)));
const look = (one) => (one === 'approve' ? 'primary' : one === 'forget' ? 'danger-quiet' : 'secondary');

const said = computed(() => word('said', { when: moment(item.value.said_at), name: asWritten(inLocale(item.value.said_by, 'name', locale.value) ?? word('nobody')) }));
const decided = computed(() => {
    const its = item.value.decided;
    if (its === null) return null;

    return its.by_rule ? word('byRule', { when: moment(its.at) }) : word('decidedBy', { name: asWritten(its.by?.name ?? word('nobody')), when: moment(its.at) });
});
const facts = computed(() => [
    { key: 'kind', label: word('kind'), value: wordOf(t, 'kind', item.value.kind), sentence: true },
    { key: 'for', label: word('for'), value: placeOf(item.value, t, locale.value), sentence: true },
    { key: 'visibility', label: word('visibility'), value: t(`workforce.memory.visibility.${item.value.visibility}`), sentence: true },
    { key: 'authority', label: word('authority'), value: wordOf(t, 'authority', item.value.authority), sentence: true },
    { key: 'confidence', label: word('confidence'), value: item.value.confidence && t(`workforce.memory.confidence.${item.value.confidence}`), sentence: true },
    { key: 'applies', label: word('appliesTo'), value: item.value.applies_to },
    { key: 'known', label: word('knownAs'), value: formatList(item.value.known_as.map(asWritten), locale.value), sentence: true },
    { key: 'observed', label: word('observed'), value: day(item.value.observed_on) },
    { key: 'from', label: word('validFrom'), value: day(item.value.valid_from) },
    { key: 'until', label: word('validUntil'), value: day(item.value.valid_until) ?? word('noEnd'), sentence: true },
    { key: 'needs', label: word('needs'), value: formatList(item.value.needs.map((one) => inLocale(one, 'name', locale.value) ?? one.key), locale.value), sentence: true },
    { key: 'decided', label: word('decided'), value: decided.value, sentence: true, note: item.value.decided?.note },
]);
const source = computed(() => {
    const its = item.value.source;
    const isMoved = its?.version && its.version_now && its.version !== its.version_now;

    return [
        { key: 'record', label: word('sourceKind'), value: its && wordOf(t, 'source', its.kind), sentence: true },
        { key: 'name', label: word('sourceName'), value: its?.title, to: its?.kind === 'knowledge' ? `/workforce/memory/${its.id}` : its?.link, note: isMoved ? word('sourceMoved', { now: asWritten(its.version_now), then: asWritten(its.version) }) : null },
        { key: 'on', label: word('sourceOn'), value: day(its?.on) },
        { key: 'order', label: word('order'), value: item.value.order_id, to: `/workforce/work/${item.value.order_id}` },
        { key: 'decision', label: word('decision'), value: item.value.decision_id, to: `/strategy/decisions/${item.value.decision_id}` },
    ].filter(({ value }) => value !== null && value !== undefined && value !== '');
});
const toldTo = (one) => (one.through ? word('through', { name: asWritten(inLocale(one.through, 'name', locale.value)), person: asWritten(one.by.name ?? word('nobody')) }) : one.by.name ?? word('nobody'));
</script>

<template>
  <WorkforcePage v-if="item" :title="calledOf(item, t)">
    <template v-if="acts.length > 0" #actions>
      <UiButton v-for="one in acts" :key="one" :variant="look(one)" @click="act(one, item, { keeps: item.may.includes('end') })">{{ t(`workforce.memory.act.${one}`) }}</UiButton>
    </template>
    <div class="item">
      <div class="item__main">
        <ItemStanding :item="item" />
        <WorkforceRegion :title="word('source')">
          <FactList v-if="source.length > 0" :facts="source" />
          <p v-else class="quiet">{{ item.withheld ? t(`workforce.memory.withheld.${item.withheld}`) : word('noSource') }}</p>
        </WorkforceRegion>
        <WorkforceRegion :title="word('history')" :subtitle="item.history.length > 1 ? word('historyNote') : null" :framed="item.history.length > 1">
          <LineRows v-if="item.history.length > 1"><KnowledgeRow v-for="one in item.history" :key="one.id" :item="one" :current="one.id === item.id" /></LineRows>
          <p v-else class="quiet">{{ word('onlyOne') }}</p>
        </WorkforceRegion>
      </div>
      <aside class="item__side">
        <WorkforceRegion :title="word('about')"><FactList :facts="facts" /><p class="quiet item__said"><bdi>{{ isolateFigures(said) }}</bdi></p></WorkforceRegion>
        <WorkforceRegion :title="word('made')">
          <ul v-if="item.made_from_it.length > 0" class="list list--plain">
            <li v-for="one in item.made_from_it" :key="one.id"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ one.about ?? word('madeClosed') }}</bdi></OpenableName> <span class="quiet">{{ wordOf(t, 'kind', one.kind) }}</span></li>
          </ul>
          <p v-else class="quiet">{{ word('madeNone') }}</p>
        </WorkforceRegion>
        <WorkforceRegion v-if="item.use" :title="word('use')" :subtitle="item.use.times > 0 ? isolateFigures(tn('workforce.memory.item.times', item.use.times, { n: formatNumber(item.use.times, { locale }) })) : null">
          <ul v-if="item.use.times > 0" class="list list--plain">
            <li v-for="(one, index) in item.use.last" :key="index"><bdi>{{ toldTo(one) }}</bdi> <span class="quiet"><bdi>{{ moment(one.at) }}</bdi></span></li>
          </ul>
          <NothingYet v-else :text="word('useNone')" />
          <OpenableLink v-if="item.use.times > 0" class="way" :to="{ path: '/workforce/memory', query: { part: 'reads', 'log.knowledge_id': item.id } }">{{ word('allReads') }}</OpenableLink>
        </WorkforceRegion>
      </aside>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.memory.pages.memoryItem')"><RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" /></WorkforcePage>
</template>

<style scoped>
.item { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(280px, 1fr); gap: var(--space-5) var(--space-6); align-items: start; }
.item__main, .item__side { min-width: 0; display: grid; gap: var(--space-5); align-content: start; }
.item__said { margin-block-start: var(--space-2); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.list { list-style: none; margin: 0; padding: 0; }
.list--plain { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.list--plain a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 1000px) { .item { grid-template-columns: minmax(0, 1fr); } }
</style>
