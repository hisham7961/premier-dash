#!/usr/bin/env bash
# clean-tmp.sh   what an app that was drawn (phone.sh, live tests) leaves in /tmp once it has ended: folders mobileXXXXXX with nothing but main.dart*.dill in them.
# Only those made before the oldest app that is still up (the standing one of the release before keeps its own two) are taken away.
# The standing app is the process group phone.sh wrote down for `before`; its folders are those that a living process of the group names.
before=$(cat /tmp/premier-v4/tmp/phone/before/group 2>/dev/null || echo 0)
kept=$(for p in $(ps -eo pid=,pgid= | awk -v g="$before" '$2==g{print $1}'); do tr '\0' '\n' < /proc/$p/cmdline 2>/dev/null; ls -l /proc/$p/fd 2>/dev/null; done | grep -oE '/tmp/mobile[A-Za-z0-9]{6}' | sort -u | xargs -rn1 basename | paste -sd' ')
oldest=$(ps -eo pgid=,etimes=,args= | grep '[f]lutter_tools.snapshot' | awk -v g="$before" '$1!=g{print $2}' | sort -rn | head -1); oldest=${oldest:-600}; oldest=$((oldest+120))
# A test whose run was cut off by its time stays behind without a parent, and holds 300 MB each: nobody hears it any more.
for p in $(ps -eo pid=,ppid=,etimes=,args= | awk '$2==1 && $3>180 && /flutter_tester/ && /--disable-vm-service/ && /premier-v4\/wt\//{print $1}'); do kill "$p" && echo "ended $p, which had no run any more"; done
n=0
for d in $(find /tmp -maxdepth 1 -name 'mobile??????' ! -newermt "@$(( $(date +%s) - oldest ))"); do
  case " $kept " in *" $(basename "$d") "*) continue;; esac
  [ "$(find "$d" -type f ! -name 'main.dart*.dill' | wc -l)" = 0 ] && { rm -rf "$d"; n=$((n+1)); }
done
# A run of tests that was cut off leaves its own folder (flutter_tools.XXXXXX, 300 MB each): those that no living process names are taken away.
named=$( { cat /proc/[0-9]*/cmdline 2>/dev/null | tr '\0' ' '; ls -l /proc/[0-9]*/fd /proc/[0-9]*/cwd 2>/dev/null; } | grep -oE 'flutter_tools\.[A-Za-z0-9]{6}' | sort -u | tr '\n' ' ')
for d in $(find /tmp -maxdepth 1 -name 'flutter_tools.??????' -mmin +15); do
  case " $named " in *" $(basename "$d") "*) continue;; esac
  rm -rf "$d"; n=$((n+1))
done
echo "taken away $n; $(df -h /tmp | awk 'END{print $4" free, "$5" full"}')"
# What the app of a tree was built into each time it was started anew (.dart_tool/flutter_build/HASH, 150 MB each): only the last is used. Older than two hours, and not younger than the app that stands.
m=0
for f in /tmp/premier-v4/wt/m*/mobile/.dart_tool/flutter_build/*/; do
  n=$(find "$f" -type f -printf '%T@\n' 2>/dev/null | sort -rn | head -1 | cut -d. -f1); [ -n "$n" ] || continue
  [ $(( $(date +%s) - n )) -gt 7200 ] && [ $(( $(date +%s) - n )) -gt "$oldest" ] && { rm -rf "$f"; m=$((m+1)); }
done
echo "builds of apps taken away $m; $(df -h /tmp | awk 'END{print $4" free, "$5" full"}')"
