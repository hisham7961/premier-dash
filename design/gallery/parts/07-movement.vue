<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import MovingRows from '../../../backend/resources/js/components/motion/MovingRows.vue';
import OpensUnder from '../../../backend/resources/js/components/motion/OpensUnder.vue';
import SlidingMark from '../../../backend/resources/js/components/motion/SlidingMark.vue';
import { runs } from '../../../backend/resources/js/lib/motion.js';
import { canMovePages } from '../../../backend/resources/js/lib/pageMotion.js';
import { L, names } from '../figures.js';

const tabs = [L('اليوم', 'Today'), L('الشهر', 'Month'), L('السنة', 'Year so far'), L('كل المدة', 'All of it')];
const tab = ref(1);
const rows = ref(names.slice(0, 6).map((name, key) => ({ key, name, value: 100 + key * 37 % 90 })));
const isUp = ref(true);
const sort = () => { isUp.value = !isUp.value; rows.value = [...rows.value].sort((a, b) => (isUp.value ? a.key - b.key : b.value - a.value)); };
const matters = ref(names.map((name, key) => ({ key, name })));
const open = ref([]);
const flip = (key) => { open.value = open.value.includes(key) ? open.value.filter((one) => one !== key) : [...open.value, key]; };
const amount = ref(184250.75);
const shown = ref(amount.value);
let stop = () => {};
watch(amount, (to, from) => { stop(); stop = runs(from, to, (value) => { shown.value = value; }); });
onBeforeUnmount(() => stop());
const page = ref(null);
async function goes(key) {
    const tile = document.querySelector(`[data-tile="${key ?? page.value}"]`);
    if (!canMovePages()) { page.value = key; return; }
    if (tile && key !== null) tile.style.viewTransitionName = 'premier-page';
    const change = document.startViewTransition(async () => { page.value = key; await new Promise((go) => { setTimeout(go); }); if (tile) tile.style.viewTransitionName = key === null ? 'premier-page' : ''; });
    await change.finished; if (tile) tile.style.viewTransitionName = '';
}
</script>
<template>
  <div class="g__tiles">
    <div class="g__tile" data-wide="6"><h3>{{ L('علامة تنزلق', 'A mark that slides') }}</h3>
      <div class="m__tabs" role="tablist"><SlidingMark :at="tab" /><button v-for="(name, at) in tabs" :key="at" role="tab" :aria-selected="tab === at" data-move="mark" @click="tab = at">{{ name }}</button></div>
      <h3>{{ L('رقم يمشي من القديم إلى الجديد', 'A figure from old to new') }}</h3>
      <p class="m__figure" dir="ltr">{{ shown.toLocaleString('en', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) }}</p><button class="m__go" data-move="figure" @click="amount = amount > 200000 ? 184250.75 : 231904.125">{{ L('غيّره', 'Change it') }}</button>
    </div>
    <div class="g__tile" data-wide="6"><h3>{{ L('قائمة تنقل صفوفها', 'A list that moves its rows') }}</h3><button class="m__go" data-move="sort" @click="sort">{{ L('رتّبها', 'Sort it') }}</button>
      <MovingRows class="m__list"><li v-for="one in rows" :key="one.key"><span>{{ one.name }}</span><b>{{ one.value }}</b></li></MovingRows>
    </div>
    <div class="g__tile" data-wide="6"><h3>{{ L('شأن يذهب فيصعد ما بعده', 'A matter leaves and the next steps up') }}</h3>
      <MovingRows class="m__list"><li v-for="one in matters.slice(0, 4)" :key="one.key"><span>{{ one.name }}</span><button class="m__go" data-move="decide" @click="matters = [...matters.filter(({ key }) => key !== one.key), one]">{{ L('تم', 'Done') }}</button></li></MovingRows>
    </div>
    <div class="g__tile" data-wide="6"><h3>{{ L('صف ينفتح', 'A row that opens') }}</h3>
      <ul class="m__list"><li v-for="(name, key) in names.slice(0, 4)" :key="key" class="m__opens"><button :aria-expanded="open.includes(key)" :aria-controls="`m-${key}`" data-move="open" @click="flip(key)">{{ name }}</button><OpensUnder :id="`m-${key}`" :open="open.includes(key)"><p>{{ L('ما في هذا الصف، يخرج من تحته ويفسح له ما بعده.', 'What this row holds comes out from beneath it, and the rows after it make room.') }}</p></OpensUnder></li></ul>
    </div>
    <div class="g__tile" data-wide="12"><h3>{{ L('مربع يكبر ليصير صفحته', 'A tile grows into its page') }}</h3>
      <div v-if="page === null" class="m__pages"><button v-for="(name, key) in names.slice(0, 3)" :key="key" :data-tile="key" data-move="page" @click="goes(key)">{{ name }}</button></div>
      <button v-else class="m__page" style="view-transition-name: premier-page" data-move="page" @click="goes(null)">{{ names[page] }}</button>
    </div>
  </div>
</template>
<style scoped>
h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); }
.m__tabs { position: relative; display: inline-flex; flex-wrap: wrap; padding: var(--space-1); border-radius: var(--corner-pill); background: var(--up); margin-block-end: var(--space-5); }
.m__tabs button { position: relative; min-block-size: 44px; padding-inline: var(--space-4); border: 0; background: none; color: var(--text-2); font: inherit; cursor: pointer; }
.m__tabs button[aria-selected='true'] { color: var(--on-bone); }
.m__figure { margin: 0; font-size: var(--type-5); font-variant-numeric: tabular-nums; }
.m__go { min-block-size: 44px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); font: inherit; cursor: pointer; }
.m__list { margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.m__list li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 48px; border-block-start: 1px solid var(--line); background: var(--tile); }
.m__list li.m__opens { display: block; }
.m__opens > button { inline-size: 100%; min-block-size: 48px; padding: 0; border: 0; background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.m__opens p { margin: 0; padding-block-end: var(--space-4); color: var(--text-2); }
.m__pages { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-3); }
.m__pages button, .m__page { min-block-size: 96px; padding: var(--space-4); border: 0; border-radius: var(--corner-tile); background: var(--up); color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.m__page { inline-size: 100%; min-block-size: 280px; font-size: var(--type-5); }
</style>
