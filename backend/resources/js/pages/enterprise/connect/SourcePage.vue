<script setup>
/*
 * One source of this company, such as a store or an advertising account: until when is what it tells complete, and what
 * was read of it?
 *
 * The day leads until which everything that is read of it is complete, over the days of each kind on one line of time.
 * Beside it stands when it is read next, or why it cannot be read. Where it was given to this company out of an account
 * another one holds, that is said, and never whose account it is. The readings and the rows that were not taken in are the
 * two parts under it.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import RefusedList from '../../../components/enterprise/connect/RefusedList.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RunList from '../../../components/enterprise/connect/RunList.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StreamList from '../../../components/enterprise/connect/StreamList.vue';
import Tile from '../../../components/layout/Tile.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.${key}`, values);
const route = useRoute();
const router = useRouter();
const told = useEnterpriseResource((ask) => ask(`/sources/${route.params.source}`), { also: () => route.params.source });
const source = computed(() => told.data.value?.data ?? null);
const facts = computed(() => [
    { key: 'kind', label: word('stops.what'), value: inLanguage(locale.value, source.value.kind_label, source.value.kind_label_ar), sentence: true },
    { key: 'key', label: word('source.key'), value: source.value.key, mono: true }, { key: 'currency', label: word('steps.currency'), value: source.value.currency }, { key: 'zone', label: word('steps.zone'), value: source.value.zone },
]);

/** What the list of its kinds was told, for the lead over it. */
const streams = ref(null);
/** Its readings did not come: what is known of the source itself is said all the same. */
const isFailed = ref(false);
const read = computed(() => (streams.value?.data ?? []).filter(({ coverage }) => coverage.state.code !== 'not_read'));
/** Complete is what every kind that is read has come to: the one that is furthest behind says it. */
const wholeTo = computed(() => { const all = read.value.map(({ coverage }) => coverage.to); return all.length === 0 || all.includes(null) ? null : [...all].sort()[0]; });
const lead = computed(() => {
    if (streams.value === null) return null;
    if (wholeTo.value !== null) return formatDateTime(wholeTo.value, locale.value, source.value.zone ?? undefined);

    return streams.value.data.length === 0 && streams.value.why_not ? say(streams.value.why_not, locale.value) : word(read.value.some(({ coverage }) => coverage.to !== null) ? 'source.notAll' : 'reading.nothingYet');
});
const whyNot = computed(() => (streams.value?.why_not ? say(streams.value.why_not, locale.value) : null));
const held = computed(() => inLanguage(locale.value, source.value.held_back_why, source.value.held_back_why_ar));
const next = computed(() => read.value.map(({ next_at: at }) => at).filter(Boolean).sort()[0] ?? null);
const isHindered = computed(() => whyNot.value !== null || Boolean(held.value));
/** What somebody brings by hand has no time of its own: the way leads to where files are brought. */
const isByHand = computed(() => streams.value?.why_not?.code === 'brought_by_hand');
const aside = computed(() => read.value.reduce((sum, { coverage }) => sum + coverage.kept_aside, 0));

const part = computed(() => (route.query.part === 'refused' ? 'refused' : 'runs'));
const parts = computed(() => [{ value: 'runs', label: word('account.parts.runs') }, { value: 'refused', label: aside.value > 0 ? `${word('account.parts.refused')} ${formatNumber(aside.value, { locale: locale.value })}` : word('account.parts.refused') }]);
const partAt = (to) => ({ path: route.path, query: Object.fromEntries(Object.entries({ ...route.query, part: to === 'refused' ? to : undefined }).filter(([, value]) => value)) });
</script>

<template>
  <ResourceState :resource="told" :rows="6" page>
    <EnterprisePage :title="source.name">
      <Gripping form="step" stacked :wide="8" :rows="[210, 150]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="wholeTo === null ? word('account.parts.reading') : word('source.wholeUpTo')" :wide="12" :grips="grips">
            <p class="until" :class="{ 'until--words': wholeTo === null }">{{ isolateFigures(lead ?? '') }}</p>
            <StreamList :source="source" :refused-at="partAt('refused')" is-told @read="streams = $event" @failed="isFailed = $event" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="isByHand" hue="teal" :title="word('catalogue.file')" to="/enterprise/integrations/files" :wide="12" :grips="grips">
            <p class="says">{{ word('catalogue.fileSays') }}</p>
            <p v-if="held" class="says">{{ word('account.heldBack') }}: {{ held }}</p>
            <p v-if="source.account === null" class="theirs">{{ word('source.subtitle') }}</p>
          </Tile>
          <Tile v-else :hue="isHindered ? 'amber' : 'teal'" :title="word(isHindered ? 'source.notNow' : 'source.next')" :wide="12" :grips="grips" :loading="streams === null && !isFailed">
            <template v-if="isHindered"><p v-if="whyNot" class="says">{{ whyNot }}</p><p v-if="held" class="says">{{ word('account.heldBack') }}: {{ held }}</p></template>
            <p v-else class="next">{{ streams === null ? word('unknown') : next === null ? word('source.noNext') : isolateFigures(formatDateTime(next, locale)) }}</p>
            <p v-if="source.account === null" class="theirs">{{ word('source.subtitle') }}</p>
          </Tile>
        </template>
        <Tile :title="word('source.itself')" :wide="12"><FactList :facts="facts" /></Tile>
      </Gripping>
      <Sheet :title="word(`account.parts.${part}`)" quiet>
        <SheetPart>
          <SegmentedTabs class="parts" :model-value="part" :options="parts" :aria-label="word('source.parts')" @update:model-value="router.replace(partAt($event))" />
          <RunList v-if="part === 'runs'" :of="{ source: source.id }" />
          <RefusedList v-else :of="{ source: source.id }" />
        </SheetPart>
      </Sheet>
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.until { margin: 0 0 var(--space-5); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.until--words { font-size: var(--type-5); line-height: var(--leading-head); }
.next { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.theirs { margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.parts { justify-self: start; margin-block-end: var(--space-4); }
@media (max-width: 760px) { .until { font-size: var(--type-5); } }
</style>
