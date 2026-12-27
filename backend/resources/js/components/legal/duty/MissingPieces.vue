<script setup>
/*
 * What nobody has told this platform, and where to go and tell it.
 *
 * One piece can hold up nine filings, so it is one line and names them.
 */
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { pieceName, said, wayOut } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

defineProps({
    /** Pieces of a `missing` answer. */
    pieces: { type: Array, required: true },
});

const { t, locale } = useI18n();
const opens = useOpenable();

const nameOf = (piece) => pieceName(piece, { t, locale: locale.value });
const waiting = (piece) => formatList([...new Set((piece.obligations ?? []).map((duty) => asWritten(said(duty.title, locale.value))))], locale.value);

/** The page a piece is supplied on. The server names one only where there is one, and not everybody can open it. */
const wayTo = ({ remediation: { path } }) => (opens(path) ? { to: path, label: wayOut(path, t) } : null);
</script>

<template>
  <ul class="pieces">
    <li v-for="piece in pieces" :key="`${piece.stops}-${piece.input}-${piece.why.code}`" class="piece">
      <div class="piece__what">
        <p class="piece__name"><bdi>{{ nameOf(piece) }}</bdi></p>
        <p class="piece__line">{{ said(piece.why, locale) }} {{ said(piece.remediation, locale) }}</p>
        <p v-if="piece.obligations" class="piece__line">{{ isolateFigures(t('legal.duty.holdsUp', { duties: waiting(piece) })) }}</p>
      </div>
      <router-link v-if="wayTo(piece)" :to="wayTo(piece).to" class="piece__go">{{ wayTo(piece).label }}</router-link>
    </li>
  </ul>
</template>

<style scoped>
.pieces {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.piece {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-2) var(--space-5);
    padding: var(--space-3) var(--space-4);
}
.piece + .piece { border-block-start: 1px solid var(--border); }
.piece__what { flex: 1 1 22rem; min-width: 0; }
.piece__name { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.piece__line { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.piece__go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
