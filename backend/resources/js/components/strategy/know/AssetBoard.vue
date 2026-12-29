<script setup>
/*
 * Where the company can be found, as doors: each place and each account is one, lit where the last visit read it, crossed where it is gone,
 * half where something was held back, and hatched where nobody was there yet. The door leads to what is known of the place. With many of them
 * the doors are narrower and the name is said by the door itself.
 *
 *     <AssetBoard :groups="[{ key, name, items: [{ id, name, to, look, says }] }]" :label />
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';

const props = defineProps({ groups: { type: Array, required: true }, label: { type: String, required: true } });
/** An address turns over after a stop or a stroke and not in the middle of a word. */
const partsOf = (name) => name.match(/[^./]+[./]?|[./]/g) ?? [name];
const isMany = computed(() => props.groups.reduce((sum, { items }) => sum + items.length, 0) > 9);
</script>

<template>
  <div class="doors" :class="{ 'is-many': isMany }" role="group" :aria-label="label">
    <section v-for="group in groups" :key="group.key" :style="{ '--held': group.items.length }">
      <ul><li v-for="one in group.items" :key="one.id">
        <RouterLink :to="one.to" :title="`${one.name}. ${one.says}`" :aria-label="`${one.name}. ${one.says}`"><i :class="`is-${one.look}`" aria-hidden="true" /><span v-if="!isMany"><bdi><template v-for="(part, at) in partsOf(one.name)" :key="at">{{ part }}<wbr></template></bdi></span></RouterLink>
      </li></ul>
      <h3>{{ group.name }}</h3>
    </section>
  </div>
</template>

<style scoped>
.doors { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-4) var(--space-5); margin-block-start: auto; }
.doors section { flex: var(--held) 1 0; min-inline-size: min(100%, calc(var(--held) * 84px)); }
.doors h3 { margin: var(--space-3) 0 0; padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.doors ul { display: flex; align-items: stretch; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.doors li { flex: 1 1 0; min-inline-size: 0; max-inline-size: 150px; }
.doors a { display: grid; gap: var(--space-2); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); text-decoration: none; }
.doors a:hover bdi { text-decoration: underline; }
.doors a:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; border-radius: var(--corner-inner); }
/* Two lines of a name; the whole of it stands in the list. */
.doors span { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; min-block-size: 2lh; overflow-wrap: anywhere; unicode-bidi: plaintext; }
.doors i { position: relative; display: block; block-size: 132px; border-radius: var(--corner-pill) var(--corner-pill) var(--corner-small) var(--corner-small); }
.doors .is-read { background: linear-gradient(180deg, var(--teal-lit), var(--teal-deep)); }
.doors .is-gone { box-shadow: inset 0 0 0 3px var(--coral-hue); background: linear-gradient(to top right, transparent calc(50% - 1.5px), var(--coral-hue) calc(50% - 1.5px) calc(50% + 1.5px), transparent calc(50% + 1.5px)), linear-gradient(to top left, transparent calc(50% - 1.5px), var(--coral-hue) calc(50% - 1.5px) calc(50% + 1.5px), transparent calc(50% + 1.5px)); }
.doors .is-held { box-shadow: inset 0 0 0 3px var(--amber-hue); background: linear-gradient(to top, var(--amber-hue) 50%, transparent 50%); }
.doors .is-never { box-shadow: inset 0 0 0 2px var(--rest-lit); background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.is-many { gap: var(--space-4); }
.is-many section { min-inline-size: 0; }
.is-many ul { flex-wrap: wrap; gap: var(--space-2); }
.is-many li { flex: 0 0 44px; }
.is-many i { block-size: 62px; }
@media (max-width: 640px) { .doors ul { gap: var(--space-2); } .doors i { block-size: 96px; } .doors li { max-inline-size: 78px; } .doors section { flex-basis: 100%; } .is-many i { block-size: 62px; } .is-many section { flex-basis: auto; } }
</style>
