#!/usr/bin/env bash
# subscribed.sh KEY [undo] — gives the own invented world of wt/KEY (database pd_KEY, XDB=NAME for another) subscriptions, so that the pages of subscriptions
# can be seen filled: 34 of them on three plans at two companies, running, paused, renewed, ended, some late, some due in a week, and what each was
# worth in every month of the last fourteen. The world that pages are proven over stays without them. `undo` takes them out again.
db=${XDB:-pd_$1}; export PGPASSWORD=premier
run() { psql -q -v ON_ERROR_STOP=1 -h 127.0.0.1 -U premier -d "$db" "$@"; }
run <<'SQL'
begin;
delete from subscription_observations; delete from subscription_observation_runs;
update sales_orders set is_subscription = null, subscription_state = null, subscription_plan_id = null, subscription_plan_odoo_id = null, subscription_plan_name = null,
    recurring_monthly = null, next_invoice_date = null, subscription_start_date = null, subscription_end_date = null, first_contract_date = null where is_subscription;
delete from subscription_plans;
update odoo_connections set subscription_state = null, subscription_shape = null, subscription_probed_at = null, subscription_history_from = null where id = 1;
commit;
SQL
if [ "${2:-}" = undo ]; then echo "$db is without subscriptions again"; exit 0; fi
run <<'SQL'
begin;
insert into subscription_plans (odoo_connection_id, odoo_id, name, billing_period_value, billing_period_unit, auto_close_limit, user_closable, active, synced_at, created_at, updated_at) values
    (1, 71, 'Monthly care box', 1, 'month', 15, true, true, now(), now(), now()), (1, 72, 'Quarterly refill', 3, 'month', 30, false, true, now(), now(), now()), (1, 73, 'Yearly supply', 1, 'year', 30, false, true, now(), now(), now());
create temporary table chosen as
    with one as (select distinct on (company_id, coalesce(commercial_partner_odoo_id, partner_odoo_id)) id, company_id, odoo_id, date_order::date as day, currency_code, coalesce(commercial_partner_odoo_id, partner_odoo_id) as buyer
        from sales_orders where odoo_connection_id = 1 and state in ('sale', 'done') and coalesce(commercial_partner_odoo_id, partner_odoo_id) is not null and date_order < now() - interval '45 days'
        order by company_id, coalesce(commercial_partner_odoo_id, partner_odoo_id), md5(id::text))
    select *, row_number() over (order by md5(id::text || 'b')) as n from (select *, row_number() over (partition by company_id order by md5(id::text || 'a')) as at from one) few where at <= 17;
update sales_orders o set is_subscription = true,
    subscription_state = case when c.n % 9 = 0 then '6_churn' when c.n % 11 = 0 then '4_paused' when c.n % 13 = 0 then '5_renewed' else '3_progress' end,
    subscription_plan_id = p.id, subscription_plan_odoo_id = p.odoo_id, subscription_plan_name = p.name,
    recurring_monthly = round((40 + (c.n * 37) % 460)::numeric, 2),
    subscription_start_date = current_date - ((c.n * 23) % 400 + 6)::int, first_contract_date = current_date - ((c.n * 23) % 400 + 6)::int,
    next_invoice_date = case when c.n % 9 = 0 then null when c.n % 7 = 0 then current_date - (c.n % 12 + 2)::int else current_date + ((c.n * 5) % 58)::int end,
    subscription_end_date = case when c.n % 9 = 0 then current_date - (c.n * 2 - 9)::int when c.n % 4 = 0 then current_date + (c.n * 4)::int else null end
from chosen c join subscription_plans p on p.odoo_id = 71 + (c.n % 3) where o.id = c.id;
insert into subscription_observations (odoo_connection_id, company_id, sales_order_id, order_odoo_id, observed_on, subscription_state, recurring_monthly, currency_code, subscription_plan_odoo_id, billing_cycle_key, commercial_partner_odoo_id, first_sighting, created_at)
    select 1, o.company_id, o.id, o.odoo_id, day::date, case when o.subscription_state = '6_churn' and day::date < o.subscription_end_date then '3_progress' else o.subscription_state end,
        round(o.recurring_monthly * (1 - 0.02 * (extract(year from age(current_date, day)) * 12 + extract(month from age(current_date, day))) * (o.id % 3))::numeric, 2),
        o.currency_code, o.subscription_plan_odoo_id, case o.subscription_plan_odoo_id when 71 then 'month' when 72 then 'quarter' else 'year' end, coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id), day::date = greatest(o.subscription_start_date, (current_date - interval '14 months')::date), now()
    from sales_orders o cross join lateral (select greatest(o.subscription_start_date, (current_date - interval '14 months')::date) as day union select d from generate_series(date_trunc('month', current_date) - interval '13 months', current_date, interval '1 month') d where d::date > o.subscription_start_date union select current_date) days
    where o.is_subscription;
insert into subscription_observation_runs (odoo_connection_id, observed_on, subscriptions_seen, observations_written, ran_at)
    select 1, d::date, (select count(*) from sales_orders where is_subscription and subscription_start_date <= d::date), (select count(*) from subscription_observations where observed_on = d::date), d + interval '4 hours'
    from generate_series(current_date - interval '14 months', current_date, interval '1 day') d;
update odoo_connections set subscription_state = 'discovered', subscription_shape = 'sale_order_subscription', subscription_probed_at = now(), subscription_history_from = (select min(observed_on) from subscription_observations) where id = 1;
commit;
SQL
run -Atc "select count(*) || ' subscriptions, ' || (select count(*) from subscription_observations) || ' looks at what they were worth, in $db' from sales_orders where is_subscription"
