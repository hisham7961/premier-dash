#!/bin/bash
# written.sh "message" [ROWS…] : after pieces were joined into wt/int, everything that is written out of the tree is written again, the rows of the pieces named are recorded, and it is committed.
S=/tmp/premier-v4; cd $S/wt/int || exit 1; export PATH=/opt/flutter/bin:$PATH; M=$1; shift
python3 tools/v7/lead/boundaries.py 2>&1 | tail -3
node tools/v6/phone_words.mjs enterprise/acts 2>&1 | tail -1
(cd backend && DB_DATABASE=pd_int php artisan migrate --force 2>&1 | grep -v "^$\|Nothing to migrate\|Running migrations" | tail -4)
bash $S/tools/regen.sh 2>&1 | grep -v "Woah\|superuser\|^ *$\|📎\|^  /\|^ M " | tail -7 | cut -c1-260
R=""; for n in "$@"; do python3 tools/v7/matrix.py --check $S/rows7/$n.json | grep -v "nothing wrong" | head -8; R="$R $S/rows7/$n.json"; done
[ -z "$R" ] || python3 tools/v7/matrix.py --record $R 2>&1 | tail -1
bash $S/tools/c.sh "$M"
