export const meta = {
  name: 'v5-visual-round',
  description: 'The one round over the pages of the strategic center: an invented world behind them, what a machine faults, and what a person sees, on the web and on the phone',
  phases: [{ title: 'Look', detail: 'each engineer a tree of its own and a group of pages' }],
}
const HAND = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'last commit on the branch' },
    done: { type: 'array', items: { type: 'string' }, description: 'what stands now, one short line each, at most 16' },
    found: { type: 'array', items: { type: 'string' }, description: 'what was wrong and what holds now, with the name of the test where one was written; faults of a rule, a right or a figure first' },
    open: { type: 'array', items: { type: 'string' }, description: 'what is not finished, was not seen, or needs somebody else, with the reason' },
    look_at: { type: 'array', items: { type: 'string' }, description: 'shared files touched, what the lead has to settle' },
    tests: { type: 'string', description: 'which tests and tours were run, with the last line of their output' },
  },
  required: ['commit', 'done', 'found', 'open', 'tests'],
}
const small = 'Keep what you print small: every line is read again at each later step. Look at pictures one or two at a time and only where you need them. Do not start agents, do not wait in loops, end your background programs. Never weaken, skip or delete a test. The database is always named (DB_DATABASE), never the default one. Never try to go around the proxy of this container, never contact anybody, never enter a real address, name or key of the owner anywhere.'
return await parallel(args.jobs.map((job) => () => agent(
  `You are ${job.who ?? 'a senior engineer'} on Premier Dash (Laravel, Vue, Flutter). V5, the Strategic Intelligence Center, is built and joined. You work in /tmp/premier-v4/wt/${job.name}, branch wt/${job.name}, database pd_${job.name}.\n` +
  `Your brief is ${job.brief}: read it first, whole, and what it names. ${job.does ?? ''}\n` +
  'This is one bounded pass and not a work without an end: begin with what an owner meets first, and stop when the pages of your brief have been gone through once and repaired. Faults are never named in commit messages, tests or documents: they say what holds now; you name them in your hand-in alone. The repository is public: invented names only.\n' +
  `${small} Take git merge --no-edit wt/int once more before you hand in. When it stands, is committed and checked, answer with the structured hand-in.`,
  { label: job.name, phase: 'Look', effort: 'high', schema: HAND },
)))
