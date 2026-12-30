#!/usr/bin/env bash
# await.sh RUNFOLDER   comes back when the next agent of a wave has handed in (or broke), and says what it said
n=$(grep -cE '"type":"(result|error|failed)"' "$1/journal.jsonl")
until [ "$(grep -cE '"type":"(result|error|failed)"' "$1/journal.jsonl")" -gt "$n" ]; do sleep 20; done
python3 /tmp/premier-v4/tools/heard.py "$1" --since "$n" | cut -c1-1500
