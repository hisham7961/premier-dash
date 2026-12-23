<script setup>
/*
 * What every page outside the shell stands in: whose page it is, the two languages, one title, and
 * the page itself, or that it is on its way, or why it does not open.
 */
import { watchEffect } from 'vue';
import UiButton from '../components/UiButton.vue';
import { boot } from '../boot.js';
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
    document.title = [props.title, boot.appName].join(locale.value === 'ar' ? '، ' : ', ');
});
</script>

<template>
    <div class="outside" :class="{ 'outside--wide': wide }">
        <header class="outside__bar">
            <p class="outside__brand">
                <span class="outside__mark" aria-hidden="true">P</span>
                {{ boot.appName }}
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
    padding: 16px 16px 48px;
    display: flex;
    flex-direction: column;
    gap: 24px;
}
.outside--wide {
    max-width: 960px;
}
.outside__bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
}
.outside__brand {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
}
.outside__mark {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    background: var(--hero);
    color: var(--text-on-brand);
    display: grid;
    place-items: center;
    font-size: 15px;
}
.outside__languages {
    display: flex;
    gap: 4px;
}
.outside__language {
    min-height: 36px;
    padding-inline: 12px;
    border: 0;
    border-radius: var(--radius-sm);
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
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
    gap: 20px;
    padding: 24px;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    background: var(--surface);
    box-shadow: var(--e1);
}
.outside__head {
    display: flex;
    flex-direction: column;
    gap: 6px;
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
    gap: 12px;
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
    gap: 16px;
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
