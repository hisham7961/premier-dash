/*
 * The group of companies a page of `/finance/consolidation/:group` is about. The frame asks for it
 * once and every page inside it reads the same answer; what changes the group asks again.
 */
import { computed, inject, provide, watch } from 'vue';
import { useRoute } from 'vue-router';
import { consolidation as api } from '../api/endpoints.js';
import { useRecordId } from './useLegalScope.js';
import { useResource } from './useResource.js';

const GROUP = Symbol('the group being read');

export function provideGroup() {
    const route = useRoute();
    const id = useRecordId('group');
    const opened = useResource((signal) => api.group(id.value, signal));

    // One group's name must never stand over the figures of the next. The list of them is about none.
    watch(() => route.params.group, (now) => {
        if (now === undefined) return;
        if (String(opened.data.value?.data.id) !== now) opened.clear();
        opened.load();
    }, { immediate: true });

    const held = {
        id,
        opened,
        // A page on its way out still has the group it was about.
        group: computed((before) => opened.data.value?.data ?? before ?? null),
        may: computed((before) => opened.data.value?.data.may ?? before ?? {}),
        reload: () => opened.load(),
    };
    provide(GROUP, held);

    return held;
}

/** @returns {{ id: object, opened: object, group: object, may: object, reload: () => Promise }} */
export const useGroup = () => inject(GROUP);
