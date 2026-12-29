<script setup>
/*
 * The accounts of the group under what they are part of, each with how many accounts of the companies stand on it, and then where each
 * account of each company stands among them. A draft is written on the page: an account of the group at a time, and the placings of one
 * company together.
 */
import { computed } from 'vue';
import ChartPlacings from './ChartPlacings.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import UiButton from '../UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { choicesOf, said } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { consolidation as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** A draft this reader may change. */
    editable: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { id } = useGroup();
const word = (key, params) => t(`consolidation.chart.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });
const dialog = useDialog((answer) => emit('changed', answer));

/** What each kind of account is drawn in, wherever a report of the group draws it. */
const HUES = { asset: 'azure', liability: 'coral', equity: 'violet', income: 'teal', cost_of_sales: 'amber', expense: 'orchid' };
const accounts = computed(() => props.paper.accounts);
const most = computed(() => Math.max(1, ...accounts.value.map(({ placed }) => placed)));
const kinds = computed(() => [...new Set(accounts.value.map((account) => account.class.code))].map((code) => {
    const held = accounts.value.filter((account) => account.class.code === code);

    return { code, hue: HUES[code] ?? 'graphite', name: said(held[0].class, locale.value), held };
}));

/** The whole list goes back each time. An account that keeps its code keeps what stands on it. */
const send = (list) => api.change(id.value, 'charts', props.paper.id, {
    effective_from: props.paper.effective_from,
    note: props.paper.note,
    accounts: list.map(({ code, name, name_ar: nameAr, class: ofClass }) => ({ code, name, name_ar: nameAr, class: ofClass.code ?? ofClass })),
});

/** `account` is the one in hand, or null for a new one. */
const write = (account) => dialog.ask(async () => {
    const { data: options } = await api.options();

    return {
        title: account ? word('changeTitle', { account: asWritten(inLocale(account, 'name', locale.value)) }) : word('add'),
        action: t('app.save'),
        body: account ? word('changeBody') : null,
        held: account ? { ...account, class: account.class.code } : {},
        fields: [
            { key: 'code', type: 'text', label: word('code'), required: true, hint: word('codeHint') },
            { key: 'class', type: 'choice', label: word('class'), required: true, options: choicesOf(options.classes, locale.value) },
            { key: 'name', type: 'text', label: word('nameEn'), required: true, wide: true },
            { key: 'name_ar', type: 'text', label: word('nameAr'), required: true, wide: true },
        ],
        send: (body) => send([...props.paper.accounts.filter(({ code }) => code !== account?.code), body].sort((a, b) => a.code.localeCompare(b.code, 'en', { numeric: true }))),
        said: word('saved'),
    };
}, account?.code ?? 'new');

const remove = (account) => dialog.ask({
    title: word('removeTitle', { account: asWritten(inLocale(account, 'name', locale.value)) }),
    action: word('remove'),
    body: account.placed > 0 ? tn('consolidation.chart.removeBody', account.placed, { n: number(account.placed) }) : null,
    danger: true,
    send: () => send(props.paper.accounts.filter(({ code }) => code !== account.code)),
    said: word('saved'),
});
</script>

<template>
  <Sheet :title="word('accounts')" :period="tn('consolidation.chart.count', accounts.length, { n: number(accounts.length) })">
    <template v-if="editable" #acts><UiButton size="sm" :loading="dialog.opening.value === 'new'" @click="write(null)">{{ word('add') }}</UiButton></template>
    <SheetPart>
      <div v-if="accounts.length > 0" class="kinds">
        <section v-for="kind in kinds" :key="kind.code" :class="`hue-${kind.hue}`" :aria-label="kind.name">
          <h3><i aria-hidden="true" />{{ kind.name }}</h3>
          <ul>
            <li v-for="account in kind.held" :key="account.code">
              <span class="kinds__name"><bdi class="num kinds__code">{{ account.code }}</bdi><bdi>{{ inLocale(account, 'name', locale) }}</bdi></span>
              <span class="kinds__on" :class="{ 'kinds__on--none': account.placed === 0 }"><span class="sr-only">{{ word('placedHere') }}</span><i class="kinds__dots" :style="{ inlineSize: `${(account.placed / most) * 72}px` }" aria-hidden="true" /><b class="num">{{ number(account.placed) }}</b></span>
              <span v-if="editable" class="kinds__acts">
                <UiButton size="sm" variant="ghost" :aria-label="word('changeTitle', { account: account.code })" @click="write(account)">{{ t('app.edit') }}</UiButton>
                <UiButton size="sm" variant="ghost" :aria-label="word('removeTitle', { account: account.code })" @click="remove(account)">{{ word('remove') }}</UiButton>
              </span>
            </li>
          </ul>
        </section>
      </div>
      <NothingYet v-else :text="word('none')" />
      <p v-if="accounts.length > 0" class="kinds__note">{{ word('placedNote') }}</p>
    </SheetPart>
  </Sheet>

  <ChartPlacings v-if="accounts.length > 0" :paper="paper" :editable="editable" @changed="emit('changed', $event)" />
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.kinds { columns: 2 22rem; column-gap: var(--space-7); }
.kinds section { break-inside: avoid; margin-block-end: var(--space-5); }
.kinds h3 { display: flex; align-items: center; gap: var(--space-3); margin: 0; padding-block-end: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); }
.kinds h3 i { inline-size: 8px; block-size: 24px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--hue-lit), var(--hue)); }
.kinds ul { margin: 0; padding: 0; list-style: none; }
.kinds li { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); min-block-size: 44px; border-block-start: 1px solid var(--line); font-size: var(--type-2); }
.kinds__name { display: flex; flex: 1 1 10rem; align-items: baseline; gap: var(--space-3); min-inline-size: 0; overflow-wrap: anywhere; }
.kinds__code { flex: none; min-inline-size: 3.2em; font-size: var(--type-1); color: var(--text-3); }
.kinds__on { display: inline-flex; align-items: center; justify-content: flex-end; gap: var(--space-2); font-size: var(--type-1); }
.kinds__on b { min-inline-size: 1.4em; font-weight: var(--weight-figure); text-align: end; }
.kinds__on--none b { color: var(--text-3); font-weight: var(--weight-text); }
.kinds__dots { block-size: 10px; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--hue), var(--hue-lit)); }
.kinds__acts { display: inline-flex; }
.kinds__note { margin: 0; font-size: var(--type-1); color: var(--text-3); }
</style>
