<script setup>
/* One question: both sides line by line, what speaks for it and against it, what a yes moves, and the answer. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BothSides from '../../../components/enterprise/links/BothSides.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import EvidenceLines from '../../../components/enterprise/links/EvidenceLines.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatMoves from '../../../components/enterprise/links/WhatMoves.vue';
import { nameOf, SURE } from '../../../lib/enterprise/things.js';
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
const isOpen = computed(() => match.value.state.key === 'proposed' && match.value.touches !== null);
const name = computed(() => (match.value === null ? null : (match.value.ours[0] && nameOf(match.value.ours[0], locale.value)) || say(match.value.name)));
const { dialog, yes, no, another } = useThingActs(answer.load);
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
</script>

<template>
  <EnterprisePage :title="name ?? t('enterprise.links.pages.match')" :subtitle="match ? say(match.rule.title) : null">
    <ResourceState :resource="answer" :rows="8" page>
      <div class="stands">
        <StatusChip v-if="isOpen" :label="say(match.sureness.title)" :tone="SURE[match.sureness.key]" />
        <StatusChip v-else :label="say(match.state.title)" />
        <template v-if="isOpen && match.may_decide">
          <UiButton @click="yes(match)">{{ word('yes') }}</UiButton>
          <UiButton variant="secondary" @click="no(match)">{{ word('no') }}</UiButton>
          <UiButton variant="ghost" @click="another(match)">{{ word('another') }}</UiButton>
        </template>
      </div>
      <p v-if="isOpen && !match.may_decide" class="quiet">{{ word('mayNotDecide') }}</p>
      <PageSection :title="word('bothSides')"><BothSides :match="match" /></PageSection>
      <div class="reasons">
        <PageSection :title="word('speaksFor')"><EvidenceLines :lines="match.for" /></PageSection>
        <PageSection v-if="match.against.length > 0" :title="word('speaksAgainst')"><EvidenceLines :lines="match.against" against /></PageSection>
        <PageSection v-if="match.touches" :title="word('moves.title')"><WhatMoves :touches="match.touches" /></PageSection>
      </div>
      <p class="ways">
        <OpenableLink :to="{ path: `/enterprise/things/${match.thing}`, query: entity }">{{ word('madeOf') }}</OpenableLink>
        <OpenableLink v-if="match.other_thing && match.other_thing !== match.thing" :to="{ path: `/enterprise/things/${match.other_thing}`, query: entity }">{{ word('otherMadeOf') }}</OpenableLink>
      </p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-4); }
.reasons { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 0 var(--space-6); }
.quiet { margin: 0 0 var(--space-4); color: var(--text-muted); line-height: var(--leading-body); }
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-2) 0 0; }
.ways a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
