<script setup>
/* What an adviser did here and what was done about them, a page at a time, the latest first. */
import { computed, ref, watch } from 'vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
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
/** A page that was opened is named by the part of the center it is in and by the record, and a refusal by its reason. */
const more = ({ area_label: area, about, why }) => {
    const line = [area && inLocale(area, 'name', locale.value), about && inLocale(about, 'name', locale.value), why && t(`legal.adviser.log.why.${why}`, {}, '')].filter(Boolean).join(': ');

    return line.charAt(0).toUpperCase() + line.slice(1);
};
</script>

<template>
  <ResourceState :resource="log" :rows="5">
    <NothingYet v-if="rows.length === 0" :text="t('legal.adviser.log.none')" />
    <template v-else>
      <ol class="log">
        <li v-for="row in rows" :key="row.id">
          <p>{{ t(`admin.audit.actions.${row.action}`, {}, t('legal.adviser.log.other')) }}<span v-if="more(row)" class="quiet">{{ more(row) }}</span></p>
          <p class="log__who"><bdi>{{ row.by ?? t('legal.frame.byItself') }}</bdi><bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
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
.quiet { display: block; font-size: var(--type-1); color: var(--text-muted); }
.log .log__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-0); color: var(--text-muted); }
@container (min-width: 40rem) {
    .log li { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-5); }
    .log__who { flex: none; }
}
</style>
