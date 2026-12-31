#!/usr/bin/env bash
# swap.sh [GB]   gives the machine 6 (or GB) of swap in tmp/machine/swap. All commands of a session share about 14 GB of memory, and with eight workers the
#                kernel ends a browser or a test when it is spent; what stands idle (the app of the release before, a second compiler) rests on the disk instead.
S=/tmp/premier-v4; F=$S/tmp/machine/swap; mkdir -p $S/tmp/machine
grep -q "$F" /proc/swaps && { echo "it is there: $(grep "$F" /proc/swaps)"; exit 0; }
[ -s $F ] || dd if=/dev/zero of=$F bs=4M count=$(( ${1:-6} * 256 )) status=none; chmod 600 $F; mkswap -q $F 2>/dev/null || mkswap $F > /dev/null; swapon $F && grep "$F" /proc/swaps
