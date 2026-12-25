#!/bin/bash
# phone-by-another-clock.sh 'YYYY-MM-DD HH:MM:SS' [TESTS…] : the phone's tests as if it were then, in UTC.
#
# The tool that runs them keeps the real clock, in a copy of its own: only the process a test stands in is
# told another day, and how long something takes is measured as ever. `faketime` stops every timer of Dart.
set -euo pipefail
export PHONE_CLOCK=$1; shift
HERE=$(cd "$(dirname "$0")/../../.." && pwd); FLUTTER=${FLUTTER:-/opt/flutter}; COPY=${COPY:-/tmp/premier-v4/tmp/flutter-clock}
TESTER=$COPY/bin/cache/artifacts/engine/linux-x64/flutter_tester
if [ ! -f "$TESTER.real" ]; then
  mkdir -p "$(dirname "$COPY")"; rm -rf "$COPY"; cp -a "$FLUTTER" "$COPY"; chown -R "$(id -u):$(id -g)" "$COPY"
  mv "$TESTER" "$TESTER.real"
  gcc -shared -fPIC -O2 -o "$COPY/ahead.so" "$HERE/tools/v5/lead/ahead.c" -ldl
  cat > "$TESTER" <<SH
#!/bin/bash
exec env LD_PRELOAD=$COPY/ahead.so CLOCK_AHEAD=\$(( \$(date -u -d "\$PHONE_CLOCK" +%s) - \$(date +%s) )) "\$0.real" "\$@"
SH
  chmod +x "$TESTER"
fi
cd "$HERE/mobile" && exec "$COPY/bin/flutter" test --no-pub "$@"
