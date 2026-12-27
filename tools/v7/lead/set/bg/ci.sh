bash /tmp/premier-v4/tools/ci-wait.sh $1 > /tmp/premier-v4/bg/ci-$2.txt 2>&1; tail -20 /tmp/premier-v4/bg/ci-$2.txt
