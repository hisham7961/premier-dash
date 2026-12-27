#!/usr/bin/env bash
# The whole reason of each failing test of one web file: why.sh FILE [MAX LINES EACH]
cd /tmp/premier-v4/wt/int/backend/resources/js && node --test "$1" 2>&1 | awk -v most="${2:-34}" '
/^not ok/ {on=1; n=0} /^(ok|# Subtest)/ {on=0}
on && /^  (stack|code|name|duration_ms|type|failureType|operator):/ {skip=1; next}
on && /^  [a-z]+:/ {skip=0}
on && !skip && n<most {print; n++}' | cut -c1-260
