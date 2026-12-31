The before/after page for the owner (closing):
1. node shots.mjs 'name|/path|corner' … takes both releases (8400 before, 8590 after) into before/ and after/ from final.txt (jobs: cut -d'|' -f1-3 final.txt).
2. final-app.txt (same five fields) for screens of the app: draw them with live_pages.dart in both trees into before/ and after/ under the same names.
3. films.txt: name|before.mp4|after.mp4|caption (files copied into gallery/films). numbers.json: speed before and after.
4. python3 build.py  → gallery/ (index.html, img, films); publish with publish_files (≤256 files, 64 MB; the rest in a second call), private to the owner.
