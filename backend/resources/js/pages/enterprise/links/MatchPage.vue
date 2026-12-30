<script setup>
/*
 * One question: are these two the same? They stand face to face on one black piece, what differs first, the answer
 * and what a yes would move beside it on lime, and under that what speaks for it and against it. That is the whole page.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BothSides from '../../../components/enterprise/links/BothSides.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import EvidenceLines from '../../../components/enterprise/links/EvidenceLines.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MatchDecision from '../../../components/enterprise/links/MatchDecision.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import { nameOf } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useThingActs } from '../../../composables/useThingActs.js';

const route = useRoute();
const id = route.params.match;
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.links.${key}`);
const say = (one) => sentenceOf(one, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/matches/${id}`));
const match = computed(() => answer.data.value?.data ?? null);
const name = computed(() => (match.value === null ? null : (match.value.ours[0] && nameOf(match.value.ours[0], locale.value)) || say(match.value.name)));
/** What both sides say stands in the threads already, unless one of them is withheld. */
const isTold = computed(() => [...match.value.ours, ...match.value.theirs].every(({ hidden }) => !hidden));
const { dialog, yes, no, another } = useThingActs(answer.load);
const at = (thing) => (thing ? { path: `/enterprise/things/${thing}`, query: route.query.entity ? { entity: route.query.entity } : {} } : null);
const ways = computed(() => ({ ours: at(match.value.thing), theirs: match.value.other_thing === match.value.thing ? null : at(match.value.other_thing) }));
</script>

<template>
  <EnterprisePage :title="name ?? word('pages.match')" :subtitle="match ? say(match.rule.title) : null">
    <ResourceState :resource="answer" :rows="8" page>
      <Gripping form="step" stacked :wide="8" :rows="match.for.length + match.against.length > 0 ? [300, 120] : [200, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('bothSides')" :wide="12" :grips="grips">
            <BothSides :match="match" :ways="ways" />
          </Tile>
        </template>
        <template #beside="{ grips }"><MatchDecision :match="match" :way="ways.ours" :grips="grips" @yes="yes(match)" @no="no(match)" @another="another(match)" /></template>
        <Tile v-if="match.for.length + match.against.length > 0" :title="word('reasons')" :wide="12">
          <div class="reasons">
            <section v-if="match.against.length > 0"><h3>{{ word('speaksAgainst') }}</h3><EvidenceLines :lines="match.against" against :brief="isTold" /></section>
            <section v-if="match.for.length > 0"><h3>{{ word('speaksFor') }}</h3><EvidenceLines :lines="match.for" :brief="isTold" /></section>
          </div>
        </Tile>
      </Gripping>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.reasons { display: grid; gap: var(--space-4); margin-block-start: var(--space-3); }
.reasons h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
