/*
 * Where the draft an answer offered stands, once somebody had it made: the offer then leads there, also when
 * the conversation is opened again. It goes with the reader, like every store here.
 */
import { defineStore } from 'pinia';

export const useDraftsMade = defineStore('draftsMade', { state: () => ({ at: {} }) });
