<script setup>
/*
 * What has been done to one record, by whom and when: the latest first.
 *
 * Words for what changed only where the page has them. The rest is still named, so that nothing done
 * to a record goes unsaid.
 */
import { formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Rows of a `history` answer. One may also say what it was `about`, and `why` in the words of whoever did it. */
    rows: { type: Array, required: true },
    /** `(field, value) => string|null`: a stored value in words. */
    words: { type: Function, default: () => null },
});

const { t, locale } = useI18n();

const act = (row) => t(`admin.audit.actions.${row.action}`, {}, row.action);

/** What it became, and what it was before where it was something. */
function became(row) {
    return Object.entries(row.changes ?? {})
        .map(([field, { from, to }]) => {
            const now = props.words(field, to);
            const before = from === null ? null : props.words(field, from);
            if (!now) return null;

            return before && before !== now ? t('legal.frame.was', { now, before }) : now;
        })
        .filter(Boolean);
}

const told = (row) => [...(row.about ?? []), ...became(row)].join(locale.value === 'ar' ? '، ' : ', ');
</script>

<template>
  <ol class="trail">
    <li v-for="row in rows" :key="row.id" class="trail__act">
      <div>
        <p class="trail__what">{{ act(row) }}<template v-if="told(row)">: {{ told(row) }}</template></p>
        <p v-if="row.why" class="trail__why"><bdi>{{ row.why }}</bdi></p>
      </div>
      <p class="trail__who"><bdi>{{ row.actor_name ?? t('legal.frame.byItself') }}</bdi><bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
    </li>
  </ol>
</template>

<style scoped>
.trail { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
.trail__act { padding-block: 10px; border-block-end: 1px solid var(--border); }
.trail__act:last-child { border-block-end: 0; }
.trail__act > div { min-width: 0; overflow-wrap: anywhere; }
.trail__what { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.trail__why { margin: 2px 0 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.trail__who { display: flex; flex-wrap: wrap; gap: 0 12px; margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--text-muted); }
@container (min-width: 40rem) {
    .trail__act { display: flex; align-items: baseline; justify-content: space-between; gap: 24px; }
    .trail__who { flex: none; }
}
</style>
