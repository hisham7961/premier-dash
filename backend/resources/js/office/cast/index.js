/**
 * The people of the office. See ../README.md for the door of this part and README.md beside this file for its inside.
 */
import CAST from '../../../office/cast.json';
import { fileOf } from '../files.js';
import { castOf } from './cast.js';
import { createLibrary } from './library.js';

export { ACTIONS } from './movements.js';

export const createCast = ({ first, library = createLibrary({ find: fileOf, first }), ...options }) => castOf(CAST.cast, { library, ...options });
