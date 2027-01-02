#!/usr/bin/env bash
# gitleaks.sh   brings the scanner of secrets that the pipeline uses to /tmp/premier-v4/tools, its sum checked. machine.sh asks it; by itself it is run where dship.sh says that the scanner is not there.
set -euo pipefail
S=/tmp/premier-v4; V=8.30.0; FROM=https://github.com/gitleaks/gitleaks/releases/download/v$V
[ ! -x $S/tools/gitleaks ] || { echo "it is there"; exit 0; }
d=$(mktemp -d); trap 'rm -rf "$d"' EXIT; cd "$d"
curl -fsSL -o g.tgz $FROM/gitleaks_${V}_linux_x64.tar.gz; curl -fsSL -o sums.txt $FROM/gitleaks_${V}_checksums.txt
grep linux_x64.tar.gz sums.txt | sed 's/  .*/  g.tgz/' | sha256sum -c; tar -xzf g.tgz gitleaks; install -m 755 gitleaks $S/tools/gitleaks
