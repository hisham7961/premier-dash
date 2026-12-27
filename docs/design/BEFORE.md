# The state before the redesign, in pictures

68 pictures of the web and 31 of the phone, taken on 27 December 2026 over an invented business. No real figure, name or account is in them. **They are not in the repository**: they lie in `/tmp/premier-v4/tmp/design/before/` on the machine they were taken on and are gone when it is. Whoever wants them for the comparison at the end moves them before that.

The name says it all: `page__language-theme-width.png`, the phone with `phone-` in front. Double pixel density, the whole length of the page. Every combination of language and theme is there at both widths: ar-dark-1440 8, ar-dark-375 10, ar-light-1440 25, ar-light-375 14, en-dark-1440 8, en-dark-375 10, en-light-1440 13, en-light-375 11.

**How to repeat them.** Fill a database of its own with the invented world (`tools/screens/README.md`, `tools/v7/world/Make.php`), start the server on it, then `tools/screens/tour.mjs` for the web and `tools/screens/tour-phone.mjs --pictures` for the phone. The phone tour is fixed at a width of 390 and single density; for these pictures a copy of it outside the repository was set to 375 and double.

On an empty database the two scripts of the invented world did not run through as they stand on this day: `demo/legal.php` asks for a company that a later part makes, and `Make.php` stops at a second source that looks like the first. A corrected copy outside the repository was used.

**What the pictures do not show truly.** The phone is drawn by the test engine of Flutter and not by a device: shadows come out as black lines, and the plan of the Virtual Office stays empty. On the web the Virtual Office shows its flat plan, because the browser without a screen has no 3D. The three web fonts were served from the machine itself. In the invented business the order book has one very large day.

## Web

| File | Address | Language | Theme | Width | Height |
|---|---|---|---|--:|--:|
| `login__ar-light-1440.png` | `/login` | ar | light | 1440 | 900 |
| `dashboard__ar-light-1440.png` | `/` | ar | light | 1440 | 1,787 |
| `dashboard__ar-dark-375.png` | `/` | ar | dark | 375 | 2,974 |
| `dashboard__en-dark-1440.png` | `/` | en | dark | 1440 | 1,853 |
| `dashboard__en-light-375.png` | `/` | en | light | 375 | 3,163 |
| `finance__ar-light-1440.png` | `/finance` | ar | light | 1440 | 3,178 |
| `finance-consolidation__en-light-1440.png` | `/finance/consolidation/1` | en | light | 1440 | 1,343 |
| `payments__en-light-1440.png` | `/payments` | en | light | 1440 | 1,690 |
| `cash-flow__ar-dark-1440.png` | `/cash-flow` | ar | dark | 1440 | 2,685 |
| `sales__ar-light-375.png` | `/sales` | ar | light | 375 | 3,427 |
| `sales__en-light-1440.png` | `/sales` | en | light | 1440 | 2,242 |
| `orders__ar-light-1440.png` | `/orders` | ar | light | 1440 | 1,560 |
| `order__en-dark-1440.png` | `/orders/1301` | en | dark | 1440 | 900 |
| `customers__ar-dark-1440.png` | `/customers` | ar | dark | 1440 | 1,627 |
| `inventory__ar-light-1440.png` | `/inventory` | ar | light | 1440 | 2,003 |
| `product__en-dark-375.png` | `/products/1` | en | dark | 375 | 2,865 |
| `products__en-light-1440.png` | `/products` | en | light | 1440 | 1,560 |
| `purchase-orders__en-dark-1440.png` | `/purchase-orders` | en | dark | 1440 | 1,592 |
| `deliveries__ar-light-1440.png` | `/deliveries` | ar | light | 1440 | 1,565 |
| `outlook__ar-light-1440.png` | `/outlook` | ar | light | 1440 | 1,914 |
| `what-if__en-light-1440.png` | `/what-if` | en | light | 1440 | 1,053 |
| `budgets__ar-dark-1440.png` | `/budgets` | ar | dark | 1440 | 1,193 |
| `reorder__ar-light-1440.png` | `/reorder` | ar | light | 1440 | 900 |
| `statistics__ar-light-1440.png` | `/statistics` | ar | light | 1440 | 1,270 |
| `explorer__en-dark-1440.png` | `/explorer` | en | dark | 1440 | 3,575 |
| `insights__ar-light-1440.png` | `/insights` | ar | light | 1440 | 3,108 |
| `reports__ar-light-1440.png` | `/reports` | ar | light | 1440 | 1,087 |
| `dashboards-builder__en-light-1440.png` | `/dashboards` | en | light | 1440 | 900 |
| `assistant__ar-light-1440.png` | `/assistant` | ar | light | 1440 | 900 |
| `notifications__ar-dark-375.png` | `/notifications` | ar | dark | 375 | 3,348 |
| `supplier__ar-light-375.png` | `/suppliers/1:1054` | ar | light | 375 | 3,571 |
| `customer__ar-light-1440.png` | `/customers/1:1027` | ar | light | 1440 | 1,922 |
| `legal-tower__ar-light-1440.png` | `/legal` | ar | light | 1440 | 3,999 |
| `legal-tower__en-dark-375.png` | `/legal` | en | dark | 375 | 8,627 |
| `legal-status__en-light-1440.png` | `/legal/status` | en | light | 1440 | 2,165 |
| `legal-tax-position__ar-dark-1440.png` | `/legal/tax-position?entity=1` | ar | dark | 1440 | 5,493 |
| `legal-entity__ar-light-1440.png` | `/legal/entities/1` | ar | light | 1440 | 2,986 |
| `legal-calendar__en-light-1440.png` | `/legal/calendar` | en | light | 1440 | 7,678 |
| `legal-risks__ar-light-1440.png` | `/legal/risks` | ar | light | 1440 | 1,493 |
| `legal-audit-year__en-dark-1440.png` | `/legal/audit/years/2026?entity=1` | en | dark | 1440 | 2,129 |
| `legal-closing__ar-light-1440.png` | `/legal/closing/2` | ar | light | 1440 | 2,242 |
| `legal-inbox__ar-dark-375.png` | `/legal/inbox` | ar | dark | 375 | 7,089 |
| `strategy-tower__ar-light-1440.png` | `/strategy` | ar | light | 1440 | 2,676 |
| `strategy-tower__en-dark-375.png` | `/strategy` | en | dark | 375 | 5,984 |
| `strategy-competitors__en-light-1440.png` | `/strategy/competitors` | en | light | 1440 | 2,209 |
| `strategy-war-room__ar-dark-1440.png` | `/strategy/war-room/3` | ar | dark | 1440 | 2,518 |
| `strategy-forecasts__ar-light-1440.png` | `/strategy/forecasts` | ar | light | 1440 | 1,762 |
| `strategy-decision__en-light-375.png` | `/strategy/decisions/2` | en | light | 375 | 3,301 |
| `workforce-office__ar-light-1440.png` | `/workforce` | ar | light | 1440 | 924 |
| `workforce-office__en-dark-1440.png` | `/workforce/office` | en | dark | 1440 | 948 |
| `workforce-tower__ar-dark-1440.png` | `/workforce/tower` | ar | dark | 1440 | 1,578 |
| `workforce-employees__en-light-1440.png` | `/workforce/employees` | en | light | 1440 | 2,194 |
| `workforce-employee__ar-light-1440.png` | `/workforce/employees/4` | ar | light | 1440 | 996 |
| `workforce-quality__en-dark-1440.png` | `/workforce/quality` | en | dark | 1440 | 3,118 |
| `workforce-day__ar-light-375.png` | `/workforce/day` | ar | light | 375 | 4,049 |
| `enterprise-tower__en-dark-1440.png` | `/enterprise` | en | dark | 1440 | 3,369 |
| `enterprise-tower__ar-light-1440.png` | `/enterprise` | ar | light | 1440 | 2,953 |
| `enterprise-tower__ar-light-375.png` | `/enterprise` | ar | light | 375 | 6,388 |
| `enterprise-marketing__ar-light-1440.png` | `/enterprise/marketing` | ar | light | 1440 | 4,945 |
| `enterprise-commerce__ar-dark-1440.png` | `/enterprise/commerce` | ar | dark | 1440 | 1,143 |
| `enterprise-treasury__en-light-1440.png` | `/enterprise/treasury` | en | light | 1440 | 2,231 |
| `enterprise-integrations__ar-light-1440.png` | `/enterprise/integrations` | ar | light | 1440 | 2,482 |
| `enterprise-supply__en-dark-375.png` | `/enterprise/supply` | en | dark | 375 | 11,178 |
| `enterprise-case__en-light-1440.png` | `/enterprise/cases/7` | en | light | 1440 | 1,018 |
| `settings__ar-light-1440.png` | `/settings` | ar | light | 1440 | 1,767 |
| `admin-odoo__en-light-1440.png` | `/admin/odoo` | en | light | 1440 | 4,147 |
| `admin-permissions__ar-dark-1440.png` | `/admin/permissions` | ar | dark | 1440 | 3,082 |
| `admin-audit__en-light-375.png` | `/admin/audit` | en | light | 375 | 6,659 |

## Phone

| File | Address | Language | Theme | Width | Height |
|---|---|---|---|--:|--:|
| `phone-home__ar-light-375.png` | `/` | ar | light | 375 | 3,060 |
| `phone-sales__ar-light-375.png` | `/sales` | ar | light | 375 | 2,783 |
| `phone-finance__ar-dark-375.png` | `/finance` | ar | dark | 375 | 4,963 |
| `phone-inventory__ar-light-375.png` | `/inventory` | ar | light | 375 | 1,358 |
| `phone-insights__ar-light-375.png` | `/insights` | ar | light | 375 | 3,777 |
| `phone-cash-flow__ar-dark-375.png` | `/cash-flow` | ar | dark | 375 | 6,295 |
| `phone-orders__ar-light-375.png` | `/orders` | ar | light | 375 | 2,640 |
| `phone-customers__ar-dark-375.png` | `/customers` | ar | dark | 375 | 4,149 |
| `phone-notifications__ar-light-375.png` | `/notifications` | ar | light | 375 | 4,437 |
| `phone-settings__ar-dark-375.png` | `/settings` | ar | dark | 375 | 1,772 |
| `phone-legal-tower__ar-light-375.png` | `/legal` | ar | light | 375 | 5,830 |
| `phone-strategy-tower__ar-dark-375.png` | `/strategy` | ar | dark | 375 | 3,752 |
| `phone-workforce-office__ar-light-375.png` | `/workforce` | ar | light | 375 | 2,016 |
| `phone-enterprise-tower__ar-dark-375.png` | `/enterprise` | ar | dark | 375 | 4,940 |
| `phone-enterprise-marketing__ar-light-375.png` | `/enterprise/marketing` | ar | light | 375 | 7,507 |
| `phone-strategy-decision__ar-dark-375.png` | `/strategy/decisions/2` | ar | dark | 375 | 2,549 |
| `phone-workforce-tower__ar-light-375.png` | `/workforce/tower` | ar | light | 375 | 4,683 |
| `phone-home__en-dark-375.png` | `/` | en | dark | 375 | 3,252 |
| `phone-finance__en-light-375.png` | `/finance` | en | light | 375 | 5,638 |
| `phone-outlook__en-light-375.png` | `/outlook` | en | light | 375 | 2,173 |
| `phone-budgets__en-dark-375.png` | `/budgets` | en | dark | 375 | 3,925 |
| `phone-what-if__en-light-375.png` | `/what-if` | en | light | 375 | 9,000 |
| `phone-statistics__en-dark-375.png` | `/statistics` | en | dark | 375 | 1,714 |
| `phone-suppliers__en-light-375.png` | `/suppliers` | en | light | 375 | 967 |
| `phone-targets__en-light-375.png` | `/targets` | en | light | 375 | 844 |
| `phone-enterprise-treasury__en-light-375.png` | `/enterprise/treasury` | en | light | 375 | 4,481 |
| `phone-legal-entity__en-dark-375.png` | `/legal/entities/1` | en | dark | 375 | 4,319 |
| `phone-legal-status__en-light-375.png` | `/legal/status` | en | light | 375 | 2,886 |
| `phone-strategy-war-room__en-light-375.png` | `/strategy/war-room/3` | en | light | 375 | 3,576 |
| `phone-workforce-work__en-dark-375.png` | `/workforce/work` | en | dark | 375 | 6,124 |
| `phone-deliveries__en-dark-375.png` | `/deliveries` | en | dark | 375 | 3,150 |
