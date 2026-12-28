<script setup>
import { computed, ref } from 'vue';
import { L, net } from '../figures.js';
import TileGrid from '../../../backend/resources/js/components/layout/TileGrid.vue';
import Tile from '../../../backend/resources/js/components/layout/Tile.vue';
import LeadArea from '../../../backend/resources/js/components/layout/LeadArea.vue';
import NeedsYou from '../../../backend/resources/js/components/layout/NeedsYou.vue';
import Sheet from '../../../backend/resources/js/components/layout/Sheet.vue';
import SheetPart from '../../../backend/resources/js/components/layout/SheetPart.vue';
import ListAndReading from '../../../backend/resources/js/components/layout/ListAndReading.vue';
import FormAndEffect from '../../../backend/resources/js/components/layout/FormAndEffect.vue';
import Workbench from '../../../backend/resources/js/components/layout/Workbench.vue';
import FigureText from '../../../backend/resources/js/components/ui/FigureText.vue';
import UiButton from '../../../backend/resources/js/components/UiButton.vue';
import UiField from '../../../backend/resources/js/components/UiField.vue';
import UiInput from '../../../backend/resources/js/components/UiInput.vue';
import StatusChip from '../../../backend/resources/js/components/StatusChip.vue';
import ChangeBadge from '../../../backend/resources/js/components/ChangeBadge.vue';
import DataTable from '../../../backend/resources/js/components/DataTable.vue';

const money = (value, state = 'ok') => ({ value, currency: 'KWD', decimals: 3, state });
const facts = [{ key: 'r', label: L('الإيرادات', 'Revenue'), metric: money('1744916.709') }, { key: 'm', label: L('هامش الصافي', 'Net margin'), text: '15.8%' }, { key: 'p', label: L('من خطة الإيراد', 'Of the revenue plan'), text: '91.8%' }];
const waits = [
    { key: 1, kind: L('موافقة', 'Approval'), title: L('إرسال 3 رسائل تذكير بالدفع', 'Send 3 payment reminders'), note: L('ثلاثة عملاء تجاوزت فواتيرهم 90 يومًا', 'Three customers whose invoices are over 90 days'), when: L('اليوم', 'Today'), to: '/x' },
    { key: 2, title: L('هامش مرسى يتراجع منذ ستة أشهر', 'The margin of Marsa has gone down for six months'), when: L('هذا الأسبوع', 'This week'), to: '/x' },
    { key: 3, title: L('إقرار ضريبة القيمة المضافة', 'Value added tax return'), when: L('بعد 9 أيام', 'In 9 days'), to: '/x' },
    { key: 4, title: L('تكاليف دانة لشهر ديسمبر لم تصل', 'The costs of Dana for December have not come'), when: L('منذ يومين', '2 days late'), isLate: true, to: '/x' },
];
const names = L(['مجموعة عيادات سدرة', 'شركة البدر للتوزيع', 'مدارس البيان', 'صيدليات النخيل', 'مركز الواحة الطبي', 'مستشفى الخليج'], ['Sidra Clinics Group', 'Al Badr Distribution', 'Al Bayan Schools', 'Nakheel Pharmacies', 'Oasis Medical Centre', 'Gulf Hospital']);
const rows = names.map((name, at) => ({ id: at + 1, name, note: L(`فاتورة INV-${2041 + at}`, `Invoice INV-${2041 + at}`), late: 12 + at * 17, amount: money(`${(18320.121 / (at + 1)).toFixed(3)}`) }));
const chosen = ref(null);
const hand = ref(true);
const quantity = ref('40'); const price = ref('190.000');
const total = computed(() => money((Number(quantity.value || 0) * Number(price.value || 0)).toFixed(3)));
const columns = [{ key: 'name', label: L('العميل', 'Customer') }, { key: 'note', label: L('الفاتورة', 'Invoice') }, { key: 'amount', label: L('المبلغ', 'Amount'), numeric: true }];
</script>
<template>
  <div class="demo">
    <LeadArea :finding="L('من كل 100 دينار بقي 15.8', 'Of every 100 dinars 15.8 were left')" :label="L('صافي الربح', 'Net profit')" :period="L('ديسمبر 2026', 'December 2026')" :metric="money('235371.857')" :facts="facts" to="/finance">
      <template #change><ChangeBadge :percent="{ state: 'ok', value: '2.5' }" direction="up" is-good /> {{ L('عن نوفمبر', 'on November') }}</template>
      <div class="demo__drawing"><i v-for="(one, at) in net" :key="at" :style="{ height: `${Number(one.value) / 2400}px` }" /></div>
      <template #beside><NeedsYou :title="L('ما ينتظرك', 'What needs you')" :nothing="L('لا شيء ينتظرك', 'Nothing waits for you')" :items="waits" :more="{ label: L('كل ما ينتظر (12)', 'All that waits (12)'), to: '/x' }"><template #first><p class="demo__sum"><FigureText :metric="money('44320.121')" /></p></template><template #acts><UiButton variant="primary">{{ L('راجع وقرّر', 'Look and decide') }}</UiButton><UiButton variant="secondary">{{ L('لاحقًا', 'Later') }}</UiButton></template></NeedsYou></template>
    </LeadArea>
    <TileGrid>
      <Tile :title="L('الشركات أمام خطتها', 'The companies against their plan')" :wide="5"><p>{{ L('رسم', 'A drawing') }}</p></Tile>
      <Tile :title="L('النقد في البنوك', 'Cash in the banks')" :period="L('اليوم', 'today')" :wide="4" to="/cash"><p class="demo__sum"><FigureText :metric="money('2824110.000')" compact /></p></Tile>
      <Tile :title="L('الوكلاء اليوم', 'The crew today')" :wide="3" rank="signal" to="/crew"><p>{{ L('سالم ينتظرك', 'Salem waits for you') }}</p><template #foot><UiButton variant="primary">{{ L('افتح', 'Open') }}</UiButton></template></Tile>
    </TileGrid>
    <Sheet :title="L('عقد التوريد', 'Supply agreement')" :period="L('حتى 30 يونيو 2027', 'until 30 June 2027')" reads :notes="[L('النص العربي هو الملزم.', 'The Arabic text is the binding one.')]">
      <template #acts><UiButton variant="secondary">{{ L('تنزيل', 'Download') }}</UiButton></template>
      <SheetPart :title="L('المادة 1: موضوع العقد', 'Article 1: subject')"><p>{{ L('يورّد الطرف الأول المستلزمات الواردة في الملحق إلى مخازن الطرف الثاني خلال خمسة أيام عمل من كل طلب، ويتحمل ما ينقص منها أو يتلف قبل التسليم.', 'The first party supplies what the annex lists to the stores of the second within five working days of each order, and bears what is missing or spoilt before it is handed over.') }}</p></SheetPart>
      <SheetPart :title="L('الأسعار', 'Prices')" flush><DataTable :columns="columns" :rows="rows.slice(0, 3)" row-key="id"><template #cell-amount="{ row }"><FigureText :metric="row.amount" /></template></DataTable></SheetPart>
      <template #margin><p><strong>{{ L('وقّعه', 'Signed by') }}</strong><br />{{ L('سارة العلي، 2 يناير 2026', 'Sara Al Ali, 2 January 2026') }}</p><p><strong>{{ L('يستند إلى', 'Stands on') }}</strong><br />{{ L('السجل التجاري، التفويض', 'The register, the mandate') }}</p></template>
      <template #foot>{{ L('نسخة 3 من 3', 'Version 3 of 3') }}</template>
    </Sheet>
    <ListAndReading v-model:chosen="chosen" :items="rows" :label="L('من يدين لنا', 'Who owes us')" :name-of="(row) => row.name">
      <template #item="{ item }"><span class="demo__two"><span>{{ item.name }}</span><FigureText :metric="item.amount" /></span><span class="demo__two demo__quiet"><span>{{ item.note }}</span><span>{{ L(`متأخرة ${item.late} يومًا`, `${item.late} days late`) }}</span></span></template>
      <template #reading="{ item }"><h2 class="demo__name">{{ item.name }}</h2><p class="demo__sum"><FigureText :metric="item.amount" /></p><p><StatusChip tone="danger" :label="L('متأخر', 'Late')" /></p><SheetPart :title="L('ما جرى', 'What happened')"><p>{{ L('أرسل تذكير في 3 ديسمبر، ولم يصل رد.', 'A reminder went out on 3 December, and no answer came.') }}</p></SheetPart><UiButton variant="primary">{{ L('أرسل تذكيرًا', 'Send a reminder') }}</UiButton></template>
    </ListAndReading>
    <FormAndEffect :label="L('طلب شراء', 'Purchase order')" :effect-label="L('ما سيكون', 'What it will be')">
      <SheetPart beside :title="L('المورّد', 'Supplier')" :note="L('يُطلب منه السعر أولًا.', 'It is asked for its price first.')"><UiField :label="L('الاسم', 'Name')"><template #default="field"><UiInput v-bind="field" :model-value="names[1]" /></template></UiField></SheetPart>
      <SheetPart beside :title="L('البند', 'The line')"><UiField :label="L('الكمية', 'Quantity')"><template #default="field"><UiInput v-bind="field" v-model="quantity" /></template></UiField><UiField :label="L('السعر', 'Price')"><template #default="field"><UiInput v-bind="field" v-model="price" /></template></UiField></SheetPart>
      <template #summary><FigureText :metric="total" /></template>
      <template #effect><p class="demo__sum"><FigureText :metric="total" /></p><p>{{ L('يوافق عليه: المالك، لأنه فوق 5,000 د.ك.', 'The owner decides, because it is over KWD 5,000.') }}</p></template>
      <template #acts><UiButton type="submit" variant="primary">{{ L('أرسل للموافقة', 'Send for approval') }}</UiButton></template>
    </FormAndEffect>
    <Workbench v-model:hand="hand" :label="L('مسار', 'A flow')" :tools-label="L('الخطوات', 'Steps')" :hand-label="L('الخطوة المختارة', 'The chosen step')">
      <template #bar><strong>{{ L('تذكير بالدفع', 'Payment reminder') }}</strong><UiButton size="sm" variant="secondary" @click="hand = !hand">{{ L('اختر خطوة', 'Choose a step') }}</UiButton></template>
      <template #tools><p v-for="name in names.slice(0, 4)" :key="name">{{ name }}</p></template>
      <p class="demo__piece">{{ L('القطعة نفسها', 'The piece itself') }}</p>
      <template #hand><UiField :label="L('الاسم', 'Name')"><template #default="field"><UiInput v-bind="field" model-value="1" /></template></UiField></template>
    </Workbench>
  </div>
</template>
<style scoped>
.demo { display: grid; gap: var(--space-5); }
.demo__drawing { display: flex; align-items: flex-end; gap: var(--space-3); height: 120px; }
.demo__drawing i { flex: 1; background: var(--body); border-radius: var(--corner-mark); }
.demo__sum { margin: var(--space-3) 0; font-size: var(--type-5); font-weight: 300; line-height: var(--leading-tight); }
.demo__two { display: flex; justify-content: space-between; gap: var(--space-3); }
.demo__quiet { color: var(--text-3); font-size: var(--type-1); }
.demo__name { margin: 0; font-size: var(--type-4); font-weight: 500; }
.demo__piece { display: grid; place-items: center; height: 100%; margin: 0; }
</style>
