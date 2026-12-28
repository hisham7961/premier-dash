<script setup>
/*
 * What every page outside the shell stands in: whose page it is, the two languages, one title, and
 * the page itself, or that it is on its way, or why it does not open.
 */
import { watchEffect } from 'vue';
import UiButton from '../components/UiButton.vue';
import { LANGUAGES, choose, locale, say } from './language.js';

const props = defineProps({
    title: { type: String, required: true },
    lead: { type: String, default: null },
    /** Nothing can be shown until the server has answered. */
    waiting: { type: Boolean, default: false },
    /** Why there is no page, as a sentence. */
    refused: { type: String, default: null },
    /** Whether it may open when it is asked for again. */
    passes: { type: Boolean, default: false },
    /** For papers, which need more room than a form does. */
    wide: { type: Boolean, default: false },
});
defineEmits(['retry']);

watchEffect(() => {
    document.title = [props.title, say('frame.name')].join(locale.value === 'ar' ? '، ' : ', ');
});
</script>

<template>
    <div class="outside" :class="{ 'outside--wide': wide }">
        <header class="outside__bar">
            <p class="outside__brand">
                <span class="outside__mark" aria-hidden="true">P</span>
                {{ say('frame.name') }}
            </p>
            <div class="outside__languages" role="group" :aria-label="say('frame.languages')">
                <button
                    v-for="language in LANGUAGES"
                    :key="language.key"
                    type="button"
                    class="outside__language"
                    :class="{ 'outside__language--on': locale === language.key }"
                    :aria-pressed="locale === language.key"
                    :lang="language.key"
                    @click="choose(language.key)"
                >
                    {{ language.label }}
                </button>
            </div>
        </header>

        <main class="outside__sheet">
            <div class="outside__head">
                <h1 class="t-h2 outside__title">{{ title }}</h1>
                <p v-if="lead && !waiting && !refused" class="t-body outside__lead">{{ lead }}</p>
            </div>

            <div v-if="waiting" class="outside__waiting" role="status">
                <span class="sr-only">{{ say('frame.waiting') }}</span>
                <span v-for="n in 3" :key="n" class="skeleton outside__line" aria-hidden="true" />
            </div>

            <div v-else-if="refused" class="outside__refused" role="alert">
                <p class="t-body">{{ refused }}</p>
                <UiButton v-if="passes" @click="$emit('retry')">{{ say('frame.retry') }}</UiButton>
            </div>

            <slot v-else />
        </main>
    </div>
</template>

<style scoped>
.outside {
    max-width: 480px;
    min-height: 100dvh;
    margin-inline: auto;
    padding: var(--space-4) var(--space-4) var(--space-7);
    display: flex;
    flex-direction: column;
    gap: var(--space-5);
}
.outside--wide {
    max-width: 960px;
}
.outside__bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
}
.outside__brand {
    margin: 0;
    display: flex;
    align-items: center;
    gap: var(--space-2);
    font-weight: 500;
}
.outside__mark {
    width: 30px;
    height: 30px;
    border-radius: var(--corner-inner);
    background: var(--hero);
    color: var(--text-on-brand);
    display: grid;
    place-items: center;
    font-size: var(--type-2);
}
.outside__languages {
    display: flex;
    gap: var(--space-1);
}
.outside__language {
    min-height: 36px;
    padding-inline: var(--space-3);
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    cursor: pointer;
}
.outside__language:hover {
    background: var(--surface-sunken);
}
.outside__language--on {
    background: var(--brand-50);
    color: var(--brand-ink);
}
.outside__sheet {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-5);
    border-radius: var(--radius-lg);
    background: var(--surface);
    box-shadow: var(--e1);
}
.outside__head {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.outside__title,
.outside__lead {
    margin: 0;
    overflow-wrap: anywhere;
}
.outside__lead {
    color: var(--text-muted);
    max-width: 66ch;
}
.outside__waiting {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}
.outside__line {
    height: 14px;
}
.outside__line:last-child {
    width: 60%;
}
.outside__refused {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: var(--space-4);
}
.outside__refused p {
    margin: 0;
    max-width: 66ch;
}

/* On a phone the sheet is the page: a second margin inside the first only narrows the lines. */
@media (max-width: 520px) {
    .outside__sheet {
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
}
</style>
