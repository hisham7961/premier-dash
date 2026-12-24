# What reads differently after this release

For whoever knows the figures of the release before (V4) and finds one changed. Nothing recorded was rewritten and nothing was written to Odoo: the same records are read more exactly. Sales and invoice amounts and quantities do not move.

## Money and plans
| Where | What changed |
|---|---|
| Budgets, year to date and whole year | The same whichever month is looked at. Before, only the periods in view were counted |
| Operating expenses | Without the expenses whose kind Odoo does not say. Their amount stands beside, in the statement of profit in a section of its own. It concerns account types a company made itself in Odoo 14 and 15, and postings whose account has not arrived yet. Net profit and total expenses do not change |
| A budget on operating expenses | What is used is lower by that amount and what is left higher; both are marked as estimates until the kind is approved |
| Net profit of a company that posts no cost of what it sells | A figure, where it said "not available". Gross profit still is not available there |
| Operating profit | New: known gross profit less known operating expenses |
| Sales targets | Targets on different figures are no longer added, and sales of companies without a target no longer count towards another's |
| Cash forecast | Higher where monthly depreciation was taken for a payment |
| What-if | Break-even is slightly different everywhere, because the margin is no longer rounded first. In a period of reversals neither margin nor break-even is given |
| Subscriptions | What ended on the first day of a period belongs to its opening; running contracts have no completed lifetime; renewals in another currency are in the total at today's rate |
| Several figures that read as certain | Read as estimated: what is left of a budget, cash that rests on assumptions, simulated figures |
| Products, brands and customers on the sales page | A sale in another currency between midnight and 03:00 in Kuwait takes the rate of its day in Kuwait. A customer written in two ways is always given the same name |
| An expense whose approved kind is taken back | Counts as not known again in periods that are open. Closed periods keep what they said |
| The entries behind a part of an older group report | Appear also where the kind of an account changed after the report was finished. The list was empty |
| A plan that dates the passing of a limit out of books kept here | Says how complete those books are |
| A budget beside what was spent | The colour follows whether it is in the company's favour: less spent than planned is green, also with a minus sign. The forecast for the whole year says it too |

## Goods
| Where | What changed |
|---|---|
| Quantity to order, days of cover, cost of the order | Reckoned in the product's own unit and the unit it is bought in, after the supplier's discount |
| Rankings, comparisons, forecast, a product's page | By quantity in the product's own unit. Where two units do not convert, no quantity is given |
| Low stock | Longer: products that are sold out are in it |
| Lists by what a product is worth | A product whose worth is not known stands last, where it stood as if it were worth nothing |
| Expiring lots | Only what is still on the shelf. Lots that Odoo ties to no company appear |
| Quantities over two Odoo accounts | Added where both name the same reference unit. Before, a unit category counted as the same where its number was, whatever each account means by it |
| Batches in the compliance centre that Odoo ties to no company | Listed for a company that has or had them, and where they lie with nobody |
| Purchases by month, company, supplier | A corrected order moves with its lines at once |
| Sales and purchases by brand | Brands given by hand count at once. Where no brand rule is active this can be a large change |

## Tax and law
| Where | What changed |
|---|---|
| Home tax, estimate and return | Sales under a registration abroad are left out, or kept, by the approved rule of the home country. Without one they stay in and are named as not settled |
| Cost of a plan in several markets | No total where one market has no stated cost; the missing part is named |
| Closing a month | By the company's own day, not the server's |
| Draft rules read by the assistant | More of them without a start day, until a person writes it down from the source |

## Books kept by hand
| Where | What changed |
|---|---|
| Profit, turnover and tax base of a company without Odoo | An estimate until its months agree with their papers or are approved as complete. No figure where something is on record as missing |
| Income, expenses and result of such a company, on its own page | Carry the word "estimate" with its reason, as its turnover did, until every month is approved. The amounts are the same |
| Sums of its months on the phone | Show every decimal the currency has, as on the web |
| A new entry, file or word on a quiet month | Counts after a second person reviewed it and a third approved it, unless an owner recorded that one person may do both for that company |
| Turnover, limits, forecasts and scenarios of a company whose own books hold a closed account | No figure for whoever may not see closed accounts, with the permission it takes |
| The closing package of such books | Asks for the permissions over the statements and over files of the books, and over closed accounts where there is one |

## People and work
| Where | What changed |
|---|---|
| Outside advisers | See only the records, rooms and pages assigned to them by name. Whoever manages an engagement finds one task for each that is running: to say what its adviser is to see. A name that leads to a record they were not given is text and no link |
| Somebody engaged from a later day | Is listed as not begun among those who may open a company |
| Administrators who are no owner | See the companies they hold, and how many others there are |
| The audit trail | An entry about figures of a company is shown to whoever holds that company |
| Something approved and not yet done | Has to be approved again where the person who approved it lost the company or the permission since |
| Reports and recurring tasks whose day was missed | Come late, once, and name the day they were due |
| Records of the books that wait for a review or an approval | Stand in "My work" as one line for each company, for whoever may answer them. The page of approvals lists each |
| Choosing several companies | Says that their figures are added as they stand, with what they sold to each other still in them. Two companies of two Odoo accounts that look like one business are named, because its figures are counted twice there |

## The ledger
Seven permissions over journals are new. They are given by name, for a company, and no role holds them; the owner has them as owner.
| Where | What changed for whoever does not hold them |
|---|---|
| Trial balance, general ledger, balance sheet, cash flow statement | Closed as a whole, with the permission that is missing and whom to ask. Profit and loss stays, without the accounts behind the cost of sales |
| The figures and the file of a group, the audit package and the annual package | Closed in the same way |
| Journal entries, and the journal lines of an invoice | Closed until "View journal lines" is given. The invoice itself, its lines and its payments stay open |
| A list from which lines are left out | Says how many and of which kinds, that the view may be incomplete, and gives no balance |
| Expenses in the list of entries | Without the cost of sales, which is a kind of its own |
| Amounts compared with Odoo | Blank, with the reason. That two figures differ is still told |
| Interest on loans in the profit and loss | One line without an amount and without a name. The totals are the same |
| Lines on accounts nobody has named | Counted and not shown. Whoever holds the permission of every kind for the company sees them |
| Reports that need a permission | Stand on the shelf of their category with what they need, not at the end of the page |
| Answers the assistant gave earlier | Close when a permission that opened part of them is taken back, also one held for a single company |

## Menus
Every entry of a menu, tile, row and link follows the rights of whoever looks, on the web and on the phone. No permission was given or taken by this, and no address opened or closed: what is gone from a menu opened on a refusal before.
| Where | What changed |
|---|---|
| Outlook, Subscriptions, Cash flow, What if, Reorder | Gone from the menu of a role without "View dashboard" or without the page's own permission |
| Payments | Offered to whoever may see what customers owe or what is owed to suppliers |
| The figures, entries and files of a group | Offered to whoever may read all of its amounts. Until the permissions over journals are given that is the owner |
| A page of which a part is closed | Opens, and names the part and the permission it needs |
| A name that leads to a page the reader may not open | Is text and no link |
| Notices about planned cash and orders to place | Go to whoever also holds "View dashboard", because their page needs it. The list of what waits still holds them |

## Kept answers and long files
| Where | What changed |
|---|---|
| Invoices and orders whose lines do not add up | All of them are counted. Before, the count stopped at 500 and called that all, so it can jump and its weight can rise. The ten largest gaps of each company are named |
| A finding of the Data Quality Center | Names the figures it touches as every other page names them |
| Data Quality Center and what needs attention | The heavy checks of the mirror are worked out after a synchronisation that changed something. The page says as of when, says that something changed since, and offers "Check again now" |
| Legal control tower | Taxes and readiness of a company can be up to ten minutes old and say when they were worked out. Whatever changes a record they rest on has them worked out anew |
| Registers over 3,000 lines, packages of evidence | Are written by a worker. Whoever asked is told so and finds the file among the exports |

## The assistant
| Where | What changed |
|---|---|
| What it spent | Reads higher: a call that failed after it was paid for counts |
| A question that costs more than is left | Stops halfway, shows what it had read and says why |
| An amount in an answer | Is marked as not measured where the currency is not the one it was measured in |

After another company is chosen, every page empties before the new company's figures come: nothing of the first stays under the name of the second.
