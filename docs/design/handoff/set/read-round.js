export const meta = {
  name: 'premier-read-round',
  description: 'Pages of the web are read state by state beside the release before, by hands that built none of them; what was lost goes back',
  phases: [{ title: 'Read', detail: 'each lane in a tree of its own, one hand after another' }],
}
// args: { last: '05:30', handin: '05:45', lanes: [{ name: 'the law', key: 'rl0', port: 8552, hands: 2, notes: 'rl0.md', pages: ['legal.risk', 'legal.case'], world: 'XDB=pd_second', settled: '…', say: '…' }] }
// Pages of the web alone (the app has w-read-app.js). Times are UTC. key is the tree, hands how many read one after another until the pages are through. world (another house than the usual one), settled (what
// the hand keeps to) and say (what it has to know of these pages) may be left out. Copied into the scratchpad first. LEAD.md, "How it is led", has a whole example.
const list = (what, n) => ({ type: 'array', items: { type: 'string' }, maxItems: n, description: what })
const HANDED = {
  type: 'object',
  properties: {
    commit: { type: 'string', description: 'the head of the design branch after your last joining' },
    read: list('pages that were read to their end, by their names alone', 60),
    back: list('what was truly lost and stands again: "page: what, and the test that holds it"', 40),
    mended: list('whatever else you mended, one line each', 30),
    runs: list('runs of proofs you asked for, and their pages', 6),
    shared: list('what belongs into a shared part and was left to the lead', 8),
    open: list('what is still open: the page first', 30),
    untouched: list('pages of your list nobody has come to, by their names alone', 60),
  },
  required: ['commit', 'read', 'back', 'mended', 'runs', 'shared', 'open', 'untouched'],
}
const { lanes, last, handin } = args
return await parallel(lanes.map((lane) => async () => {
  const out = { lane: lane.name, hands: [] }
  let left = lane.pages
  for (let n = 1; n <= lane.hands && left.length > 0; n++) {
    const one = await agent(
      `You are a head of web design who builds (Vue 3) on the redesign of Premier Dash, the owner's private control room for several companies, Arabic first. You built none of the pages before you.\n` +
      `Read /tmp/premier-v4/tmp/design/BRIEF.md first and keep to it: how to work fast, how to end. Then /tmp/premier-v4/tmp/design/READING.md: how a page is read state by state and what to ask of it. ${lane.settled ?? ''} KEY=${lane.key} · PORT=${lane.port}${lane.world ? ` · ${lane.world}` : ''} · your tree: /tmp/premier-v4/wt/${lane.key} (begin with \`bash /tmp/premier-v4/tools/fresh.sh ${lane.key}\`).\n` +
      `**The time.** This is a short round: begin no page after ${last} UTC and hand in by ${handin} UTC (\`date -u\`), with everything that holds committed, tested and joined, and the rest named. If it is past ${last} when you begin, hand in at once. Hand in earlier when your context has grown past 220k: somebody goes on from \`untouched\`. The cheap way is to read a page's two sources once, whole and beside each other, with the parts of this centre they draw (the release before lies in /tmp/premier-v4/wt/before; \`git diff --no-index\` of two pages thought anew says little: read them), several files in one call, and to open a browser only where the sources leave a doubt.\n` +
      `\n**Your job (hand ${n}): read these pages state by state beside the release before, in this order, each to its end:** ${left.join(', ')}.\n` +
      `They were judged for their look, several times, and their usual state is whole. What was lost stands where no walk goes. In the 150 pages of home, finance, trade, settings and the strategy other readers found on 1 January more than a hundred losses, about one a page, of these kinds: a list, a choice or one of several answers that fails took the search, the filters, the other ways and the act beside it with it; "nothing waits", "none is late", "no fault" was said to somebody from whom it was withheld, or where a check had come to no verdict, or from one page of several; what is withheld was not said where no row is in view; a nought led where nobody had counted or looked; why a figure is not known, or what an estimate rests on, had gone or stood only in the \`title\` of a mark, where no finger comes (\`basesOf\` in lib/untold.js, drawn by \`Untold\` or \`NoteLine\`, says it); how grave a thing is stood only in the colour of its mark; of several matters the first alone said its sentence, its reason or its way; who asked, who decided, when, and whose word a later change undid had gone as soon as something else stood there too; a record that ended, was put off, was sent back or is an older version did not say so, nor by whom and why; the second of two states was not said (locked and deactivated); a row no longer named its company where there are several, nor a window the record, the person or the company it changes; "the largest" was the largest of this page; "300 or more" had become 300; a run that waits in the queue, or that ended with nothing, did not say so; what a fold hides had a fault in it that nobody was told of. Look for the same and for the fifteen kinds of READING.md.\n` +
      `${lane.say ?? ''}\n` +
      `What was lost goes back in the new clothes with a test that fails without it; backend/resources/js/pages/askWithoutTheList.test.mjs, reasonsSaid.test.mjs, statesOfTheTools.test.mjs and pages/admin/centreStates.test.mjs show how. Nothing of PHP is touched, no question to the server changes, no test is made looser and no name of a test goes. A new word wants both dictionaries and \`php artisan premier:locale-manifest\`. Words, amounts and states that are right stay as they are: you are here for what went, and no page is thought anew.\n` +
      `Ask for one proof of the pages you changed (\`proof.sh\`) and do not wait for it. Notes for the next hand, short: docs/design/handoff/notes/${lane.notes}. Join with \`bash /tmp/premier-v4/tools/proof.sh --join ${lane.key}\` after the tests of what you touched have passed.\n`,
      { label: `${lane.name}: hand ${n}`, phase: 'Read', agentType: 'web-designer', effort: 'high', schema: HANDED },
    )
    if (!one) { log(`${lane.name}: hand ${n} ended without a hand-in`); break }
    out.hands.push(one)
    log(`${lane.name}: ${one.read.length} pages read, ${one.back.length} put back, ${one.untouched.length} to go`)
    left = one.untouched
    if (one.read.length === 0) break
  }
  out.untouched = left
  return out
}))
