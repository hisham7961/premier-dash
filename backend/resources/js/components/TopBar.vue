<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useNamedPages } from '../composables/useNamedPages.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n, LOCALES } from '../i18n/index.js';
import SearchBox from './SearchBox.vue';
import StatusChip from './StatusChip.vue';
import UiIcon from './UiIcon.vue';

const auth = useAuthStore();
const ui = useUiStore();
const router = useRouter();
const { t, locale, setLocale } = useI18n();
const opens = useOpenable();
const { everywhere } = useNamedPages();

const menuOpen = ref(false);

const initials = computed(() =>
    (auth.user?.name ?? '?')
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0))
        .join('')
        .toUpperCase(),
);

const themes = computed(() => [
    { value: 'light', label: '☀' },
    { value: 'dark', label: '☽' },
    { value: 'system', label: '◑' },
]);

async function signOut() {
    menuOpen.value = false;
    await auth.signOut();
    router.push('/login');
}
</script>

<template>
    <header class="top">
        <button type="button" class="top__burger" :aria-label="t('app.menu')" @click="ui.toggleNav()">
            <span aria-hidden="true">&#9776;</span>
        </button>

        <!-- It looks through the whole of the business, which nobody from outside is answered for. -->
        <SearchBox v-if="!auth.isFromOutside" :pages="everywhere" />

        <div class="top__spacer" :class="{ 'top__spacer--alone': auth.isFromOutside }" />

        <StatusChip v-if="auth.demoMode" tone="warning" :label="t('freshness.demo')" dot />

        <router-link v-if="opens('/assistant')" to="/assistant" class="top__assistant" :aria-label="t('nav.assistant')">
            <UiIcon name="assistant" :size="16" />
            <span class="top__assistant-label">{{ t('nav.assistant') }}</span>
        </router-link>

        <div class="top__themes" role="group" :aria-label="t('app.theme')">
            <button
                v-for="option in themes"
                :key="option.value"
                type="button"
                class="top__theme"
                :class="{ 'top__theme--active': ui.theme === option.value }"
                :aria-pressed="ui.theme === option.value ? 'true' : 'false'"
                :title="option.value"
                @click="ui.setTheme(option.value)"
            >
                <span aria-hidden="true">{{ option.label }}</span>
            </button>
        </div>

        <button
            v-for="entry in LOCALES"
            :key="entry.key"
            type="button"
            class="top__locale"
            :class="{ 'top__locale--active': locale === entry.key }"
            @click="setLocale(entry.key)"
        >
            {{ entry.label }}
        </button>

        <div class="top__user">
            <button type="button" class="top__avatar" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">
                <span aria-hidden="true">{{ initials }}</span>
                <span class="sr-only">{{ auth.user?.name }}</span>
            </button>

            <div v-if="menuOpen" class="menu" @click="menuOpen = false">
                <p class="menu__name" dir="auto">{{ auth.user?.name }}</p>
                <p class="menu__role">{{ locale === 'ar' ? auth.user?.role?.name_ar : auth.user?.role?.name }}</p>
                <router-link to="/settings" class="menu__item">{{ t('nav.settings') }}</router-link>
                <button type="button" class="menu__item menu__item--danger" @click="signOut">{{ t('app.signOut') }}</button>
            </div>
        </div>
    </header>
</template>

<style scoped>
.top {
    display: flex;
    /*
     * Everything in the bar stays reachable on a phone: the theme and language switches have
     * no other home, so on a narrow viewport the bar becomes two rows rather than shrinking
     * each control past the point of use.
     */
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    padding: 10px 16px;
    background: var(--surface);
    border-block-end: 1px solid var(--border);
    position: sticky;
    inset-block-start: 0;
    z-index: 30;
    min-height: 56px;
}
/* The search box takes the slack; the spacer only exists for the narrow viewports
   where the box is hidden. */
.top__spacer { flex: 0 1 auto; }
.top__spacer--alone { flex: 1; }
.top__burger {
    flex: none;
    border: 1px solid var(--border-strong);
    background: var(--surface);
    border-radius: var(--radius-sm);
    width: 34px;
    height: 34px;
    cursor: pointer;
    color: var(--text);
}
@media (min-width: 900px) {
    .top__burger { display: none; }
}
.top__assistant {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 34px;
    padding: 0 10px;
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    text-decoration: none;
    font-size: 13px;
}
.top__assistant:hover,
.top__assistant:focus-visible {
    border-color: var(--hero);
}
.top__assistant.router-link-active {
    border-color: var(--hero);
    font-weight: 600;
}
/* On a phone the bar is already two rows; the glyph alone carries it. */
@media (max-width: 640px) {
    .top__assistant-label { display: none; }
}
.top__themes {
    display: inline-flex;
    gap: 2px;
    padding: 2px;
    background: var(--surface-sunken);
    border-radius: 999px;
}
.top__theme {
    border: 0;
    background: transparent;
    width: 28px;
    height: 28px;
    border-radius: 999px;
    cursor: pointer;
    color: var(--text-muted);
    font-size: 13px;
}
.top__theme--active {
    background: var(--surface);
    color: var(--text);
    box-shadow: var(--e1);
}
.top__locale {
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    padding: 6px 8px;
    border-radius: var(--radius-sm);
    min-height: 32px;
}
.top__locale--active {
    color: var(--brand-ink);
    background: var(--brand-50);
}
.top__user { position: relative; }
.top__avatar {
    width: 34px;
    height: 34px;
    border-radius: 999px;
    border: 1px solid var(--border-strong);
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 700;
    font-size: 12.5px;
    cursor: pointer;
}
.menu {
    position: absolute;
    inset-block-start: calc(100% + 8px);
    inset-inline-end: 0;
    min-width: 200px;
    background: var(--surface-raised);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    box-shadow: var(--e3);
    padding: 10px;
    z-index: 40;
}
.menu__name {
    margin: 0;
    font-weight: 600;
    font-size: 14px;
}
.menu__role {
    margin: 0 0 8px;
    font-size: 12.5px;
    color: var(--text-muted);
}
.menu__item {
    display: block;
    width: 100%;
    text-align: start;
    border: 0;
    background: transparent;
    font: inherit;
    font-size: 14px;
    color: var(--text);
    padding: 8px;
    border-radius: var(--radius-sm);
    cursor: pointer;
    text-decoration: none;
    min-height: 36px;
}
.menu__item:hover { background: var(--surface-sunken); }
.menu__item--danger { color: var(--danger-text); }
</style>
