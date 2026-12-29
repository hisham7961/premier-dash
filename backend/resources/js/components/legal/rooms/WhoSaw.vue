<script setup>
/*
 * Who looked at which paper of a room: a row a paper, a column whoever holds a link, and at each crossing whether they opened it,
 * took a copy, or never did. It reads the room's own log and says no more than the log does: where the log is longer than what
 * was read, that is said under it. Whenever the room is answered anew, the log is read anew.
 */
import { computed, watch } from 'vue';
import ListNotes from '../ListNotes.vue';
import ResourceState from '../../ResourceState.vue';
import { legalRooms } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    entity: { type: [Number, String], required: true },
    /** The room as the server answers it: its `documents` and its `links`. */
    room: { type: Object, required: true },
});

/** As many entries as the log gives at once, latest first. */
const READ = 200;
const read = useResource((signal) => legalRooms.activity(props.entity, props.room.id, { per_page: READ }, signal));
watch(() => props.room, () => read.load(), { immediate: true });
const log = computed(() => read.data.value?.data ?? []);
const total = computed(() => read.data.value?.meta?.total ?? 0);

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

/** Whoever a link was made out to, the first first; and whoever the log names that has no link here any more. */
const guests = computed(() => {
    const held = [...props.room.links].sort((a, b) => a.issued_at.localeCompare(b.issued_at)).map((link) => ({ key: link.holder, name: link.holder, came: link.first_opened_at, state: link.state === 'standing' ? null : inLocale(link.state_label, 'name', locale.value) }));
    const named = new Set(held.map(({ key }) => key));
    const others = [...new Set(log.value.filter(({ through }) => through && !named.has(through)).map(({ through }) => through))].map((name) => ({ key: name, name, came: null, state: null }));

    return [...held, ...others].map((guest) => ({ ...guest, came: guest.came ?? log.value.findLast(({ action, through }) => action === 'dataroom.entered' && through === guest.key)?.at ?? null }));
});

const did = (action, guest, paper) => log.value.some((row) => row.action === action && row.through === guest.key && row.document && !row.document.masked && row.document.title === paper.title && row.document.version === paper.version);
const papers = computed(() => props.room.documents.filter(({ released }) => released).map((paper) => ({
    key: paper.id,
    name: titleOf(paper, locale.value) ?? t('legal.document.nameWithheld'),
    by: guests.value.map((guest) => ({ guest, what: did('dataroom.document_downloaded', guest, paper) ? 'took' : did('dataroom.document_viewed', guest, paper) ? 'looked' : 'not' })),
})));
/** What somebody did with a paper, in words. */
const SAID = computed(() => ({ looked: t('legal.room.seen.looked'), took: t('legal.room.seen.took'), not: t('legal.room.seen.not') }));
const anyLooked = computed(() => papers.value.some(({ by }) => by.some(({ what }) => what !== 'not')));
const namesOf = (paper, what) => paper.by.filter((one) => one.what === what).map(({ guest }) => asWritten(guest.name));

const notes = computed(() => [
    ...log.value.filter(({ action }) => action === 'dataroom.access_refused').map((row) => t('legal.room.seen.refused', { who: asWritten(row.through ?? row.by ?? t('legal.room.log.nobody')), on: day(row.at), why: row.why ? inLocale(row.why, 'name', locale.value) : t('legal.adviser.log.other') })),
    total.value > log.value.length ? t('legal.room.seen.latest', { n: formatNumber(log.value.length, { locale: locale.value }) }) : null,
].filter(Boolean).map(isolateFigures));
</script>

<template>
  <ResourceState :resource="read" :rows="3">
    <p v-if="!anyLooked" class="none">{{ t('legal.room.seen.noneLooked') }}</p>
    <template v-else>
      <table class="seen">
        <thead>
          <tr>
            <th scope="col">{{ t('legal.room.seen.paper') }}</th>
            <th v-for="guest in guests" :key="guest.key" scope="col">
              <bdi>{{ guest.name }}</bdi>
              <span class="seen__under">{{ guest.came ? isolateFigures(t('legal.room.seen.came', { on: day(guest.came) })) : t('legal.room.seen.never') }}</span>
              <span v-if="guest.state" class="seen__under">{{ guest.state }}</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="paper in papers" :key="paper.key">
            <th scope="row"><bdi>{{ paper.name }}</bdi></th>
            <td v-for="one in paper.by" :key="one.guest.key"><i class="mark" :class="`mark--${one.what}`" aria-hidden="true" /><span class="sr-only">{{ SAID[one.what] }}</span></td>
          </tr>
        </tbody>
      </table>
      <ul class="key" aria-hidden="true">
        <li v-for="what in ['looked', 'took', 'not']" :key="what"><i class="mark" :class="`mark--${what}`" />{{ SAID[what] }}</li>
      </ul>
      <!-- On a phone the columns have no room: each paper says in words who did what. -->
      <ul class="told">
        <li v-for="paper in papers" :key="paper.key">
          <p class="told__name"><bdi>{{ paper.name }}</bdi></p>
          <template v-for="what in ['took', 'looked', 'not']" :key="what">
            <p v-if="namesOf(paper, what).length > 0" class="told__who"><i class="mark" :class="`mark--${what}`" aria-hidden="true" />{{ SAID[what] }}: <bdi v-for="(name, at) in namesOf(paper, what)" :key="name">{{ name }}{{ at < namesOf(paper, what).length - 1 ? (locale === 'ar' ? '، ' : ', ') : '' }}</bdi></p>
          </template>
        </li>
      </ul>
    </template>
    <ListNotes v-if="notes.length > 0" :notes="notes" />
  </ResourceState>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-3); }
.seen { inline-size: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.seen th, .seen td { padding: var(--space-2) var(--space-3); text-align: center; vertical-align: middle; }
.seen th:first-child { padding-inline-start: 0; text-align: start; }
.seen thead th { vertical-align: bottom; font-weight: var(--weight-word); color: var(--text); border-block-end: 1px solid var(--line); }
.seen tbody th { font-size: var(--type-2); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.seen__under { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
/* A mark by its shape: full for a look, full within a ring for a copy that left, a ring alone for a paper nobody opened. */
.mark { display: inline-block; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); vertical-align: middle; }
.mark--looked { background: var(--sky); }
.mark--took { background: var(--sky); box-shadow: 0 0 0 2px var(--tile, var(--surface)), 0 0 0 4px var(--sky); }
.mark--not { box-shadow: inset 0 0 0 2px var(--text-3); opacity: 0.6; }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-muted); }
.key li, .told__who { display: flex; align-items: center; gap: var(--space-2); }
.told { display: none; margin: 0; padding: 0; list-style: none; }
.told li + li { margin-block-start: var(--space-4); }
.told__name { margin: 0 0 var(--space-1); font-size: var(--type-2); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.told__who { flex-wrap: wrap; margin: 0; min-block-size: 28px; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@container (max-width: 34rem) {
    .seen, .key { display: none; }
    .told { display: block; }
}
</style>
