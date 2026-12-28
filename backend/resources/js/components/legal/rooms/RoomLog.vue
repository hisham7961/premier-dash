<script setup>
/* What was done about a room and in it, through whose link, and who was turned away and why. */
import { computed, ref, watch } from 'vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `(params, signal) => Promise`: a page of the log. */
    load: { type: Function, required: true },
});

const { t, locale } = useI18n();
const asked = ref({ page: 1, per_page: 25 });
const log = useResource((signal) => props.load(asked.value, signal));
watch(asked, () => log.load(), { immediate: true });

const rows = computed(() => log.data.value?.data ?? []);
const about = ({ document, why }) => [
    document && (titleOf(document, locale.value) ?? t('legal.document.nameWithheld')),
    why && inLocale(why, 'name', locale.value),
].filter(Boolean);
/** A guest has no name here but the one their link was made out to. */
const who = ({ by, through }) => by ?? (through ? t('legal.room.log.through', { who: asWritten(through) }) : t('legal.room.log.nobody'));
</script>

<template>
  <ResourceState :resource="log" :rows="5">
    <NothingYet v-if="rows.length === 0" :text="t('legal.room.log.none')" />
    <template v-else>
      <ol class="log">
        <li v-for="row in rows" :key="row.id">
          <div>
            <p>{{ t(`admin.audit.actions.${row.action}`, {}, t('legal.adviser.log.other')) }}</p>
            <p v-for="line in about(row)" :key="line" class="quiet"><bdi>{{ line }}</bdi></p>
          </div>
          <p class="log__who"><bdi>{{ who(row) }}</bdi><bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
        </li>
      </ol>
      <TablePager v-if="log.data.value.meta.last_page > 1" :meta="log.data.value.meta" @page="asked = { ...asked, page: $event }" @per-page="asked = { page: 1, per_page: $event }" />
    </template>
  </ResourceState>
</template>

<style scoped>
.log {
    container-type: inline-size;
    margin: 0;
    padding: 0 var(--space-4);
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.log li { padding-block: var(--space-3); }
.log li + li { border-block-start: 1px solid var(--border); }
.log p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.log .quiet { font-size: var(--type-1); color: var(--text-muted); }
.log .log__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-0); color: var(--text-muted); }
@container (min-width: 40rem) {
    .log li { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-5); }
    .log__who { flex: none; }
}
</style>
