<script setup>
/* The pieces, each kind once; two that grip, in both ways; and the compositions that are parts of their own. */
import { ref } from 'vue';
import { L, net } from '../figures.js';
import AgainstBefore from '../../../backend/resources/js/components/ChangeBadge.vue';
import DayLine from '../../../backend/resources/js/components/DayLine.vue';
import CenterLight from '../../../backend/resources/js/components/frame/CenterLight.vue';
import DotCount from '../../../backend/resources/js/components/layout/DotCount.vue';
import Gripping from '../../../backend/resources/js/components/layout/Gripping.vue';
import NeedsYou from '../../../backend/resources/js/components/layout/NeedsYou.vue';
import Story from '../../../backend/resources/js/components/layout/Story.vue';
import StoryPart from '../../../backend/resources/js/components/layout/StoryPart.vue';
import Tile from '../../../backend/resources/js/components/layout/Tile.vue';
import TileGrid from '../../../backend/resources/js/components/layout/TileGrid.vue';
import Wall from '../../../backend/resources/js/components/layout/Wall.vue';
import Posts from '../../../backend/resources/js/components/marks/Posts.vue';
import Tiny from '../../../backend/resources/js/components/marks/Tiny.vue';
import FigureText from '../../../backend/resources/js/components/ui/FigureText.vue';

const money = (value) => ({ value, currency: 'KWD', decimals: 3, state: 'ok' });
const months = net.map((one) => ({ key: one.key, name: one.name, value: one.value }));
const course = net.map(({ value }) => value);
const waits = [{ key: 1, kind: L("بانتظار الفوترة", "Waiting to be invoiced"), title: L('منذ البداية', 'Since the beginning'), count: 134, to: '/x' }];
const HUES = [['violet', L('ما بيع', 'Sold')], ['azure', L('ما حُصّل', 'Collected')], ['coral', L('متأخر', 'Late')], ['orchid', L('العملاء', 'Customers')], ['teal', L('يعمل', 'Runs')], ['amber', L('البضاعة', 'Goods')], ['sky', L('العالم حولنا', 'The world outside')], ['graphite', L('المقياس', 'The measure')]];
const CENTERS = ['overview', 'finance', 'sales', 'customers', 'stock', 'strategy', 'legal', 'enterprise', 'workforce', 'plans', 'tools'];
const day = (n) => new Date(Date.UTC(2026, 11, 28 + n)).toISOString().slice(0, 10);
const lots = [[-13, L('ميزان حرارة 250 مل', 'Thermometer 250 ml')], [-1, L('محلول ملحي', 'Saline spray')], [6, L('معقم يدين', 'Hand sanitiser')], [18, L('حديد للكبار', 'Iron for adults')], [42, L('قفازات', 'Gloves')]].map(([days, name]) => ({ key: days, name, days, day: day(days) }));
const near = ref(null);
const write = (days) => (days < 0 ? L(`قبل ${-days} يومًا`, `${-days} days ago`) : L(`بعد ${days} يومًا`, `in ${days} days`));
</script>
<script> export default { title: 'Pieces, pairs that grip, story and wall' }; </script>
<template>
  <div class="shown-pieces">
    <Gripping form="step" :rows="[196, 206]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="L('الطلبات المؤكدة', 'Confirmed orders')" :period="L('هذه السنة', 'This year')" :grips="grips">
          <p class="demo__great"><FigureText :metric="money('12229701.930')" /></p>
          <Posts class="demo__foot" :items="months" hue="violet" currency="KWD" :height="220" :label="L('حسب الشهر', 'By month')" />
        </Tile>
      </template>
      <template #beside="{ grips }"><NeedsYou :title="L('ما ينتظرك', 'What needs you')" :nothing="L('لا شيء ينتظرك', 'Nothing waits for you')" :items="waits" :grips="grips"><template #first="{ item }"><DotCount :count="item.count" :across="32" /></template></NeedsYou></template>
      <Tile hue="violet" :title="L('صافي الربح', 'Net profit')" to="/x"><p class="demo__sum"><FigureText :metric="money('7538331.618')" :show-currency="false" /></p><Tiny class="demo__foot" :values="course" :height="60" /></Tile>
      <Tile hue="azure" :title="L('المحصّل', 'Collected')"><p class="demo__sum"><FigureText :metric="money('6711423.074')" compact /></p><Tiny class="demo__foot" :values="course" :height="60" /></Tile>
    </Gripping>

    <TileGrid>
      <Tile v-for="[hue, name] in HUES" :key="hue" :wide="3" :hue="hue" :title="name" to="/x"><p class="demo__sum"><FigureText :metric="money('75320.500')" compact /></p><Tiny class="demo__foot" :values="course" :height="44" /></Tile>
      <Tile :wide="4" :title="L('قطعة عادية', 'A plain piece')" tint="violet" icon="reports"><p class="demo__sum"><FigureText :metric="money('39072.530')" /></p><AgainstBefore :percent="{ state: 'ok', value: '3.2' }" direction="up" is-good /></Tile>
      <Tile :wide="4" :title="L('قطعة تنتظر جوابها', 'A piece that waits for its answer')" loading />
      <Tile :wide="4" rank="quiet" :title="L('قطعة هادئة', 'A quiet piece')"><p>{{ L('ما يخص الصفحة كلها ولا يحتاج أرضًا.', 'What belongs to the page and wants no ground.') }}</p></Tile>
    </TileGrid>

    <Tile rank="lead" :title="L('متى تنتهي التشغيلات', 'When the batches run out')"><DayLine v-model:near="near" :items="lots" :today="L('اليوم', 'Today')" :label="L('متى تنتهي التشغيلات', 'When the batches run out')" :write="write" :height="200" /></Tile>

    <Story>
      <StoryPart :title="L('ما مضى', 'What has passed')" :note="L('يبقى هنا حتى يُسوّى.', 'It stays here until somebody settles it.')" :count="2" hue="coral"><p>{{ L('تصريح المستودع', 'The permit of the warehouse') }}</p></StoryPart>
      <StoryPart :title="L('هذا الشهر', 'This month')" :count="5" hue="lime"><p>{{ L('إقرار ضريبي، تجديد رخصة', 'A tax return, a licence to renew') }}</p></StoryPart>
      <StoryPart :title="L('بلا موعد', 'No date yet')" :count="11" hue="sky" open><p>{{ L('لم يحدده أحد بعد.', 'Nobody has named it yet.') }}</p></StoryPart>
    </Story>

    <Wall :count="5"><template #default="{ index, wide, tall }"><Tile :wide="wide" :tall="tall" :hue="['violet', null, 'teal', null, null][index]" :title="L(`جواب ${index + 1}`, `Answer ${index + 1}`)"><Tiny class="demo__foot" :values="course" :height="index === 0 ? 240 : 80" /></Tile></template></Wall>

    <div class="lights"><div v-for="one in CENTERS" :key="one" class="lights__one ink" :data-center="one"><CenterLight :center="one" /><span>{{ one }}</span></div></div>
  </div>
</template>
<style scoped>
.shown-pieces { display: flex; flex-direction: column; gap: var(--space-5); }
.demo__sum { margin: 0; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.demo__great { margin: 0; font-size: var(--type-6); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.demo__foot { margin-block-start: auto; padding-block-start: var(--space-4); }
.lights { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: var(--frame-gap); }
.lights__one { position: relative; display: flex; align-items: end; block-size: 130px; padding: var(--space-4); overflow: clip; border-radius: var(--corner-inner); background: var(--tile); color: var(--text); }
</style>
