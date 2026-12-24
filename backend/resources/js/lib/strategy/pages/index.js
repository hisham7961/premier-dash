/*
 * The pages of every piece of the center. Each piece writes its own file, and none of them this one.
 * What stands in a list is described in `lib/strategy/center.js`.
 */
import web from './web.js';
import fetch from './fetch.js';
import spend from './spend.js';
import know from './know.js';
import look from './look.js';
import presence from './presence.js';
import rivals from './rivals.js';
import markets from './markets.js';
import chances from './chances.js';
import guard from './guard.js';
import plans from './plans.js';
import group from './group.js';
import board from './board.js';
import office from './office.js';
import cso from './cso.js';

export const LISTS = {
    web,
    fetch,
    spend,
    know,
    look,
    presence,
    rivals,
    markets,
    chances,
    guard,
    plans,
    group,
    board,
    office,
    cso,
};
