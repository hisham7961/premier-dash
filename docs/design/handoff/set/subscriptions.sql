-- Invented renewals for the invented world: what falls due, what is late, what was lost, what grew, over a year that was watched every day.
-- psql … DATABASE -f subscriptions.sql ; it may be run again.
begin;
delete from subscription_observations where sales_order_id in (select id from sales_orders where name like 'SUB/%');
delete from subscription_observation_runs;
delete from sales_orders where name like 'SUB/%';
delete from subscription_plans where odoo_id in (9901, 9902, 9903);
insert into subscription_plans (odoo_connection_id, odoo_id, name, billing_period_value, billing_period_unit, active, billing_cycle_key, created_at, updated_at) values
 (1, 9901, 'Monthly refill', 1, 'month', true, 'month:1', now(), now()), (1, 9902, 'Quarterly refill', 3, 'month', true, 'month:3', now(), now()), (1, 9903, 'Yearly care', 1, 'year', true, 'year:1', now(), now());
create temp table s on commit drop as
with who as (select id, odoo_id, name, row_number() over (order by id) n from partners where removed_at is null and is_company and id in (select partner_id from sales_orders where company_id = 1) limit 18)
select n, who.id pid, who.odoo_id poid, who.name pname, (array[9901,9901,9902,9903])[1 + n % 4] plan,
  round((60 + (n * 137) % 640)::numeric, 3) amount,
  (current_date - ((n * 41) % 330 + 20)::int)::date began,
  case when n in (4, 9) then '6_churn' when n = 13 then '4_paused' else '3_progress' end stage,
  case when n in (4, 9, 13) then null when n in (3, 11) then current_date - (n::int) when n % 3 = 0 then current_date + (n::int / 3) when n % 3 = 1 then current_date + (12 + n)::int else current_date + (40 + 2 * n)::int end::date next
from who;
insert into sales_orders (odoo_connection_id, odoo_id, company_id, name, partner_id, partner_odoo_id, commercial_partner_odoo_id, partner_name, date_order, state, currency_code, amount_untaxed, amount_tax, amount_total, company_currency_code, rate_to_company, amount_untaxed_company, amount_total_company, is_subscription, subscription_state, subscription_plan_id, subscription_plan_odoo_id, subscription_plan_name, recurring_monthly, next_invoice_date, subscription_start_date, subscription_end_date, first_contract_date, synced_at, created_at, updated_at)
select 1, 990000 + n, 1, 'SUB/' || lpad(n::text, 4, '0'), pid, poid, poid, pname, began, 'sale', 'KWD', 0, 0, 0, 'KWD', 1, 0, 0, true, stage, p.id, plan, p.name, amount, next, began, case when stage = '6_churn' then current_date - (n * 5)::int end, began, now(), now(), now()
from s join subscription_plans p on p.odoo_id = s.plan;
insert into subscription_observation_runs (odoo_connection_id, observed_on, subscriptions_seen, observations_written, ran_at) select 1, d::date, 18, 0, d from generate_series(current_date - 360, current_date, interval '1 day') d;
insert into subscription_observations (odoo_connection_id, company_id, sales_order_id, order_odoo_id, observed_on, subscription_state, recurring_monthly, currency_code, subscription_plan_odoo_id, billing_cycle_key, commercial_partner_odoo_id, first_sighting, created_at)
select 1, 1, o.id, o.odoo_id, s.began, '3_progress', case when n % 5 = 0 then amount * 0.7 when n % 7 = 0 then amount * 1.3 else amount end, 'KWD', plan, p.billing_cycle_key, poid, false, now() from s join sales_orders o on o.name = 'SUB/' || lpad(n::text, 4, '0') join subscription_plans p on p.odoo_id = s.plan;
insert into subscription_observations (odoo_connection_id, company_id, sales_order_id, order_odoo_id, observed_on, subscription_state, recurring_monthly, currency_code, subscription_plan_odoo_id, billing_cycle_key, commercial_partner_odoo_id, first_sighting, created_at)
select 1, 1, o.id, o.odoo_id, (current_date - (n * 1.5)::int)::date, stage, amount, 'KWD', plan, p.billing_cycle_key, poid, false, now() from s join sales_orders o on o.name = 'SUB/' || lpad(n::text, 4, '0') join subscription_plans p on p.odoo_id = s.plan where n % 5 = 0 or n % 7 = 0 or stage <> '3_progress' on conflict do nothing;
commit;
