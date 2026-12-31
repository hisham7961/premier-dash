<script setup>
/*
 * What the reader asked of everybody who works for them, on threads that run out from the reader: each wish as its sentence, where it holds, when it was
 * said, and its two acts. Where nothing was said yet the threads end open.
 */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WhoFace from '../shared/WhoFace.vue';
import { directionOf } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ key, name, text, where, first, said, one, closed }]` in the order they are read. */
    wishes: { type: Array, required: true },
    /** How many are kept, and how many there is room for: `{ n, most, says }`. */
    room: { type: Object, default: null },
    /** How many kinds nothing was said of: so many threads end open. */
    unsaid: { type: Number, default: 0 },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['change', 'remove']);
const { t, locale } = useI18n();
const word = (key) => t(`workforce.memory.preferences.${key}`);
const auth = useAuthStore();
/** From the foot of the face down and out to the edge of the piece, where the kinds stand. */
const threadTo = (y) => `M 0 0 C 0 ${y}, ${6 + y / 8} ${y}, 100 ${y}`;
</script>

<template>
  <Tile rank="lead" :title="word('keptTo')" :grips="grips">
    <p v-if="room && room.n >= room.most" class="kept__full">{{ isolateFigures(room.says) }}</p>
    <div class="kept">
      <WhoFace class="kept__me" :who="{ being: 'human', name: auth.user?.name ?? '' }" :size="72" />
      <svg v-if="wishes.length === 0 && unsaid > 0" class="kept__threads mirror" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path v-for="n in unsaid" :key="n" :d="threadTo(100 - (unsaid - n) * (56 / unsaid))" /></svg>
      <div v-if="wishes.length === 0" class="kept__none">
        <p>{{ word('none') }}</p>
        <slot />
      </div>
      <ul v-else>
        <li v-for="wish in wishes" :key="wish.key" :class="{ 'is-few': wishes.length < 3 }">
          <p class="kept__kind">{{ wish.name }}</p>
          <p class="kept__text"><bdi :dir="directionOf(wish.text, locale)">{{ wish.text }}</bdi></p>
          <p class="kept__where"><span>{{ wish.where }}</span><span>{{ isolateFigures(wish.said) }}</span><span v-if="wish.first">{{ word('more') }}</span></p>
          <div class="kept__acts">
            <UiButton v-if="!wish.closed" size="sm" :aria-label="`${word('change')}: ${wish.name}`" @click="emit('change', wish.one)">{{ word('change') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('remove')}: ${wish.name}`" @click="emit('remove', wish.one)">{{ word('remove') }}</UiButton>
          </div>
        </li>
      </ul>
    </div>
    <template v-if="room && room.n < room.most" #foot>
      <p class="kept__room"><span>{{ isolateFigures(room.says) }}</span><i aria-hidden="true"><b :style="{ inlineSize: `${(room.n / room.most) * 100}%` }" /></i></p>
    </template>
  </Tile>
</template>

<style scoped>
.kept__threads { position: absolute; inset-block: 80px 0; inset-inline-start: 36px; inline-size: calc(100% - 36px + var(--space-5)); block-size: calc(100% - 80px); overflow: visible; }
.kept__threads path { fill: none; stroke: var(--orchid-hue); stroke-width: 2; stroke-dasharray: 2 8; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.kept { position: relative; container: kept / inline-size; display: grid; grid-template-columns: 72px minmax(0, 1fr); align-items: start; flex: 1 1 auto; }
.kept p { margin: 0; overflow-wrap: anywhere; }
.kept__me { grid-area: 1 / 1; position: relative; z-index: 1; }
/* The rows lie under the face too, so that a thread can run down from it; what is over the first of them is cut off. */
.kept ul { grid-area: 1 / 1 / auto / -1; display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; overflow: hidden; }
.kept li { --line-of: 38px; --from: 36px; --room: 104px; --says: minmax(0, 1fr) auto; position: relative; display: grid; grid-template-columns: var(--room) var(--says); }
/* A thread out of the reader to each wish: down from the face, and round the corner to the first line of the sentence. */
.kept li::before { content: ''; position: absolute; inset-inline-start: var(--from); inline-size: calc(var(--room) - var(--from) - var(--space-3)); box-sizing: border-box; inset-block-start: calc(var(--line-of) - 100vh); block-size: 100vh; border: 0 solid var(--orchid-hue); border-inline-start-width: 2px; border-block-end-width: 2px; border-end-start-radius: var(--corner-tile); }
.kept li::after { content: ''; position: absolute; inset-block-start: calc(var(--line-of) - 6px); inset-inline-start: calc(var(--room) - var(--space-5)); inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--orchid-hue); }
.kept__kind { grid-column: 2; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.kept__text { grid-column: 2; max-inline-size: 48ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.kept .is-few { --line-of: 44px; }
.kept .is-few .kept__text { font-size: var(--type-5); }
.kept__where { grid-column: 2; display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin-block-start: var(--space-1) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.kept__acts { grid-column: 3; grid-row: 1 / span 3; display: flex; gap: var(--space-1); align-self: center; margin-inline-start: var(--space-4); }
.kept__none { position: relative; grid-column: 2; display: grid; gap: var(--space-4); justify-items: start; margin-inline-start: var(--space-5); }
.kept__none p { max-inline-size: 40ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.kept__full { margin: 0 0 var(--space-5); font-size: var(--type-2); line-height: var(--leading-body); color: var(--amber-ink); }
.kept__room { display: flex; align-items: center; gap: var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.kept__room i { flex: 0 1 180px; block-size: 6px; border-radius: var(--corner-pill); background: var(--up); }
.kept__room b { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-pill); background: var(--orchid-hue); }
/* Over the whole width the place and the day stand beside the sentence. */
@container kept (min-width: 900px) {
    .kept li { --says: minmax(0, 1.6fr) minmax(0, 1fr) 11rem; }
    .kept__where { grid-column: 3; grid-row: 1 / span 2; display: grid; align-content: center; margin: 0 !important; }
    .kept__acts { grid-column: 4; grid-row: 1 / span 2; justify-self: end; }
}
@container kept (max-width: 560px) {
    .kept li { --from: 35px; --room: 64px; --says: minmax(0, 1fr); }
    .kept li::before { border-end-start-radius: var(--corner-small); }
    .kept__acts { grid-column: 2; grid-row: auto; justify-self: start; margin-block-start: var(--space-2); margin-inline-start: 0; }
    .kept .is-few { --line-of: 38px; }
    .kept .is-few .kept__text { font-size: var(--type-4); }
    /* The face stands over them, and the threads come out of its foot. */
    .kept ul { grid-row: 2; }
    .kept__threads { display: none; }
    .kept__none { grid-area: 2 / 1 / auto / -1; margin: var(--space-4) 0 0; }
}
</style>
