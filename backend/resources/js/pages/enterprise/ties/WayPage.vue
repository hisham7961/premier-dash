<script setup>
/* From an order to its money and back: one sale with its words, every record on the way, and what does not agree. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseTable from '../../../components/enterprise/ties/CaseTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import TieList from '../../../components/enterprise/ties/TieList.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';

const { kind, origin, key } = useRoute().params;
const { t, tn, locale } = useI18n();
const word = (name, values) => t(`enterprise.ties.${name}`, values);
const say = (one) => sentenceOf(one, locale.value);
const answer = useEnterpriseResource((ask) => ask(`/money/way/${kind}/${encodeURIComponent(origin)}/${encodeURIComponent(key)}`));
const { dialog, confirm, undo } = useMoneyActs(answer.load);
const way = computed(() => answer.data.value?.data ?? null);
const title = computed(() => (way.value === null ? null : `${say(way.value.start.kind.title)} ${way.value.start.name}`));
const isHere = (side) => side.key === way.value.start.key && side.origin === way.value.start.origin && side.kind.key === way.value.start.kind.key;
</script>

<template>
  <EnterprisePage :title="title ?? t('enterprise.ties.pages.way')" :subtitle="way?.start.place ?? null">
    <ResourceState :resource="answer" :rows="8" page>
      <PageSection v-if="way.sale" :title="word('oneSale')" :subtitle="word('oneSaleNote')">
        <dl class="words">
          <div v-for="one in way.sale.words" :key="one.key">
            <dt>{{ say(one.title) }}</dt>
            <dd><template v-if="one.hidden">{{ word('hidden') }}</template><template v-else><ViewFigure v-for="amount in one.amounts" :key="amount.currency" :metric="amount" /><small>{{ say(one.state.title) }}</small></template></dd>
          </div>
        </dl>
        <p v-if="way.sale.same > 0" class="quiet">{{ tn('enterprise.ties.sameSale', way.sale.same) }}</p>
      </PageSection>
      <PageSection v-if="way.cases.length > 0" :title="word('doesNotAgree')"><CaseTable :cases="way.cases" /></PageSection>
      <PageSection :title="word('onTheWay')">
        <section v-for="level in way.levels" :key="level.key" class="level">
          <SideLine v-for="side in level.sides" :key="`${side.origin}${side.key}`" :side="side" :still="isHere(side)" />
          <p v-if="level.count > level.sides.length" class="quiet">{{ word('andMore', { n: level.count - level.sides.length }) }}</p>
        </section>
      </PageSection>
      <PageSection :title="word('whyTied')">
        <NothingYet v-if="way.ties.length === 0" :text="word('nothingTied')" />
        <TieList v-else :ties="way.ties" :may-decide="way.may.decide" @confirm="confirm" @undo="undo" />
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.words { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.words dt { font-size: var(--type-1); color: var(--text-muted); }
.words dd { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-3); font-weight: 500; }
.words small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.level { display: grid; gap: var(--space-2); padding: var(--space-3) 0; border-top: 1px solid var(--border); }
.level:first-child { border-top: 0; }
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
