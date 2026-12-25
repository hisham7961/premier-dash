/*
 * The pages of every piece of the center. Each piece writes its own file, and none of them this one.
 * What stands in a list is described in `lib/workforce/center.js`.
 */
import shell from './shell.js';
import office from './office.js';
import people from './people.js';
import studio from './studio.js';
import skills from './skills.js';
import work from './work.js';
import ops from './ops.js';
import talk from './talk.js';
import academy from './academy.js';
import memory from './memory.js';
import chief from './chief.js';
import arrange from './arrange.js';
import cost from './cost.js';
import gov from './gov.js';
import quality from './quality.js';

export const LISTS = {
    shell,
    office,
    people,
    studio,
    skills,
    work,
    ops,
    talk,
    academy,
    memory,
    chief,
    arrange,
    cost,
    gov,
    quality,
};
