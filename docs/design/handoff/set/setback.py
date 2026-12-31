#!/usr/bin/env python3
"""setback.py [RANGE]   merges in which the work of others was let go without a word: a file that only they had changed stands in the merge as it was before they did.
  setback.py claude/premier-design-system..HEAD      what this tree is about to join; proof.sh asks it before every joining, and joins nothing while it names something
  setback.py --since '2026-12-31 08:00' BRANCH       every merge since then, for whoever looks back
`git merge -s ours`, `git checkout --ours .` and a merge that was broken off and committed all the same do this: on 31 December, 19:04, 84 files of six pieces went back by one.
How it is put right, in the tree that has the merge M with its parents A and B:
  C=$(git commit-tree $(git merge-tree --write-tree A B | head -1) -p M -m back); git cherry-pick --no-commit $C      and what was changed since is settled so that both hold
Whoever does not want what others have changed says so in a commit of its own after the merge, where it is seen. It ends with 1 where something was let go."""
import subprocess, sys, re
def git(*a): return [x for x in subprocess.run(['git', *a], capture_output=True, text=True).stdout.split('\n') if x]
WRITTEN = re.compile(r'^(docs/design/coverage/(web|phone|parts|borrowed|unreached)\.md|docs/design/coverage/register\.json|backend/resources/js/i18n/locale-keys\.json|design/literals\.json)$')
changed = lambda a, b: set(git('diff', '--name-only', '--no-renames', a, b))
ended = 0
for line in git('log', '--merges', '--format=%H %P', *(sys.argv[1:] or ['claude/premier-design-system..HEAD'])):
    merge, own, *others = line.split()
    base = git('merge-base', own, others[0]) if len(others) == 1 else []
    if not base: continue
    let_go = sorted(f for f in ((changed(base[0], others[0]) - changed(base[0], own)) & changed(merge, others[0])) - changed(own, merge) if not WRITTEN.match(f))
    if not let_go: continue
    ended = 1
    print(git('log', '-1', '--format=%h of %d %H:%M: %s'.replace('%d %H:%M', '%ad'), '--date=format:%d %H:%M', merge)[0][:110], f'\n  parents {own[:9]} {others[0][:9]}; {len(let_go)} files that others had changed stand as they were before:')
    print('\n'.join('    ' + f for f in let_go[:12]) + (f'\n    and {len(let_go) - 12} more' if len(let_go) > 12 else ''))
sys.exit(ended)
