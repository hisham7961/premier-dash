#!/usr/bin/env bash
# app-pairs.sh before|after KEY [ONLY]: the pictures of final-app.txt from the standing app of the tree wt/KEY (phone.sh), into before/ or after/
here=/tmp/claude-0/s/381345764997/scratchpad/owner; side=$1; key=$2; only=${3:-.}; own=/tmp/premier-v4/tmp/phone/$key
done_yet() { for i in $(seq 300); do [ -f "$own/ask.json.done" ] && return 0; sleep 1; done; return 1; }
grep -E "$only" "$here/final-app.txt" > "$here/.asked-$side"
for corner in $(cut -d'|' -f3 "$here/.asked-$side" | sort -u); do
  pages=$(awk -F'|' -v c="$corner" '$3==c {print $2}' "$here/.asked-$side" | paste -sd,)
  done_yet; bash /tmp/premier-v4/tools/phone.sh "$key" draw "$pages" "$corner" NAME=gal- SCALE=2 < /dev/null > /dev/null 2>&1
  sleep 3; done_yet; echo "$corner: $(cut -c1-300 "$own/ask.json.done" | tr '\n' ' ')"
  while IFS='|' read -r name page at rest; do
    [ "$at" = "$corner" ] || continue
    file="$own/pictures/gal-$(sed -E 's#[ /:]+#-#g' <<< "$page")-$corner.png"
    if [ -f "$file" ]; then python3 -c "from PIL import Image; import sys; Image.open(sys.argv[1]).convert('RGB').save(sys.argv[2], quality=90)" "$file" "$here/$side/$name.jpg"; else echo "no picture of $name: $file"; fi
  done < "$here/.asked-$side"
done
