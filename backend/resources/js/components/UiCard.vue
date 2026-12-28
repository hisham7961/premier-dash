<script setup>
/* A tile, or with a table in it that runs to its edges a sheet. What parts its foot from it is a line and no ground. */
import NoteLine from './ui/NoteLine.vue';

defineProps({
    title: { type: String, default: null },
    subtitle: { type: String, default: null },
    padded: { type: Boolean, default: true },
    raised: { type: Boolean, default: false },
});
</script>

<template>
    <section class="card" :class="{ 'card--raised': raised }">
        <header v-if="title || $slots.header || $slots.actions" class="card__head">
            <div class="card__lead">
                <h2 v-if="title" class="t-h3 card__title">{{ title }}</h2>
                <NoteLine v-if="subtitle" class="card__subtitle" :notes="[subtitle]" />
                <slot name="header" />
            </div>
            <div class="card__actions"><slot name="actions" /></div>
        </header>
        <div :class="padded ? 'card__body' : 'card__flush'"><slot /></div>
        <footer v-if="$slots.footer" class="card__footer"><slot name="footer" /></footer>
    </section>
</template>

<style scoped>
.card {
    --table-inset: var(--space-5);
    --control-ground: var(--up);
    background: var(--tile);
    border-radius: var(--corner-tile);
    overflow: hidden;
}
.card--raised { background: var(--up); }
@media (max-width: 640px) { .card { --table-inset: var(--space-4); } }
.card__head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-4) var(--space-5) 0;
}
/* The title column takes the width the actions leave, so a filter row dropped into the
   header spreads across the card instead of stacking in a narrow left-hand strip — but it
   asks for a readable width first, so on a phone a header carrying five buttons drops them
   onto their own line rather than squeezing the title into a one-word column behind them. */
.card__lead {
    flex: 1 1 14rem;
    min-width: 0;
}
.card__title {
    margin: 0;
    color: var(--text);
}
.card__subtitle {
    margin-block-start: var(--space-1);
}
.card__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    /*
     * Shrinkable, so that once the header has wrapped and the actions have the card's full
     * width to themselves, six buttons wrap onto a second row instead of running off the
     * edge of the card — which is what a phone did with Export, Save and Deliver together.
     */
    min-width: 0;
}
.card__body {
    --table-inset: 0px;
    padding: var(--space-4) var(--space-5) var(--space-5);
}
/* A table that runs to the card's edges, with its text on the line the heading and the footer keep. */
.card__head + .card__flush {
    margin-top: var(--space-3);
}
.card__flush :deep(.state--loading) {
    padding-inline: var(--space-5);
}
.card__footer {
    padding: var(--space-3) var(--space-5);
    border-top: 1px solid var(--line);
}
</style>
