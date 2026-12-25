/* Every program it is loaded into sees the clock on the wall so many seconds ahead (CLOCK_AHEAD); how long something
 * takes is measured as ever. gcc -shared -fPIC -O2 -o ahead.so ahead.c -ldl, then LD_PRELOAD=ahead.so */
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
