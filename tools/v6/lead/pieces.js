export const meta = {
  name: 'v6-pieces',
  description: 'Pieces of V6, each in a tree of its own: built, its pages, one independent reading, and what it found mended',
  phases: [
    { title: 'Build', detail: 'tables, engines, addresses or a part of the office engine, with their tests' },
    { title: 'Pages', detail: 'the pages of the web on those addresses' },
    { title: 'Read', detail: 'one reader who did not build it; every finding with a probe' },
    { title: 'Mend', detail: 'one engineer reproduces, repairs or refuses each finding' },
  ],
}
// args.pieces: [{ name, build: 'server' | 'engine' | 'web' | 'phone' | <text> | false, pages: bool, read: bool | 'engine' | 'phone', say: { build, pages, read } }]
const line = (what) => ({ type: 'array', items: { type: 'string' }, description: what })
const HAND = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    done: line('what stands now, one short line each, at most 14'),
    contracts: line('classes, addresses, parts others may call, one line each with its signature, at most 20'),
    open: line('rows or parts not finished, with the reason, at most 10'),
    look_at: line('shared files touched, changed contracts, what the lead has to settle'),
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'done', 'contracts', 'open', 'tests'],
}
const FOUND = {
  type: 'object',
  properties: {
    findings: {
      type: 'array',
      maxItems: 12,
      items: {
        type: 'object',
        properties: {
          id: { type: 'string' },
          severity: { type: 'string', enum: ['critical', 'high', 'medium', 'low'] },
          title: { type: 'string' },
          where: { type: 'string', description: 'file:line' },
          what_happens: { type: 'string', description: 'input or state, and the wrong result, in at most 80 words' },
          promise: { type: 'string', description: 'the sentence of the specification, the directive or the rules it breaks' },
          probe: { type: 'string', description: 'path of the probe and what it printed' },
          shown: { type: 'boolean', description: 'true only when the probe was run and shows it' },
          repair: { type: 'string', description: 'the smallest repair that holds, and where else the same fault sits' },
        },
        required: ['id', 'severity', 'title', 'where', 'what_happens', 'promise', 'shown', 'repair'],
      },
    },
    held: line('what was tried and held, one line each, at most 20'),
    not_tried: line('what could not be tried here, with the reason'),
  },
  required: ['findings', 'held', 'not_tried'],
}
const MENDED = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    mended: line('finding, what holds now, name of the test'),
    refused: line('finding and the reason, with what was tried to reproduce it'),
    open: line('what is not repaired and why'),
    look_at: line('shared files or contracts changed, that other pieces have to know'),
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'mended', 'refused', 'open', 'tests'],
}
const small = 'Keep what you print small: every line is read again at each later step, and the owner complained of that cost. Do not start agents, do not wait in loops, end your background programs. Never weaken a test. The database is always named (DB_DATABASE), never the default one. Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere.'
const where = (n) => `in /tmp/premier-v4/wt/${n}, branch wt/${n}, database pd_${n}`
const say = (p, k) => (p.say && p.say[k] ? p.say[k] + '\n' : '')
const who = 'You are a senior engineer on Premier Dash (Laravel, Vue 3, Flutter), working on V6, the AI Workforce Center.'
const readFirst = (n) => `Read, in this order and once: docs/v6/handoff/RULES.md, docs/v6/ARCHITECTURE_AND_REUSE.md, docs/v6/handoff/STANDS.md (what stands and how it is called, in place of the pieces before yours), docs/v6/handoff/briefs/${n}.md, your rows (python3 tools/v6/matrix.py --list ${n}), and the paragraphs of docs/specifications/MASTER_V6.md your brief names.\n`
const handIn = (n) => `Hand in as docs/v6/handoff/RULES.md §5 says: commits, /tmp/premier-v4/rows6/${n}.json, /tmp/premier-v4/reports6/${n}.md. `
const BUILD = {
  server: (p) =>
    `You build the server half of the piece "${p.name}", ${where(p.name)}. First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p.name} php artisan migrate --force.\n${readFirst(p.name)}` +
    'Build everything of the piece that is not a page: tables, models, engines, addresses with strict requests and answers, texts of the server in both languages, jobs, rows of PageRegistry, tests. Commit as parts work.\n' +
    `Another engineer builds the pages after you, in the same tree, and the phone comes later on the same addresses. Write for both /tmp/premier-v4/reports6/${p.name}-server.md (at most 80 lines): every address with its permission, what it takes, the shape of its answer with one short example, its states and refusals, and what of the brief a page has to show. Write /tmp/premier-v4/rows6/${p.name}.json with every row of the piece (rows that wait for the page as partial).\n`,
  engine: (p) =>
    `You build the part "${p.name}" of the Premier Virtual Office Engine, ${where(p.name)}.\n${readFirst(p.name)}` +
    'You are the one who answers for how it looks and moves. Look at your own pictures again and again with a severe eye, and go on until a demanding owner would be proud of them. Commit as parts work.\n' + handIn(p.name) + '\n',
  phone: (p) =>
    `You build the part "${p.name}" of the workforce center on the phone (Flutter, mobile/), ${where(p.name)}. First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p.name} php artisan migrate --force.\n` +
    'Read, in this order and once: .claude/skills/premier-ui-excellence/SKILL.md, docs/v6/handoff/RULES.md, docs/v6/handoff/STANDS.md, docs/v6/handoff/briefs/phone.md (your part and the lines above the parts), docs/v6/NAVIGATION_PARITY_AND_ACCESSIBILITY.md, and the strategic center on the phone as it is.\n' +
    'Look at your pages once in rendered pictures (golden files of your own, not kept) in both languages, light and dark, narrow and wide, with large text, and mend what is wrong. Commit as parts work.\n' + handIn(p.name) + '\n',
  web: (p) =>
    `You build the piece "${p.name}" for the web, ${where(p.name)}.\n${readFirst(p.name)}` +
    'Look at your pages in a browser once with invented records, in both languages, light and dark, wide and narrow, and mend what is wrong. Commit as parts work.\n' + handIn(p.name) + '\n',
}
const pieceReading =
  '1. Whose it is: a record of another office by its number, through a list, a search, an event, a notice, an export, a job, a count, an error; a person who holds a company in part, without a permission a result rests on (`needs`), whose right was taken away a moment ago; an adviser from outside; a group; a shared employee seen from two offices.\n' +
  '2. Who may: an act above the level, outside the version, by an employee that nobody stands behind, by somebody who approves their own, by an instruction written in a document, a message or a lesson.\n' +
  '3. Is it true: a state without its record, progress nobody counted, "completed" without a result, something unknown told as nought or as "none", an old thing told as today\'s, a failure that looks like quiet, a word that claims more than there is.\n' +
  '4. Twice, at once, half: the same order, charge, approval, message twice; two people on one record; a worker that dies in the middle and goes on; content changed after approval.\n' +
  '5. What it must never do: write to Odoo, act outside, contact, publish, spend without a budget, ask a model when nobody asked for work, change its own rights.\n' +
  '6. Sums, worked out by hand beside the engine: currency, period, share, rounding, a missing part.\n' +
  '7. V1 to V5: does anything that stood behave otherwise with V6 off, or on?\n' +
  '8. The pages, if there are any: each state (nothing yet, off, paused, not permitted, failed, old) and both languages, by reading the page beside the address it asks.\n'
const engineReading =
  '1. How it looks: take pictures of every invented office, light and dark, whole, near, on 390 x 844, and rows of moments of people getting up, walking, sitting down, meeting, leaving. Judge them as a severe architect and animator would: proportion, material, light, hands and feet through things, sliding feet, dead eyes, jumps, flicker, something that looks cheap, toy-like or empty.\n' +
  '2. Does it say something untrue: somebody sent where they do not belong, busy when they are not, two at one place, somebody drawn who was not given.\n' +
  '3. Does it hold: figures and layouts that change every second, that are wrong, empty, large (150 people, 12 floors); lost graphics; closing in the middle of loading; opening twenty times; a missing file; a hidden page; no WebGL 2; `still` and `calm`.\n' +
  '4. The rules of the browser: nothing from another address, no WebAssembly, no worker made of a string, no fetch of a blob; run it under the policy of backend/app/Http/Middleware/SecurityHeaders.php as built by vite.\n' +
  '5. Its weight and its work a picture, measured, against the bounds of backend/resources/js/office/README.md; memory after closing.\n' +
  '6. Rights: every file under backend/resources/office named in NOTICES.md with source, revision and licence.\n'
const phoneReading =
  '1. Whose it is: another office chosen with an answer under way; a right taken away while a page is open; a page, link or notice of another office; 401, 403, 404, 409, 422, 429 and no connection on each kind of act; a button that `may` does not name.\n' +
  '2. Does it read what the server says: take real answers of the server (the test world gives them, see how tools/v6/phone_answers.mjs and test/workforce_kept.dart got theirs) and hold every repository against them and against docs/openapi.json: a field read by a wrong name, a null, an empty list, a second page, a new code without a word.\n' +
  '3. Is it true: a state, a count or a progress the server did not say, something unknown shown as nought or as "none", an old answer shown as now, "done" when it was not, an hour in the wrong zone, a figure cut or rounded.\n' +
  '4. Twice and half: a double tap, a slow answer, a lost answer sent again, what was typed after a refusal, going back in the middle, the app put away and opened again; nothing asks the server while it is away.\n' +
  '5. For whom it is: Arabic and English, both directions, dark, 320 points, doubled text, the longest names, a screen reader, what is said by colour alone, targets too small for a thumb.\n' +
  '6. Beside the web page of the same name: a fact, a state, a reason or an act that is missing and that docs/v6/NAVIGATION_PARITY_AND_ACCESSIBILITY.md does not name.\n' +
  '7. V1 to V5 on the phone: does anything that stood behave otherwise?\n'
return await pipeline(
  args.pieces,
  (p) => (p.build === false ? { commit: 'it stood already' } : agent( // an item that is null is dropped by the pipeline
    `${who} ` + (BUILD[p.build] ? BUILD[p.build](p) : `${where(p.name)}.\n${p.build}\n`) + say(p, 'build') + small + ' When it stands, is committed and tested, answer with the structured hand-in.',
    { label: `${p.name}: build`, phase: 'Build', effort: 'high', schema: HAND },
  )),
  (built, p) => (!p.pages ? { piece: p.name, built } : agent(
    `${who} You build the web pages of the piece "${p.name}", ${where(p.name)}. The server half stands in the same tree.\n` +
    `First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p.name} php artisan migrate --force.\n` +
    `Read, in this order and once: .claude/skills/premier-ui-excellence/SKILL.md, docs/v6/handoff/RULES.md, docs/v6/handoff/STANDS.md, backend/resources/js/components/workforce/README.md (the frame, the shared parts and how a page is listed), docs/v6/handoff/briefs/${p.name}.md, /tmp/premier-v4/reports6/${p.name}-server.md, your rows (python3 tools/v6/matrix.py --list ${p.name}) and the paragraphs of docs/specifications/MASTER_V6.md that say what is shown.\n` +
    'Build every page of the piece in Arabic and English, right to left and left to right, light and dark, for a wide and a narrow screen, with its states: nothing yet, off, paused, not permitted, failed, old. A page is built out of the shared parts; a part another piece needs as well goes to the shared ones. Where an address lacks something a page needs, add it on the server with its test. Tests of the pages as the others in the tree. Look at your pages in a browser once with invented records and mend what is wrong.\n' +
    `Hand in /tmp/premier-v4/reports6/${p.name}.md (at most 50 lines: what stands from the database to the screen, how others call it, what a reader has to know) and /tmp/premier-v4/rows6/${p.name}.json with every row of the piece as it is now, checked with python3 tools/v6/matrix.py --check.\n` +
    say(p, 'pages') + (built ? '' : 'The engineer before you ended without a hand-in: look at git log and git status first and finish the server half.\n') + small + ' When it stands, is committed and tested, answer with the structured hand-in.',
    { label: `${p.name}: pages`, phase: 'Pages', effort: 'high', schema: HAND },
  ).then((r) => ({ piece: p.name, built, pages: r }))),
  (so, p) => (!p.read ? { ...so, found: null } : agent(
    `You read a piece of Premier Dash (Laravel, Vue, Flutter) that somebody else has just built for V6, the AI Workforce Center, and find what breaks its promises. The code stands ${where(p.name)}. You change nothing in it but probes of your own in backend/tests/Feature/Zz/ (or a folder of your own under /tmp/premier-v4/tmp/), which stay uncommitted.\n` +
    `Read first: docs/v6/handoff/RULES.md (how tests are run here), docs/v6/ARCHITECTURE_AND_REUSE.md, docs/v6/handoff/briefs/${p.name}.md, /tmp/premier-v4/reports6/${p.name}.md (and ${p.name}-server.md beside it if it is there), and the paragraphs of docs/specifications/MASTER_V6.md the brief names. Then try to break it, once through; this is one bounded reading and not an audit without an end:\n` +
    (p.read === 'engine' ? engineReading : p.read === 'phone' ? phoneReading : pieceReading) + say(p, 'read') +
    'A finding counts when a probe shows it: write the probe, run it, say what it printed (for a picture: its path and what is wrong in it). What you only suspect goes in with shown=false. Do not report matters of taste, missing parts that another piece builds, or what the report already names as open. The more a fault could cost, the earlier it stands in the list.\n' + small + ' End with the structured answer.',
    { label: `${p.name}: read`, phase: 'Read', effort: 'high', schema: FOUND },
  ).then((found) => ({ ...so, found }))),
  (so, p) => {
    if (!so.found || !so.found.findings.length) { log(`${p.name}: nothing to mend`); return so }
    return agent(
      `${who} An independent reader went over the piece "${p.name}" ${where(p.name)} and found what stands below. Read docs/v6/handoff/RULES.md, docs/v6/ARCHITECTURE_AND_REUSE.md and /tmp/premier-v4/reports6/${p.name}.md first.\n` +
      'For each finding: reproduce it yourself, judge whether the promise it names is one the product really makes, then repair the cause at the smallest place that holds for every way in, look for the same fault elsewhere in the piece, and keep one proper test whose name says what holds now. Refuse what you cannot reproduce or what is no fault, with your reason. Low findings are repaired when the repair is small; otherwise say so in "open".\n' +
      'Faults are never named in commit messages, tests or documents: they say what holds now. Take the probes of the reader away (backend/tests/Feature/Zz/) when you are done.\n' +
      `The findings: ${JSON.stringify(so.found.findings)}\n` +
      `${small} First take the joined tree in: git merge --no-edit wt/int, and DB_DATABASE=pd_${p.name} php artisan migrate --force. Run the tests of the piece and the guards of docs/v6/handoff/RULES.md §3 before the last commit. Bring /tmp/premier-v4/reports6/${p.name}.md up to date with a last section "After the independent reading" of at most 12 lines, and /tmp/premier-v4/rows6/${p.name}.json. Answer with the structured hand-in.`,
      { label: `${p.name}: mend`, phase: 'Mend', effort: 'high', schema: MENDED },
    ).then((m) => ({ ...so, mended: m }))
  },
)
