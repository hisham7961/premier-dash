#!/usr/bin/env bash
# first-day.sh TREE PORT      makes two houses of invented data where little is written yet, with the code of wt/TREE, serving it on PORT meanwhile:
#   pd_first    the companies and their business as an ERP is read; nothing about the law, the strategy, the offices or the connected companies
#   pd_second   the same, one company entered in the law, and the three centres switched on for it with nothing in them
# To see a page there as a tree's source stands: XDB=pd_first bash dev.sh KEY PORT, and snap.mjs with --tokens=/tmp/premier-v4/tmp/design/tokens-first.json
set -euo pipefail
S=/tmp/premier-v4; tokens=$S/tmp/design/tokens-first.json; word=$(openssl rand -hex 12)
cd "$S/wt/$1/backend"
export DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=premier DB_PASSWORD=premier CACHE_STORE=array SESSION_DRIVER=file QUEUE_CONNECTION=sync TOUR_TREE=$S/wt/$1
fresh() { psql -qU postgres -h 127.0.0.1 -c "drop database if exists $1 with (force)" -c "create database $1 owner premier ${2:-}"; }
fresh pd_first
export DB_DATABASE=pd_first
php artisan migrate --force --quiet
php artisan db:seed --force --quiet
php artisan premier:generate-demo > /dev/null
php artisan odoo:sync --mode=initial > /dev/null
php artisan tinker --execute='$u = App\Models\User::query()->create(["name" => "Owner", "email" => "owner@example.test", "password" => Illuminate\Support\Facades\Hash::make("'$word'"), "role_id" => App\Models\Role::query()->where("key", "owner")->value("id") ?? App\Models\Role::query()->value("id"), "locale" => "ar", "timezone" => "Asia/Kuwait", "is_owner" => true, "is_active" => true, "must_change_password" => false]); $u->companies()->sync(App\Models\Company::query()->pluck("id")->all()); file_put_contents("'$tokens'", json_encode(["owner" => $u->createToken("first", ["*"], now()->addDays(30))->plainTextToken]));' > /dev/null
fresh pd_second 'template pd_first'
export DB_DATABASE=pd_second APP_URL=http://127.0.0.1:$2
php -S "127.0.0.1:$2" -t public ../tools/screens/tour/serve.php > /dev/null 2>&1 & served=$!
trap 'kill $served' EXIT; sleep 2
token=$(node -p "require('$tokens').owner")
ask() { curl -sf -m 90 -X "$1" -H "Authorization: Bearer $token" -H 'Accept: application/json' -H 'Content-Type: application/json' -d "$3" "$APP_URL/api/v1$2"; }
number() { node -p 'JSON.parse(require("fs").readFileSync(0, "utf8")).data.id'; }
place=$(php artisan tinker --execute='echo App\Models\Jurisdiction::query()->firstOrCreate(["code" => "KW"], ["level" => "country", "country_code" => "KW", "name" => "Kuwait", "name_ar" => "الكويت", "timezone" => "Asia/Kuwait", "coverage_status" => App\Models\Jurisdiction::COVERAGE_UNKNOWN, "created_by" => 1])->id;' | tail -1)
ask POST /auth/reauthenticate "{\"password\":\"$word\"}" > /dev/null
company=$(ask POST /legal/entities '{"name":"Cedarline Medical Supplies Trading Company W.L.L.","name_ar":"شركة خط الأرز لتجارة المستلزمات الطبية ذ.م.م","country_code":"KW","jurisdiction_id":'"$place"',"entity_form":"WLL","registration_number":"EXAMPLE-1001","formation_date":"2015-03-01","functional_currency":"KWD","tax_residency_country":"KW"}' | number)
link=$(ask POST "/legal/entities/$company/companies" '{"company_id":1}' | number)
ask POST "/legal/entities/$company/companies/$link/verify" '{}' > /dev/null
on='{"on":true,"is_on":true,"reason":"The centre begins its work."}'
for one in /strategy/center/switch /enterprise/center/switch /workforce/center/switch "/strategy/center/companies/$company/switch" "/enterprise/companies/$company/switch"; do ask PUT "$one" "$on" > /dev/null; done
ask POST /workforce/center/offices "{\"legal_entities\":[$company]}" > /dev/null
ask PUT /workforce/offices/1/state '{"state":"on","reason":"The office begins its work."}' > /dev/null
echo "pd_first and pd_second stand; the owner's token is in $tokens"
