# Country and rule coverage

*Written by `php artisan premier:coverage-doc` from the registers the screens read. Change those and
write it again; an edit here is lost. Required by `docs/specifications/MASTER_V4.md` §34.*

A country that was added is not a country that is covered. Two questions are kept apart:

- **What is held of the law of a place?** What people put on record there and approved: section 1.
- **What can the software do with a law?** The same for every place: sections 2 to 5.

This repository holds no law. It has no official text, rule, rate, deadline or form of any country,
so the answer to the first question is nothing for every place below, and only an installation can
change it. Rules are also made up here, to try the software. They are marked as invented, counted by
themselves and never as law, and no number of passing tests makes one of them say anything about a
country.

## 1. The places, and what is held of the law of each

The page Countries & places offers these 21 to a new installation, and any other is typed in there. Each comes
with its name, its level, the place it lies in and its time zone where it has one of its own. An
empty pack is somewhere to write: it has no version, so its subject still reads “Nothing on record”.

| Place | Level | Lies in | Empty packs | Subjects with law in force | Packs of invented rules | Its word |
|---|---|---|---|---|---|---|
| United States (الولايات المتحدة) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| United States, federal (الولايات المتحدة، المستوى الاتحادي) | Federal level | United States | 14 | 0 of 14 | 0 | Nothing held |
| Wyoming (وايومنغ) | State | United States | 14 | 0 of 14 | 0 | Nothing held |
| New Jersey (نيوجيرسي) | State | United States | 14 | 0 of 14 | 0 | Nothing held |
| United Arab Emirates (الإمارات العربية المتحدة) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| Abu Dhabi (أبوظبي) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Dubai (دبي) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Sharjah (الشارقة) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Ajman (عجمان) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Umm Al Quwain (أم القيوين) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Ras Al Khaimah (رأس الخيمة) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Fujairah (الفجيرة) | Emirate | United Arab Emirates | none yet | 0 of 14 | 0 | Nothing held |
| Abu Dhabi Global Market (سوق أبوظبي العالمي) | Free zone | Abu Dhabi | none yet | 0 of 14 | 0 | Nothing held |
| Dubai International Financial Centre (مركز دبي المالي العالمي) | Free zone | Dubai | none yet | 0 of 14 | 0 | Nothing held |
| Dubai Multi Commodities Centre (مركز دبي للسلع المتعددة) | Free zone | Dubai | none yet | 0 of 14 | 0 | Nothing held |
| Jebel Ali Free Zone (المنطقة الحرة بجبل علي) | Free zone | Dubai | none yet | 0 of 14 | 0 | Nothing held |
| Kuwait (الكويت) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| Oman (عُمان) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| Saudi Arabia (المملكة العربية السعودية) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| Iraq (العراق) | Country | none | 14 | 0 of 14 | 0 | Nothing held |
| Syria (سوريا) | Country | none | 14 | 0 of 14 | 0 | Nothing held |

The two counts are never added together. There is no percentage beside them either, because a share of
a list of subjects says nothing about how much of a law is covered.

## 2. The subjects of a place, and how each can stand

The law of a place is kept in 14 subjects, because a person is qualified for a subject and not for
a country:

- Tax on profits (ضريبة الأرباح)
- Tax on sales (ضريبة المبيعات)
- Sales tax by place (ضريبة البيع حسب المكان)
- Withholding on payments (الاستقطاع من المدفوعات)
- Payroll and social contributions (الرواتب والاشتراكات الاجتماعية)
- Customs and trade (الجمارك والتجارة)
- Forming a company (تأسيس الشركات)
- Licensing (الترخيص)
- Accounts and audit (المحاسبة والتدقيق)
- Governance and filings (الحوكمة والإقرارات)
- Employing people (توظيف الأشخاص)
- Rules for a particular trade (قواعد خاصة بنشاط بعينه)
- Data and privacy (البيانات والخصوصية)
- Penalties (الغرامات)

On a given day each of them stands at one of these words. Only the first is law here.

| Word | What it says |
|---|---|
| In force (ساري) | An approved version speaks on that day, and the pages answer from it. |
| Approved, starts later (معتمد ويبدأ لاحقاً) | A version is approved and applies from a day still to come. Until then nothing is answered from it. |
| Waits to be approved (بانتظار الاعتماد) | A version was checked against its text, and somebody who may approve rules has not decided yet. |
| Being written (قيد الكتابة) | Somebody is writing it. |
| Being looked into (قيد البحث) | Somebody is looking for the text. |
| No longer in force (لم يعد سارياً) | The last version was withdrawn or came to its end and nothing took its place. The one before it is not brought back. |
| Looked for and not available (جرى البحث عنه ولم يتوفر) | Somebody looked, and the text could not be obtained. |
| Cannot be held here (لا يمكن حفظه هنا) | Somebody looked, and the law is written in a way no kind of rule in section 3 can hold. |
| Nothing on record (لا شيء مسجَّل) | Nobody has looked. It does not say that nothing is required. |

## 3. What the software does with a rule of each kind

Any place and any subject may hold any of them. Each was tried with invented rules, and none with a
country’s law. Without an approved rule the pages named here say that it is not known, and never that
nothing is due. How a rule is written and read is in `RULE_ENGINE_AND_SOURCE_VERSIONING.md`, and how a tax
is worked out in `TAX_CALCULATION_AND_RECONCILIATION.md`.

| Kind of rule | What is worked out from it | Said under |
|---|---|---|
| Whom the law reaches (من يسري عليه القانون) | Whether a matter the law raises concerns this company at all | Controls & registers |
| When registration is due (متى يجب التسجيل) | How near a company’s sales are to a limit, and the duty to register once they pass it | Registration limits, Compliance status, Simulator |
| A rate (نسبة ضريبية) | The tax on recorded sales, profits and payments, beside what the books recorded and never in its place | Tax position, Other taxes, Government filings, Expansion, Simulator |
| A relief or an exemption (إعفاء أو تخفيف) | A lower rate, or a duty that is not owed, with the reason | Tax position, What applies, Simulator |
| A cost that lowers the tax (تكلفة تخفض الضريبة) | Costs in the books that somebody should look at before the year’s tax is settled | Financial audit |
| A last day (آخر موعد) | The last day of a duty, moved off a day off in the way the rule says | Compliance status, Calendar |
| A penalty (غرامة) | What being late or missing a duty could cost, never as a sum that is owed | Risks, Tax ledger, Simulator |
| A return to file (إقرار واجب التقديم) | A duty for each period, and the return that answers it | What applies, Compliance status, Government filings |
| How long records are kept (مدة حفظ السجلات) | The duty to keep a record, and for how long | Compliance status, Controls & registers |
| What a product needs (ما يلزم المنتج) | What a market asks of a product: a paper, a line on its label, a limit on an ingredient | Products & markets |
| How something across a border is treated (معاملة ما يعبر الحدود) | How a sale, a presence or a transfer across a border is treated, for a person to conclude | Cross-border |
| What becomes of a loss (مصير الخسارة) | How long a loss is carried, and how much of a later profit it takes up | Tax position |
| How many a meeting needs (نصاب الاجتماع) | Whether enough of a company was at a meeting, and whether it was called in time | Governance |
| A form of company (شكل قانوني للشركة) | What each form of company asks of its owners, its capital and its manager | Countries & places, Entities, Expansion |
| A duty that starts with an event (التزام ينشأ عن حدث) | A duty that starts when something is written down, such as a change of owners | What applies, Compliance status |
| How a licence is renewed (تجديد الرخصة) | When a licence has to be renewed, counted from its own last day | What applies, Compliance status, Calendar |
| How a profit is divided between places (تقسيم الربح بين الأماكن) | How much of a profit each place taxes, where a business is in more than one, from what somebody recorded for the place | Tax position, Government filings |
| How a profit taxed in two countries is relieved (رفع الازدواج الضريبي عن ربح خضع للضريبة في دولتين) | What becomes of a profit another country has taxed as well: it is left out, or the tax paid there comes off, up to the limit the rule states | Tax position, Government filings, Cross-border |

## 4. Forms of company, duties, periods and activities

Which **forms of company** exist is law of a place, so none is listed. A form is known once an approved
rule names it. Until then the form on a company’s record is a word somebody typed, and no limit is
read from it.

No **duty** is listed, nor a **period** it is owed for. A duty is found for one company, from an approved
version and for a period of that company’s own calendar, and it names the version. One a person added
without a rule is theirs, and makes no subject covered. A question about an earlier day is answered by
the version of that day, or not at all.

An **activity** can be chosen for a company the day it is on the list. That does not say that anybody
read a country’s law on it. So for every pair of an activity and a country the page Industries says
one of three things: that nobody researched it, that rules about it are recorded and none is in force,
or that approved rules name it. It never says that the law is complete. Here every pair is at the first.

| Activity | Rules in force that name it, in all places together |
|---|---|
| Product trading and distribution (تجارة وتوزيع المنتجات) | 0 |
| Retail (البيع بالتجزئة) | 0 |
| Wholesale (البيع بالجملة) | 0 |
| E-commerce (التجارة الإلكترونية) | 0 |
| Services (الخدمات) | 0 |
| SaaS and subscriptions (البرمجيات كخدمة والاشتراكات) | 0 |
| Software and applications (البرمجيات والتطبيقات) | 0 |
| Projects and contracts (المشاريع والعقود) | 0 |
| Cosmetics and personal care (مستحضرات التجميل والعناية الشخصية) | 0 |
| Food supplements (المكمّلات الغذائية) | 0 |
| Import and export (الاستيراد والتصدير) | 0 |
| Hosting and data centres (الاستضافة ومراكز البيانات) | 0 |
| Mobile applications (تطبيقات الهاتف) | 0 |
| Logistics and delivery (الخدمات اللوجستية والتوصيل) | 0 |
| Digital services (الخدمات الرقمية) | 0 |

## 5. What two places are compared on

The page Expansion sets places side by side on 16 points. A finding is what somebody looked up, kept with
its day and its source. A point nobody looked up says so, and never reads as free, permitted or
nothing to do. A place without approved rules answers none of them. No finding about any place is in
this repository.

| Point | Answered from | Held here, in all places together |
|---|---|---|
| Formation cost (تكلفة التأسيس) | A finding | 0 |
| Foreign ownership (الملكية الأجنبية) | A finding, and beside it the approved rules on each form of company | 0 |
| Permitted activities (الأنشطة المسموح بها) | A finding | 0 |
| Residence (الإقامة) | A finding | 0 |
| Taxes (الضرائب) | Approved rules, and nowhere else | 0 |
| Reliefs and exemptions (الإعفاءات والحوافز) | Approved rules, and nowhere else | 0 |
| Banking (الخدمات المصرفية) | A finding | 0 |
| Payment gateways (بوابات الدفع) | A finding | 0 |
| Import and export (الاستيراد والتصدير) | A finding | 0 |
| Selling at home and abroad (البيع محلياً ودولياً) | A finding | 0 |
| Operating and renewal costs (تكاليف التشغيل والتجديد) | A finding | 0 |
| Audit requirements (متطلبات التدقيق) | A finding | 0 |
| Premises and employment (المقار والتوظيف) | A finding | 0 |
| Legal restrictions (القيود القانونية) | A finding | 0 |
| Dissolution (التصفية) | A finding | 0 |
| Risks (المخاطر) | A finding, and the approved rule on a penalty where it names one | 0 |

## 6. How a place rises

By what people do, one step after another, and by nothing the software does:

- a rule: written, rests on an accepted text, its texts were compared with the original, has the day it starts, passes its own cases, checked by somebody, approval asked for, approved, put in force, its pack is published;
- a rule a model proposed: the same, and before anything else somebody answers for it;
- a pack: written, has rules in it, has the day it starts, tried out, checked by somebody, approval asked for, approved, published.

Whoever asks for an approval is not the one who gives it. A pack that came in as a file starts as a
draft, whatever it was where it came from. The five words a place can have, with what earns each, are
in section 3 of `docs/LEGAL_CAPABILITIES.md`. The highest, Certified (موثَّق), waits for three things
this repository cannot supply: official texts, the signature of somebody qualified in the law of the
place, and a filing its authority accepted.

## 7. Where an installation reads its own coverage

Its coverage is on its own pages, on the web and on the phone, and never in this document: this
repository is public.

| Question | Page | Address |
|---|---|---|
| How many subjects have law in force in each place, and how many packs are invented | Countries & places | `/legal/jurisdictions` |
| One place subject by subject, on any day: what is in force, what is being written, the texts behind it, the day they were last checked, and the forms of company | The same, one place | `/legal/jurisdictions/{place}` |
| The places, kinds of company, activities and subjects of our companies together: which are covered, which are not, and which nobody knows | Control tower | `/legal` |
| The word of each place, and what earned it | Official sources | `/legal/sources` |
| One activity in every country | Industries | `/legal/industries/coverage` |
| What no approved rule covers for our companies | What applies | `/legal/discovery` |
| Each matter of tax for one company | Tax registrations | `/legal/tax-registrations/matters` |

## 8. What keeps this true

| What is said | The test that holds it |
|---|---|
| The places come with nothing of their law, and each is on the list and no more | `backend/tests/Feature/Legal/CountryBuilderTest.php` |
| A place with only invented rules has no law in force, earns no more than the word that the software was tried, and is given no share | `backend/tests/Feature/Legal/InventedLawStandsApartTest.php` |
| The highest word needs approved rules, a signature and an accepted filing | `backend/tests/Architecture/CapabilityRegisterTest.php` |
| Nothing can say how far a country has come beside its own packs | `backend/tests/Architecture/CoverageIsDerivedTest.php` |
| An activity no approved rule names is covered by none, and says why | `backend/tests/Feature/Legal/IndustryApiTest.php` |
| A subject with no approved rule is unknown for a company and never met | `backend/tests/Feature/Legal/ObligationStatusApiTest.php` |
| This document says what the registers say | `backend/tests/Architecture/CapabilityDocumentTest.php` |
