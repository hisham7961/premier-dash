The before/after page for the owner (closing):
0. cp -r /tmp/premier-v4/tools/owner "$(cat /tmp/premier-v4/scratchpad)/owner" and work there: everything below writes beside itself, and nothing of it belongs into the public repository.
   The release before stands on 8400 (before.sh). The new one: npm run build in wt/qa0/backend, then xserve.sh qa0 8590.
1. node shots.mjs 'name|/path|corner' … takes both releases (8400 before, 8590 after) into before/ and after/ from final.txt (jobs: cut -d'|' -f1-3 final.txt).
2. final-app.txt (same five fields) for screens of the app: bash app-pairs.sh before before, then bash app-pairs.sh after qa0, with the app of both trees up (before.sh, phone.sh qa0 8590).
3. films.txt: name|before.mp4|after.mp4|caption (files copied into gallery/films). numbers.json: speed before and after.
4. python3 build.py  → gallery/ (index.html, img, films). It goes to the owner alone, never into the repository.
