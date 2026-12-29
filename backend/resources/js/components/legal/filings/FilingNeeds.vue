<script setup>
/*
 * The four things a filing needs before it can be approved, which of them it has, and what is
 * missing from the rest.
 */
import { computed } from 'vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({ one: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const page = (close) => ({ name: 'legal.closing.period', params: { period: close.id } });

const said = (reasons) => reasons.map((reason) => inLocale(reason, 'message', locale.value));

/** What each missing thing says for itself. The lines below name the fields, and the closes have links. */
const why = {
    fields: ({ reasons }) => (props.one.lines ? [tn('legal.filing.needs.openOnForm', reasons.length)] : said(reasons)),
    document: ({ reasons }) => said(reasons),
    validation: ({ reasons }) => (reasons[0]?.code === 'nothing_to_check' ? [] : said(reasons)),
    closes: ({ reasons }) => said(reasons.filter(({ code }) => code === 'never_closed')),
};

const rows = computed(() => props.one.readiness.checks.map((check) => ({
    key: check.key,
    done: check.met,
    name: t(`legal.filing.needs.${check.key}`),
    about: check.met ? [] : why[check.key](check),
})));
const closes = computed(() => props.one.readiness.closes.filter(({ holds }) => holds));
</script>

<template>
  <Sheet :title="t('legal.filing.needs.title')">
    <SheetPart>
    <RowList bare :rows="rows">
      <template #within="{ row }">
        <ul v-if="row.key === 'closes' && closes.length > 0" class="closes">
          <li v-for="close in closes" :key="close.id">
            <router-link v-if="opens(page(close))" :to="page(close)">{{ inLocale(close, 'name', locale) }}</router-link>
            <span v-else>{{ inLocale(close, 'name', locale) }}</span>
            <span>{{ inLocale(close, 'status_label', locale) }}</span>
          </li>
        </ul>
      </template>
    </RowList>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.closes { display: grid; gap: var(--space-1); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.closes li { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.closes a { font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
</style>
