"""taken-down.py — the mark of how the release before is taken down: what `hashFiles` of GitHub says of the walk, for TAKEN_DOWN in .github/workflows/ci.yml.
Run in the root of a tree with nothing uncommitted. A new mark makes GitHub walk through the release before once more (half an hour and more for the app)."""
import hashlib, subprocess
WALK = ['tools/screens/proof', 'tools/screens/tour', 'tools/screens/tour*.mjs', 'mobile/test/live_*.dart']
files = sorted(set(subprocess.run(['git', 'ls-files', *WALK], capture_output=True, text=True, check=True).stdout.split()))
if not files: raise SystemExit('run it in the root of a tree: here is nothing of the walk')
mark = hashlib.sha256()
for file in files:
    with open(file, 'rb') as one:
        mark.update(hashlib.sha256(one.read()).digest())
print(mark.hexdigest(), f'({len(files)} files)')
