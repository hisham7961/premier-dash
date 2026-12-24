export const meta = {
  name: 'v5-last-lanes',
  description: 'What holds V5 together at the end: isolation, threats, speed and the way back, each in a tree of its own',
  phases: [{ title: 'Prove', detail: 'one engineer for each part, who writes the tests and repairs what they find' }],
}
const HAND = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    done: { type: 'array', items: { type: 'string' }, description: 'what stands now, one short line each, at most 16' },
    found: { type: 'array', items: { type: 'string' }, description: 'every fault that was found: what happened, how much it could cost, what holds now, name of the test' },
    open: { type: 'array', items: { type: 'string' }, description: 'what is not finished or cannot be known here, with the reason' },
    look_at: { type: 'array', items: { type: 'string' }, description: 'shared files touched, what the lead has to settle' },
    tests: { type: 'string', description: 'which tests were run, with the last line of their output' },
  },
  required: ['commit', 'done', 'found', 'open', 'tests'],
}
const small = 'Keep what you print small: every line is read again at each later step. Do not start agents, do not wait in loops, end your background programs. Never weaken, skip or delete a test. The database is always named (DB_DATABASE), never the default one. Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere.'
return await parallel(args.jobs.map((job) => () => agent(
  `You are a senior engineer on Premier Dash (Laravel, Vue, Flutter). V5, the Strategic Intelligence Center, is built and joined. You do one part of what holds it at the end, in /tmp/premier-v4/wt/${job.name}, branch wt/${job.name}, database pd_${job.name}.\n` +
  `Read, in this order and once: docs/v5/handoff/RULES.md, docs/v5/ARCHITECTURE_AND_REUSE.md, docs/v5/handoff/briefs/${job.brief}.md, your rows (python3 tools/v5/matrix.py --list ${job.brief}), and the paragraphs of docs/specifications/MASTER_V5.md and docs/v5/OWNER_DIRECTIVE.md the brief names. The reports of the pieces stand in /tmp/premier-v4/reports5/: open the one of a piece when you come to it, and not before.\n` +
  `The brief has more than one part. Yours: ${job.does}\n` +
  'This is one bounded pass and not an audit without an end. What you find you reproduce with a test, repair at the smallest place that holds for every way in, look for elsewhere, and keep as a proper test whose name says what holds now. Faults are never named in commit messages, tests or documents: they say what holds now; you name them in your hand-in alone.\n' +
  `Hand in /tmp/premier-v4/reports5/${job.name}.md (at most 60 lines) and /tmp/premier-v4/rows5/${job.name}.json with the rows your part finishes, checked with python3 tools/v5/matrix.py --check. ${small} Take git merge --no-edit wt/int once more before you hand in. When it stands, is committed and tested, answer with the structured hand-in.`,
  { label: job.name, phase: 'Prove', effort: 'high', schema: HAND },
)))
