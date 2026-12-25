/*
 * Where the draft an answer offered stands, once somebody had it made, and which one is being written: whoever
 * goes elsewhere and comes back finds the offer as it is. The answer itself says it after a reload. It goes with
 * the reader, like every store here.
 */
import { defineStore } from 'pinia';

export const useDraftsMade = defineStore('draftsMade', { state: () => ({ at: {}, underWay: {} }) });
