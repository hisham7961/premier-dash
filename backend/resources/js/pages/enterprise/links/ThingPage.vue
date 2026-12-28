<script setup>
/* What one thing is made of, how each part was found to belong to it, and every decision about it with the way to take it back. */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { nameOf, SURE } from '../../../lib/enterprise/things.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useThingActs } from '../../../composables/useThingActs.js';

const route = useRoute();
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.links.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const at = (moment) => formatDateTime(moment, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/things/${route.params.thing}`), { also: () => route.params.thing });
const thing = computed(() => answer.data.value?.data ?? null);
const mayDecide = computed(() => thing.value.joined_into === null && !thing.value.parts.some(({ hidden }) => hidden));
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const ticked = ref([]);
watch(thing, () => { ticked.value = []; });
const { dialog, split, join, undo } = useThingActs(answer.load);
const questions = computed(() => thing.value.questions.map((one) => ({
    key: one.id, name: one.theirs[0]?.hidden ? word('hidden') : nameOf(one.theirs[0], locale.value), to: { path: `/enterprise/matches/${one.id}`, query: entity.value }, about: [say(one.rule.title)], state: say(one.sureness.title), tone: SURE[one.sureness.key],
})));
</script>

<template>
  <EnterprisePage :title="thing ? say(thing.name) : t('enterprise.links.pages.thing')" :subtitle="thing ? word('number', { number: thing.id }) : null">
    <template v-if="thing && mayDecide" #actions><UiButton variant="secondary" @click="join(thing)">{{ word('joinWith') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="8" page>
      <p v-if="thing.joined_into" class="quiet">{{ word('joinedInto') }} <OpenableLink :to="{ path: `/enterprise/things/${thing.joined_into}`, query: entity }">{{ word('openThat') }}</OpenableLink></p>
      <p v-else-if="!mayDecide" class="quiet">{{ word('mayNotDecide') }}</p>
      <PageSection :title="word('parts')" :subtitle="mayDecide && thing.parts.length > 1 ? word('partsHow') : null">
        <ul v-if="thing.parts.length > 0" class="parts">
          <li v-for="part in thing.parts" :key="part.id">
            <label v-if="mayDecide && thing.parts.length > 1" class="parts__tick"><input v-model="ticked" type="checkbox" :value="part.id"><span class="sr-only">{{ word('choose', { what: nameOf(part, locale) }) }}</span></label>
            <div class="parts__who">
              <strong><bdi>{{ part.hidden ? word('hidden') : nameOf(part, locale) }}</bdi></strong>
              <span><bdi>{{ say(part.origin) }}</bdi></span><span v-if="part.calls"><bdi>{{ say(part.calls) }}</bdi></span>
              <OpenableLink v-if="part.link" :to="part.link">{{ word('openInOdoo') }}</OpenableLink>
            </div>
            <div class="parts__why"><span>{{ say(part.rule.title) }}</span><span>{{ word('since', { at: at(part.since) }) }}</span></div>
            <StatusChip :label="say(part.sureness.title)" :tone="SURE[part.sureness.key]" />
          </li>
        </ul>
        <UiButton v-if="ticked.length > 0" class="parts__split" variant="secondary" :disabled="ticked.length === thing.parts.length" @click="split(thing, ticked)">{{ word('splitThese') }}</UiButton>
        <p v-if="ticked.length > 0 && ticked.length === thing.parts.length" class="quiet">{{ word('leaveOne') }}</p>
        <p v-if="thing.view" class="quiet"><OpenableLink :to="thing.view">{{ word('fromAllSides') }}</OpenableLink></p>
      </PageSection>
      <PageSection v-if="questions.length > 0" :title="word('stillAsked')"><RowList :rows="questions" /></PageSection>
      <PageSection :title="word('decisions')">
        <NothingYet v-if="thing.changes.length === 0" :text="word('noDecisions')" />
        <ul v-else class="parts">
          <li v-for="one in thing.changes" :key="one.id">
            <div class="parts__who"><strong>{{ say(one.act.title) }}</strong><span><bdi>{{ one.by ?? word('byRule') }}</bdi></span><span>{{ at(one.at) }}</span></div>
            <p class="parts__why"><bdi>{{ say(one.why) }}</bdi></p>
            <UiButton v-if="one.may_undo && mayDecide" size="sm" variant="ghost" @click="undo(one)">{{ word('undo') }}</UiButton>
          </li>
        </ul>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.parts { list-style: none; margin: 0; padding: 0 var(--space-4); background: var(--surface); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); }
.parts li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3) 0; border-top: 1px solid var(--border); }
.parts li:first-child { border-top: 0; }
.parts__tick { display: grid; place-items: center; width: 40px; min-height: 40px; cursor: pointer; }
.parts__tick input { width: 18px; height: 18px; accent-color: var(--brand-600); }
.parts__who { flex: 2 1 240px; display: flex; flex-wrap: wrap; gap: 0 var(--space-3); min-width: 0; }
.parts__who strong { flex-basis: 100%; overflow-wrap: anywhere; }
.parts__who span, .parts__why { color: var(--text-muted); font-size: var(--type-1); }
.parts__why { flex: 2 1 220px; display: grid; margin: 0; overflow-wrap: anywhere; }
.parts__who a, .quiet a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.parts__split { margin-top: var(--space-3); }
.quiet { margin: var(--space-3) 0; color: var(--text-muted); line-height: var(--leading-body); }
</style>
