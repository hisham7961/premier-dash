cd /tmp/premier-v4/wt/gate/backend
T_DIR=$PWD T_LIMIT=3000 TEST_SCHEMA_KEPT=1 bash /tmp/premier-v4/tools/t.sh pd_gate tests/Architecture tests/Feature/Strategy/Rivals tests/Feature/Strategy/Center tests/Feature/Strategy/Look tests/Feature/OpenApiDocumentTest.php tests/Feature/Access/PermissionCatalogueTest.php tests/Feature/Access/PageAccessTest.php > /tmp/premier-v4/bg/join-rivals.txt 2>&1
tail -3 /tmp/premier-v4/bg/join-rivals.txt
node --test "resources/js/**/*.test.mjs" > /tmp/premier-v4/bg/join-rivals-web.txt 2>&1; grep -E "^# (tests|pass|fail)" /tmp/premier-v4/bg/join-rivals-web.txt | paste -sd' '
grep -E "^not ok|^    not ok" /tmp/premier-v4/bg/join-rivals-web.txt | head
