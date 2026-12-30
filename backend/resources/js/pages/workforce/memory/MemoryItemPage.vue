<script setup>
/*
 * One thing an office remembers: its words and how long they held, with what stands between the reader and relying on them beside it; whose word it is and who was
 * told; then what is known of it. What may be done with it is what the server offers, and what answers the piece beside is done there.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import Gripping from '../../../components/layout/Gripping.vue';
import ItemStanding from '../../../components/workforce/memory/ItemStanding.vue';
import KnownOfIt from '../../../components/workforce/memory/KnownOfIt.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MayItBeRelied from '../../../components/workforce/memory/MayItBeRelied.vue';
import OpenableName from '../../../components/OpenableName.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoWasTold from '../../../components/workforce/memory/WhoWasTold.vue';
import WhoseWord from '../../../components/workforce/memory/WhoseWord.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { calledOf, whatStandsBetween, wordOf } from '../../../lib/workforce/memory.js';
import { useKnowledgeActs } from '../../../composables/useKnowledgeActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const id = Number(useRoute().params.knowledge);
const word = (key) => t(`workforce.memory.item.${key}`);

const read = useWorkforceResource((ask) => ask(`/knowledge/${id}`));
const item = computed(() => read.data.value?.data ?? null);
const { dialog, act } = useKnowledgeActs(() => read.load());
const begin = (one) => act(one, item.value, { keeps: item.value.may.includes('end') });

/** In the order they are most often wanted, the ones that take something away last. */
const ORDER = ['approve', 'correct', 'refuse', 'end', 'hold', 'release', 'forget'];
const ANSWERS = { waits: ['approve', 'refuse'], late: ['correct', 'end'] };
const matter = computed(() => whatStandsBetween(item.value));
const answers = computed(() => (ANSWERS[matter.value] ?? []).filter((one) => item.value.may.includes(one)));
const acts = computed(() => ORDER.filter((one) => item.value.may.includes(one) && !answers.value.includes(one)));

const wasTold = computed(() => (item.value.use?.times ?? 0) > 0);
/** Beside the words stands what is in the way, else who relied on them already, else whose word it is. */
const beside = computed(() => (matter.value ? 'matter' : wasTold.value ? 'told' : 'whose'));
/** What is known of it stands in the column beside the words, and under all of it where that column is full. */
const isFull = computed(() => beside.value === 'matter' && wasTold.value);
</script>

<template>
  <WorkforcePage v-if="item" :title="calledOf(item, t)">
    <template v-if="acts.length > 0" #actions>
      <UiButton v-for="one in acts" :key="one" :variant="one === 'forget' ? 'danger-quiet' : 'secondary'" @click="begin(one)">{{ t(`workforce.memory.act.${one}`) }}</UiButton>
    </template>
    <Gripping form="step" :wide="7" :rows="[168, 160]" stacked>
      <template #lead="{ grips }"><ItemStanding :item="item" :grips="grips" /></template>
      <template #beside="{ grips }">
        <MayItBeRelied v-if="beside === 'matter'" :item="item" :matter="matter" :acts="answers" :grips="grips" @act="begin" />
        <WhoWasTold v-else-if="beside === 'told'" :item="item" :grips="grips" />
        <WhoseWord v-else :item="item" :grips="grips" />
      </template>
      <WhoseWord v-if="beside !== 'whose'" :item="item" />
      <WhoWasTold v-if="isFull" :item="item" />
      <KnownOfIt v-else :item="item" />
    </Gripping>
    <TileGrid v-if="isFull || item.made_from_it.length > 0">
      <Tile v-if="item.made_from_it.length > 0" :wide="isFull ? 6 : 12" :title="word('made')">
        <ul class="made"><li v-for="one in item.made_from_it" :key="one.id"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ one.about ?? word('madeClosed') }}</bdi></OpenableName><span>{{ wordOf(t, 'kind', one.kind) }}</span></li></ul>
      </Tile>
      <KnownOfIt v-if="isFull" :item="item" :wide="item.made_from_it.length > 0 ? 6 : 12" />
    </TileGrid>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.memory.pages.memoryItem')">
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" />
  </WorkforcePage>
</template>

<style scoped>
.made { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: var(--space-3) var(--space-6); margin: 0; padding: 0; list-style: none; }
.made li { display: grid; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.made span { font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
</style>
