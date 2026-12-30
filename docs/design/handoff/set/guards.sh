# guards.sh KEY [LINES] : what the guards of the web say of the files wt/KEY has written
key=$1; S=/tmp/premier-v4; cd $S/wt/$key
eval "$(sed -n '/^mine=/p' $S/tools/proof.sh)"
(cd backend && node --test $(cat $S/tmp/guards.txt) 2>&1; node $S/tools/names.mjs $mine 2>&1) | grep -E '^not ok|^    ([-+ ]|[a-z]+\/)' | grep -vE 'actual - expected|^    [-+ ] *[]{}[]' > $S/tmp/guards-$key.txt
eval "$(sed -n '/^  g=/p' $S/tools/proof.sh)"; echo "== $key"; echo "$g" | cut -c1-150 | head -${2:-12}; echo "$g" | wc -l
