<script setup>
/*
 * The companies in Odoo a legal entity is, each named in one step and confirmed in another.
 *
 * A company here is where figures are read from. It never says who the entity is.
 */
import { computed } from 'vue';
import RecordRows from './RecordRows.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { company, entityId, may, dialog, changed } = useEntityRecord();
const filters = useFilterStore();

const TONES = { verified: 'positive', proposed: 'warning' };
const LIVE = Object.keys(TONES);

/** A company the reader was never given is said to be there, and not which one it is. */
const named = (link) => link.company_name ?? t('legal.shared.companyOutside');

const rows = (live) => company.value.company_links
    .filter(({ link_state: state }) => LIVE.includes(state) === live)
    .map((link) => ({
        key: link.id,
        name: named(link),
        about: link.connection_name,
        state: t(`legal.record.companies.state.${link.link_state}`),
        tone: TONES[link.link_state] ?? 'neutral',
        record: link,
        facts: [
            { key: 'verified', label: t('legal.record.companies.confirmed'), value: link.verified_at ? formatDate(link.verified_at, locale.value) : null },
            { key: 'unlinked', label: t('legal.record.companies.undone'), value: link.unlinked_at ? formatDate(link.unlinked_at, locale.value) : null },
            { key: 'reason', label: t('legal.shared.why'), value: link.reason },
        ],
    }));
/** One waiting to be confirmed is open, because it is what there is to do here. */
const live = computed(() => rows(true).map((row) => ({ ...row, open: row.record.link_state === 'proposed' })));

const link = () => dialog.ask(async () => {
    const { data } = await api.onboardings();

    return {
        title: t('legal.record.companies.link'), body: t('legal.record.companies.linkBody'), action: t('legal.record.companies.linkAction'),
        fields: [{
            key: 'company_id', type: 'choice', label: t('legal.record.companies.company'), required: true, wide: true,
            hint: data.companies.length === 0 ? t('legal.record.companies.noneFree') : null,
            options: data.companies.map(({ id, name }) => ({ value: String(id), label: name })),
        }],
        send: ({ company_id: id }) => api.linkCompany(entityId.value, { company_id: Number(id) }),
    };
}, 'link');

const confirm = (row) => dialog.ask({
    title: t('legal.record.companies.confirm'), body: t('legal.record.companies.confirmBody', { company: named(row) }), action: t('legal.record.companies.confirm'),
    send: () => api.confirmCompany(entityId.value, row.id),
});
/**
 * From here on the record is read through its Odoo company. Where that is not one of those shown,
 * it becomes the one shown, or the page would answer that this company is not among the reader's.
 */
const confirm = (row) => {
    const isShown = filters.companies.includes(row.company_id);

    return dialog.ask({
        title: t('legal.record.companies.confirm'), body: t('legal.record.companies.confirmBody', { company: row.company_name }), action: t('legal.record.companies.confirm'),
        said: isShown ? null : t('legal.record.companies.nowShown', { company: row.company_name }),
        send: () => api.confirmCompany(entityId.value, row.id),
        after: () => {
            if (!isShown) filters.setCompanies([row.company_id]);
            changed();
        },
    });
};

const undo = (row) => dialog.ask({
    title: t('legal.record.companies.undo'), body: t('legal.record.companies.undoBody'), action: t('legal.record.companies.undo'), danger: true,
    fields: [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true }],
    send: ({ reason }) => api.unlinkCompany(entityId.value, row.id, reason),
});
</script>

<template>
  <RecordRows
    :title="t('legal.record.companies.title')"
    :rows="live"
    :earlier="rows(false)"
    :empty="t(company.kind === 'planned' ? 'legal.record.companies.nonePlanned' : 'legal.record.companies.none')"
  >
    <template v-if="may.write && company.kind !== 'planned'" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'link'" @click="link">{{ t('legal.record.companies.linkAction') }}</UiButton>
    </template>
    <template v-if="may.write" #acts="{ row }">
      <UiButton v-if="row.record.link_state === 'proposed'" size="sm" variant="primary" @click="confirm(row.record)">{{ t('legal.record.companies.confirm') }}</UiButton>
      <UiButton size="sm" variant="ghost" @click="undo(row.record)">{{ t('legal.record.companies.undo') }}</UiButton>
    </template>
  </RecordRows>
</template>
