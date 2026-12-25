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
  cat > "$COPY/ahead.c" <<'C'
#define _GNU_SOURCE
#include <dlfcn.h>
#include <stdlib.h>
#include <sys/time.h>
#include <time.h>
static long ahead(void) { static long s; static int known; if (!known) { const char *v = getenv("CLOCK_AHEAD"); s = v ? atol(v) : 0; known = 1; } return s; }
static int real(clockid_t c, struct timespec *t) { static int (*f)(clockid_t, struct timespec *); if (!f) f = dlsym(RTLD_NEXT, "clock_gettime"); return f(c, t); }
int clock_gettime(clockid_t c, struct timespec *t) { int r = real(c, t); if (r == 0 && (c == CLOCK_REALTIME || c == CLOCK_REALTIME_COARSE)) t->tv_sec += ahead(); return r; }
int gettimeofday(struct timeval *t, void *z) { struct timespec s; (void) z; if (real(CLOCK_REALTIME, &s)) return -1; t->tv_sec = s.tv_sec + ahead(); t->tv_usec = s.tv_nsec / 1000; return 0; }
time_t time(time_t *t) { struct timespec s; real(CLOCK_REALTIME, &s); time_t n = s.tv_sec + ahead(); if (t) *t = n; return n; }
C
  gcc -shared -fPIC -O2 -o "$COPY/ahead.so" "$COPY/ahead.c" -ldl
  cat > "$TESTER" <<SH
#!/bin/bash
exec env LD_PRELOAD=$COPY/ahead.so CLOCK_AHEAD=\$(( \$(date -u -d "\$PHONE_CLOCK" +%s) - \$(date +%s) )) "\$0.real" "\$@"
SH
  chmod +x "$TESTER"
fi
cd "$HERE/mobile" && exec "$COPY/bin/flutter" test --no-pub "$@"
