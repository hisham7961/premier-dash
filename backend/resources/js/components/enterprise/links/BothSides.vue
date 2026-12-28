<script setup>
/* What both sides say, line by line. On a narrow screen each line holds the two under each other, with whose they are. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidValue from './SaidValue.vue';
import { besideEachOther } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ match: { type: Object, required: true } });
const { t, locale } = useI18n();
const say = (one) => sentenceOf(one, locale.value);
const rows = computed(() => besideEachOther(props.match.ours, props.match.theirs));
const SIDES = ['ours', 'theirs'];
</script>

<template>
  <div class="both" role="table" :aria-label="t('enterprise.links.bothSides')">
    <div class="both__row both__row--head" role="row">
      <span role="columnheader"><span class="sr-only">{{ t('enterprise.links.what') }}</span></span>
      <div v-for="side in SIDES" :key="side" role="columnheader" class="both__whose">
        <strong>{{ t(`enterprise.links.${side}`) }}</strong>
        <ul>
          <li v-for="part in match[side]" :key="part.id">
            <bdi>{{ say(part.origin) }}</bdi>
            <span v-if="part.hidden" class="both__quiet">{{ t('enterprise.links.hidden') }}</span>
            <span v-else class="both__quiet"><bdi>{{ say(part.calls) }}</bdi></span>
            <span v-if="part.is_there === false" class="both__quiet">{{ t('enterprise.links.gone') }}</span>
            <OpenableLink v-if="part.link" :to="part.link">{{ t('enterprise.links.openInOdoo') }}</OpenableLink>
          </li>
        </ul>
      </div>
    </div>
    <div v-for="row in rows" :key="row.key" role="row" class="both__row" :class="{ 'both__row--differs': row.differs }">
      <span role="rowheader" class="both__field">{{ say(row.title) }}<span v-if="row.differs" class="both__differs">{{ t('enterprise.links.differs') }}</span></span>
      <div v-for="side in SIDES" :key="side" role="cell">
        <span class="both__side">{{ t(`enterprise.links.${side}`) }}</span>
        <p v-for="{ part, value } in row[side]" :key="part.id"><SaidValue :value="value" /><small v-if="match[side].length > 1"> <bdi>{{ say(part.origin) }}</bdi></small></p>
        <p v-if="row[side].length === 0" class="both__quiet">{{ t('enterprise.links.nothing') }}</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.both { background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.both__row { display: grid; grid-template-columns: 150px repeat(2, minmax(0, 1fr)); gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); border-top: 1px solid var(--border); }
.both__row:first-child { border-top: 0; }
.both__row--differs { background: var(--warning-tint); }
.both__whose ul { list-style: none; margin: var(--space-1) 0 0; padding: 0; display: grid; gap: var(--space-2); }
.both__whose li { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.both__whose a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.both__field { color: var(--text-muted); }
.both__differs { display: block; color: var(--warning-text); font-size: var(--type-0); font-weight: 500; }
.both p { margin: 0; overflow-wrap: anywhere; }
.both small, .both__quiet { color: var(--text-muted); font-size: var(--type-1); }
.both__side { display: none; }
@media (max-width: 720px) {
    .both__row { grid-template-columns: minmax(0, 1fr); }
    .both__side { display: block; color: var(--text-muted); font-size: var(--type-0); }
}
</style>
