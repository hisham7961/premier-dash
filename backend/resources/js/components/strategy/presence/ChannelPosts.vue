<script setup>
/* The public posts of one channel, ours or a competitor's on the same network, each with the figures that were shown. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import PresenceList from './PresenceList.vue';
import WebLink from './WebLink.vue';
import { FORMATS, TOPICS, calledOf, dayOf, figureOf, labelOf } from '../../../lib/strategy/presence.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({ channel: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const list = useStrategyList((ask, { of, ...params }) => ask(`/presence/channels/${of ?? props.channel.id}/posts`, params), ['of', 'topic', 'format'], { under: 'posts', also: () => props.channel.id });

const any = { value: '', label: t('strategy.presence.any') };
const wordsOf = (keys, group) => [any, ...keys.map((value) => ({ value, label: t(`strategy.presence.${group}.${value}`) }))];
const filters = computed(() => [
    ...(props.channel.beside_peers.length > 0 ? [{ key: 'of', label: word('whose'), options: [{ value: '', label: inLocale(props.channel, 'name', locale.value) ?? props.channel.host }, ...props.channel.beside_peers.map((one) => ({ value: String(one.place_id), label: inLocale(one, 'name', locale.value) ?? one.address }))] }] : []),
    { key: 'topic', label: word('topics'), options: wordsOf(TOPICS, 'topics') },
    { key: 'format', label: word('form'), options: wordsOf(FORMATS, 'formats') },
]);
/** What is known of none of the posts on this page is said once under them, and has no column and no line of its own in every row. */
const isAny = (says) => list.rows.value.some(says);
const shows = computed(() => ({ about: isAny((one) => aboutOf(one).length > 0), format: isAny((one) => one.format && one.format.value !== 'unknown') }));
const columns = computed(() => [
    { key: 'post', label: word('post'), primary: true, prose: true }, { key: 'on', label: word('day') }, ...(shows.value.about ? [{ key: 'about', label: word('about'), prose: true }] : []), { key: 'figures', label: word('seen') },
]);
/** What the names of `figures` say, or that none was shown. A figure of our own table is told apart from one anybody sees. */
const seenOf = (figures) => Object.entries(figures ?? {}).map(([metric, one]) => {
    const figure = `${t(`strategy.presence.metrics.${metric}`)} ${figureOf(one, locale.value)}`;

    return one.origin === 'export' ? word('byExport', { figure }) : figure;
});
const aboutOf = (one) => [...one.topics.map((topic) => labelOf(topic, locale.value)), ...calledOf(one.offers, list.meta.value?.called, locale.value)];
</script>

<template>
  <PresenceList :title="word('postsOf')" :subtitle="word('postsSubtitle')" :list="list" :filters="filters" :none="word('noPosts')" :none-so="word('noPostsSo')">
    <template #default="{ rows }">
      <DataTable :columns="columns" :rows="rows">
        <template #cell-post="{ row }"><WebLink :address="row.address" :label="row.title ?? word('untitled')" /> <span v-if="shows.format" class="more">{{ labelOf(row.format, locale) }}</span></template>
        <template #cell-on="{ row }">{{ dayOf(row.published_on, locale) ?? t('strategy.presence.notKnown') }}</template>
        <template #cell-about="{ row }"><bdi>{{ formatList(aboutOf(row), locale) || '—' }}</bdi></template>
        <template #cell-figures="{ row }">{{ isolateFigures(formatList(seenOf(row.figures), locale) || word('hidden')) }}</template>
      </DataTable>
      <p v-if="rows.length > 0 && !shows.format" class="more">{{ word('form') }}: {{ t('strategy.presence.notKnown') }}</p>
    </template>
  </PresenceList>
</template>

<style scoped>
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
