<script setup>
/*
 * Whom the entity's file names as owner, director or bank, by what each is named as: a column for each, and in it the names. How many of
 * them somebody has verified leads as marks, one a name; a name that is verified says by whom, and one that is not says nothing more,
 * since the heading has said it of all of them.
 */
import { computed } from 'vue';
import DateDue from '../DateDue.vue';
import DotCount from '../../../layout/DotCount.vue';
import ListedMark from '../ListedMark.vue';
import Tile from '../../../layout/Tile.vue';
import UiIcon from '../../../UiIcon.vue';
import { isolateFigures } from '../../../figureText.js';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';

const props = defineProps({ module: { type: Object, required: true }, entity: { type: Number, required: true } });

const { t, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });

const parties = computed(() => props.module.on_file.parties);
const documents = computed(() => props.module.on_file.party_documents ?? []);
const verified = computed(() => parties.value.filter((one) => one.verified).length);
const roles = computed(() => {
    const by = new Map();
    for (const one of parties.value) by.set(said(one, locale.value), [...(by.get(said(one, locale.value)) ?? []), one]);

    return [...by].map(([name, people]) => {
        const since = new Set(people.map((one) => one.since));

        return { name, people, since: since.size === 1 ? [...since][0] : undefined };
    });
});
const from = (date) => (date ? `${t('legal.compliance.party.since')} ${formatDate(date, locale.value)}` : `${t('legal.compliance.party.since')}: ${t('legal.compliance.notRecorded')}`);
</script>

<template>
  <Tile :title="t('legal.compliance.party.title')" :wide="documents.length > 0 ? 8 : 12" class="who">
    <p v-if="parties.length === 0" class="quiet">{{ t('legal.compliance.party.none') }}</p>
    <template v-else>
      <div class="who__count">
        <p class="who__says">{{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.party.isVerified'), n: count(verified) })) }}<br>{{ isolateFigures(t('legal.compliance.countOf', { what: t('legal.compliance.party.notVerified'), n: count(parties.length - verified) })) }}</p>
        <DotCount :count="verified" :of="parties.length" hue="teal" :lines="2" class="who__dots" />
      </div>
      <div class="roles">
        <section v-for="role in roles" :key="role.name">
          <h3>{{ role.name }}</h3>
          <p v-if="role.since !== undefined" class="quiet">{{ from(role.since) }}</p>
          <ul>
            <li v-for="(one, n) in role.people" :key="n">
              <bdi class="roles__name">{{ one.withheld ? t('legal.compliance.nameWithheld') : one.name }}</bdi>
              <span v-if="role.since === undefined" class="quiet">{{ from(one.since) }}</span>
              <span v-if="one.verified" class="roles__by hue-teal"><UiIcon name="done" :size="14" />{{ t('legal.compliance.party.isVerified') }} <bdi>{{ one.verified_by }}</bdi> <span v-if="one.verified_at">{{ formatDate(one.verified_at, locale) }}</span></span>
              <ListedMark v-if="one.listed" :mark="one.listed" :entity="entity" />
            </li>
          </ul>
        </section>
      </div>
    </template>
  </Tile>
  <Tile v-if="documents.length > 0" :title="t('legal.compliance.party.documents')" :wide="4">
    <ul class="papers">
      <li v-for="(one, n) in documents" :key="n">
        <bdi class="roles__name">{{ one.withheld ? t('legal.compliance.evidence.titleWithheld') : said(one, locale, 'title') }}</bdi>
        <span class="quiet">{{ isolateFigures(t('legal.compliance.evidence.version', { n: count(one.version) })) }}</span>
        <DateDue v-if="one.expires_on" :on="one.expires_on" class="quiet" />
        <span v-else class="quiet">{{ t('legal.compliance.registration.noEnd') }}</span>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.who__count { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-6); margin-block-end: var(--space-5); }
.who__says { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.who__dots { flex: 1 1 12rem; }
.roles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-5); }
.roles h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text-2); }
.roles ul, .papers { display: grid; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.roles li, .papers li { display: grid; min-inline-size: 0; }
.roles__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.roles__by { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--ink); }
</style>
