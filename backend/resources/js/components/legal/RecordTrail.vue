<script setup>
/*
 * What has been done to one record, by whom and when: the latest first.
 *
 * Words for what changed only where the page has them. The rest is still named, so that nothing done
 * to a record goes unsaid.
 */
import { formatDateTime } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { written } from '../../lib/legalRequests.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    /**
     * Rows of a `history` answer. One may also say what it was `about`, `why` in the words of whoever did it,
     * the `papers` it rests on, and in `said` each particular that changed: `{ label, now, was }`.
     */
    rows: { type: Array, required: true },
    /** `(field, value) => string|null`: a stored value in words. */
    words: { type: Function, default: () => null },
});

const { t, locale } = useI18n();
const opens = useOpenable();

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

/** A line for each particular, with what it is now and what it was. What was taken out says so. */
const particulars = (row) => (row.said ?? []).filter(({ now, was }) => now || was).map(({ label, now, was }) => {
    const is = now ? written(now, locale.value) : t('legal.frame.takenOut');

    return { label: said(label, locale.value), is: was ? t('legal.frame.was', { now: is, before: written(was, locale.value) }) : is };
});
</script>

<template>
  <ol class="trail">
    <li v-for="row in rows" :key="row.id" class="trail__act">
      <div>
        <p class="trail__what">{{ act(row) }}<template v-if="told(row)">: {{ told(row) }}</template></p>
        <p v-for="one in particulars(row)" :key="one.label" class="trail__line">{{ one.label }}: {{ one.is }}</p>
        <p v-if="row.why" class="trail__why"><bdi>{{ row.why }}</bdi></p>
        <p v-else-if="row.why_withheld" class="trail__why">{{ t('legal.frame.whyWithheld') }}</p>
        <p v-for="(paper, index) in row.papers ?? []" :key="index" class="trail__line">
          {{ t('legal.frame.paper') }}:
          <router-link v-if="opens(paper.href)" :to="paper.href"><bdi>{{ said(paper, locale) }}</bdi></router-link>
          <bdi v-else>{{ said(paper, locale) }}</bdi>
        </p>
      </div>
      <p class="trail__who"><bdi>{{ row.actor_name ?? t('legal.frame.byItself') }}</bdi><bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
    </li>
  </ol>
</template>

<style scoped>
.trail { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
.trail__act { padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.trail__act:last-child { border-block-end: 0; }
.trail__act > div { min-width: 0; overflow-wrap: anywhere; }
.trail__what { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.trail__line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.trail__line a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.trail__why { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.trail__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
@container (min-width: 40rem) {
    .trail__act { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-5); }
    .trail__who { flex: none; }
}
</style>
