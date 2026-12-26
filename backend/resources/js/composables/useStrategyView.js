/*
 * What a page of the strategic center is about, and an answer that follows it: `centerView.js` says how. A page takes
 * `useStrategyView`, reads with `useStrategyResource` and acts through `useStrategyApi`; the frame keeps the address.
 */
import { addressIn, namedIn, strategy } from '../api/strategy.js';
import { useStrategyStore } from '../stores/strategy.js';
import { centerView } from './centerView.js';

export const {
    useView: useStrategyView, useAnswer: useStrategyResource, useApi: useStrategyApi, useAddress: useStrategyAddress,
} = centerView({ useStore: useStrategyStore, get: strategy.get, addressIn, namedIn });
