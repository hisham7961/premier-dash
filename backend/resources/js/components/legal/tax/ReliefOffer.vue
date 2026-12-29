<script setup>
/*
 * A relief the approved rules name, as an offer: what it takes off or would take off, large, and what the rule reads before it can,
 * each condition with the mark of what the record holds. What only would come off is hatched, so an offer nobody has shown is never
 * read as money saved. Every one waits for a qualified person.
 */
import FigureText from '../../ui/FigureText.vue';
import Piece from '../../layout/Piece.vue';
import StatusChip from '../../StatusChip.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ title, about, standing, tone, review, conditions: [{ key, line, isMet }], worth, worthLabel, isSure, share, why }` */
    offer: { type: Object, required: true },
});

const { t } = useI18n();
</script>

<template>
  <Piece as="article" class="offer">
    <header><h2>{{ isolateFigures(offer.title) }}</h2><StatusChip :tone="offer.tone" :label="offer.standing" /></header>
    <div class="offer__open">
      <div class="offer__worth">
        <template v-if="offer.worth">
          <p class="offer__label">{{ offer.worthLabel }}</p>
          <p class="offer__figure" :class="{ 'offer__figure--none': offer.why }"><FigureText :metric="offer.worth" /></p>
          <span class="offer__bar" :class="{ 'offer__bar--open': !offer.isSure || offer.share === null }" :style="{ inlineSize: offer.share === null ? '72px' : `max(8px, ${offer.share}%)` }" aria-hidden="true" />
          <p v-if="offer.why" class="offer__why">{{ isolateFigures(offer.why) }}</p>
        </template>
        <div class="offer__about"><p v-for="line in offer.about" :key="line">{{ isolateFigures(line) }}</p></div>
      </div>
      <section v-if="offer.conditions.length > 0" class="offer__reads">
        <h3>{{ t('legal.taxWork.alternatives.conditions') }}</h3>
        <ul>
          <li v-for="condition in offer.conditions" :key="condition.key" :class="{ met: condition.isMet }"><span aria-hidden="true"><UiIcon v-if="condition.isMet" name="check" :size="16" /></span>{{ isolateFigures(condition.line) }}</li>
        </ul>
        <p class="offer__review">{{ offer.review }}.</p>
      </section>
      <p v-else class="offer__review">{{ offer.review }}.</p>
    </div>
  </Piece>
</template>

<style scoped>
.offer { display: grid; align-content: start; gap: var(--space-5); padding: var(--space-5); container-type: inline-size; }
.offer header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.offer h2 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.offer p { margin: 0; }
.offer__open { display: grid; gap: var(--space-6); }
.offer__worth { display: grid; align-content: start; gap: var(--space-2); min-width: 0; }
.offer__label, .offer h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.offer__figure { font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.offer__figure--none { font-size: var(--type-4); color: var(--text-2); }
.offer__bar { display: block; block-size: 24px; border-radius: var(--corner-small); background: var(--sky); }
.offer__bar--open { background: repeating-linear-gradient(135deg, var(--sky) 0 2.5px, transparent 2.5px 7px); box-shadow: inset 0 0 0 1.5px var(--sky); }
.offer__why, .offer__about { max-width: 40rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.offer__about { margin-block-start: var(--space-3); }
.offer__reads { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.offer ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.offer li { display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: var(--space-3); align-items: center; font-size: var(--type-2); line-height: var(--leading-head); color: var(--text); }
.offer li > span { display: grid; place-items: center; inline-size: 28px; block-size: 28px; border: 1.5px dashed var(--hatch); border-radius: 50%; }
.offer li.met > span { border: 0; background: var(--sky-fill); color: var(--sky-on); }
.offer__review { font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text-2); }
@container (min-width: 860px) { .offer__open { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
</style>
