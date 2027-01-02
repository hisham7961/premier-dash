#!/usr/bin/env bash
# packed.sh PATTERN   opens the packed files that are named to it line by line (.br, .gz) and says in which of them PATTERN stands. dship.sh asks it before every push about those that are sent.
# All of them at once, in the root of a tree, when a word is added to private-words.txt after they were sent:
#   git ls-files '*.br' '*.gz' | bash /tmp/premier-v4/tools/packed.sh "$(paste -sd'|' /tmp/premier-v4/private-words.txt)"
# It prints nothing where nothing stands in them, and ends with 1 where one could not be opened.
set -uo pipefail
bad=0
while IFS= read -r file; do
  [ -n "$file" ] || continue
  plain=$(mktemp)
  case $file in
    *.br) node -e 'process.stdout.write(require("zlib").brotliDecompressSync(require("fs").readFileSync(process.argv[1])))' "$file" > "$plain" || bad=1;;
    *) gzip -dc "$file" > "$plain" || bad=1;;
  esac
  ! grep -qaiE -- "$1" "$plain" || echo "$file"
  rm -f "$plain"
done
exit $bad
