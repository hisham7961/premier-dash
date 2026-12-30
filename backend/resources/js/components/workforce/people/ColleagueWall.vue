<script setup>
/*
 * The colleagues of an office side by side, each with their letters large, what they are, their part here and whom they work for. Who has
 * left stands with the day they worked until.
 */
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { partOf } from '../../../lib/workforce/colleagues.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `people` of `GET people`, each with `who`. */
    people: { type: Array, required: true },
    past: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.people.${key}`);
const own = (one, key) => inLocale(one, key, locale.value);
</script>

<template>
  <ul class="wall">
    <li v-for="one in people" :key="one.id">
      <WhoFace :who="one.who" :size="96" />
      <h3><OpenableName :to="one.who.to"><bdi>{{ own(one.who, 'name') }}</bdi></OpenableName></h3>
      <p><bdi>{{ inOneLine([own(one.who, 'title'), own(one.who, 'department')], locale) }}</bdi></p>
      <dl>
        <div><dt>{{ word('part') }}</dt>{{ ' ' }}<dd>{{ partOf(one, t) }}</dd></div>
        <div><dt>{{ word('manager') }}</dt>{{ ' ' }}<dd><bdi>{{ own(one.manager, 'name') ?? t('workforce.parts.nobody') }}</bdi></dd></div>
        <div v-if="past"><dt>{{ word('until') }}</dt>{{ ' ' }}<dd>{{ formatDate(one.until_on, locale) }}</dd></div>
      </dl>
    </li>
  </ul>
</template>

<style scoped>
.wall { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr)); gap: var(--space-6) var(--space-5); margin: 0; padding: 0; list-style: none; }
.wall li { min-width: 0; overflow-wrap: anywhere; }
.wall h3 { margin: var(--space-3) 0 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.wall p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.wall dl { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.wall dl div { display: flex; gap: var(--space-2); }
.wall dt { color: var(--text-3); }
.wall dd { margin: 0; font-weight: var(--weight-name); }
@media (max-width: 640px) {
    .wall { gap: var(--space-5); }
    .wall li { display: grid; grid-template-columns: 72px minmax(0, 1fr); column-gap: var(--space-4); }
    .wall li > :deep(.face) { grid-row: 1 / 4; inline-size: 72px !important; block-size: 72px !important; }
    .wall li > :not(:first-child) { grid-column: 2; margin-block-start: 0; }
}
</style>
