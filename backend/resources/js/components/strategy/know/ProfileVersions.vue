<script setup>
/*
 * The version the center works with, what the next one would say otherwise, and the ones before. A version
 * is made by a person and never changed after; what rests on the profile is looked at again when one is.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DifferenceList from './DifferenceList.vue';
import Gripping from '../../layout/Gripping.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import VersionLine from './VersionLine.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const opened = useOpened('version');
const word = (key, more) => t(`strategy.know.versions.${key}`, more);

const draft = useStrategyResource((ask) => ask('/profile/draft'));
const list = useStrategyList((ask, params) => ask('/profile/versions', params));
// What waits may have changed while the question stood open, so the page reads it again either way.
const dialog = useDialog(() => { draft.load(); list.resource.load(); emit('changed'); });

const make = () => dialog.ask({
    title: word('makeTitle'), body: word('makeBody'), action: word('make'), said: word('made'),
    fields: [{ key: 'note', type: 'long', label: word('note'), hint: word('noteHint') }],
    send: async (body) => {
        try {
            return await api.post('/profile/versions', { seal: draft.data.value.data.seal, ...body });
        } catch (refused) {
            draft.load();
            throw refused;
        }
    },
});

const versions = computed(() => [...list.rows.value].reverse().map((one) => ({
    key: one.version, name: word('number', { n: formatNumber(one.version, { locale: locale.value }) }), to: opened.at(one.version), note: one.note, isNow: one.version === newest.value,
    when: formatFacts([formatDateTime(one.made_at, locale.value), one.made_by?.name ? asWritten(one.made_by.name) : null], locale.value),
})));
/** Which is in use is said of the first page of them alone, and that there is none only where they were asked for and came. */
const held = computed(() => { if (newest.value !== null) return isolateFigures(versions.value.at(-1).when); return list.resource.state.value === 'ready' && list.meta.value?.total === 0 ? word('none') : null; });
const newest = computed(() => (list.meta.value?.page > 1 ? null : list.rows.value[0]?.version ?? null));
/** How many changes the reader sees that no version holds yet, and how many of them he may put into one. */
const count = computed(() => draft.data.value?.data.changes?.length ?? 0);
/** To a reader who makes no version the one in use stands beside what the next would change, and nothing is said of making it. */
const mayMake = computed(() => Boolean(draft.data.value?.data.may_make || (draft.data.value?.data.hidden > 0 && know.may.value.profile)));
const waits = computed(() => (draft.data.value?.data.may_make ? count.value : 0));
</script>

<template>
  <ResourceState :resource="draft">
    <Gripping v-if="draft.data.value" form="step" :rows="[150, 120]" :wide="8">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('next')" :wide="12" :grips="grips">
          <p v-if="count > 0" class="count"><b class="num">{{ formatNumber(count, { locale }) }}</b><span>{{ word('notIn') }}</span></p>
          <DifferenceList :changes="draft.data.value.data.changes" :hidden="draft.data.value.data.hidden" />
          <template v-if="waits === 0 && mayMake" #foot><p class="note">{{ word('nextNote') }}</p></template>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile v-if="mayMake" :rank="waits > 0 ? 'signal' : null" :title="word('make')" :wide="12" :grips="grips">
          <p class="ready">{{ waits > 0 ? word('nextNote') : t('strategy.know.changes.none') }}</p>
          <p v-if="draft.data.value.data.hidden > 0 && know.may.value.profile" class="ready">{{ word('somebodyElse') }}</p>
          <template v-if="draft.data.value.data.may_make" #foot><UiButton size="sm" variant="primary" @click="make">{{ word('make') }}</UiButton></template>
        </Tile>
        <Tile v-else-if="held || count > 0" :title="word('holds')" :wide="12" :grips="grips"><p v-if="newest !== null" class="holds num">{{ formatNumber(newest, { locale }) }}</p><p v-if="held" class="note">{{ held }}</p><template v-if="count > 0" #foot><p class="note">{{ word('nextNote') }}</p></template></Tile>
      </template>
      <Tile v-if="mayMake && held" :title="word('holds')" :wide="12"><p v-if="newest !== null" class="holds num">{{ formatNumber(newest, { locale }) }}</p><p v-if="held" class="note">{{ held }}</p></Tile>
    </Gripping>
  </ResourceState>
  <CenterRegion :title="word('all')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <VersionLine :versions="versions" :label="word('all')" />
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ready { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.count { display: flex; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-4); font-size: var(--type-2); line-height: var(--leading-head); }
.count b { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.holds { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
</style>
