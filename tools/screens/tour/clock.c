/*
 * The time of day of a program: it begins at NOW, in seconds since 1970, and goes on sixty times slower than
 * outside, so that a walk of two hours is made within two minutes of a day. `tour-phone.mjs` builds it and lays it
 * under the app (LD_PRELOAD). Only the time of day is another one: how long something takes, and when a timer
 * goes off, stays as it is.
 */
#define _GNU_SOURCE
#include <stdlib.h>
#include <sys/syscall.h>
#include <sys/time.h>
#include <time.h>
#include <unistd.h>

static const long long A_SECOND = 1000000000LL;

static void set(struct timespec *now)
{
    static long long start, began;
    long long real = now->tv_sec * A_SECOND + now->tv_nsec;
    if (began == 0) {
        const char *said = getenv("NOW");
        start = said ? atoll(said) * A_SECOND : real;
        began = real;
    }
    long long here = start + (real - began) / 60;
    now->tv_sec = here / A_SECOND;
    now->tv_nsec = here % A_SECOND;
}

int clock_gettime(clockid_t which, struct timespec *now)
{
    int went = (int) syscall(SYS_clock_gettime, which, now);
    if (went == 0 && (which == CLOCK_REALTIME || which == CLOCK_REALTIME_COARSE)) set(now);
    return went;
}

int gettimeofday(struct timeval *restrict now, void *restrict zone)
{
    struct timespec real;
    (void) zone;
    if (clock_gettime(CLOCK_REALTIME, &real) != 0) return -1;
    now->tv_sec = real.tv_sec;
    now->tv_usec = real.tv_nsec / 1000;
    return 0;
}

time_t time(time_t *into)
{
    struct timespec real;
    if (clock_gettime(CLOCK_REALTIME, &real) != 0) return (time_t) -1;
    if (into) *into = real.tv_sec;
    return real.tv_sec;
}
