# Contract for systems of one's own

[العربية](#العربية)

For whoever looks after a system of the company that is to be read by Premier Dash: a shop, a delivery system, a platform with subscribers. The platform asks, the system answers. Nothing is ever written to it, and it is told nothing but what stands below. Until a system answers, it stands in the catalogue as "catalogued" and brings the same as a file.

## Which contract is whose

| System | Contract | Version | What it tells | An example of every answer |
| --- | --- | --- | --- | --- |
| Store Syria (`store_syria`), or any shop | `own_shop` | `v1` | Orders with their lines, returns, products with prices | [OWN_SHOP.md](data/OWN_SHOP.md) |
| Delivery Syria (`delivery_syria`), or any delivery system | `own_logistics` | `v1` | Parcels, cash collected and its settlements | [OWN_SUPPLY.md](data/OWN_SUPPLY.md) |
| Lynomia (`lynomia`), or any platform with subscribers | `own_platform` | `v1` | Plans, subscriptions, bills, use, checks of its services, incidents | below |
| A warehouse, a supplier | `own_warehouse`, `supplier_portal` | `v1` | Stock and freights, orders to a supplier | [OWN_SUPPLY.md](data/OWN_SUPPLY.md) |
| Marketing of one's own | `own_marketing` | `v1` | Campaigns, days of advertising and of visits | [OWN_MARKETING.md](data/OWN_MARKETING.md) |

Each contract is a file of data in `backend/resources/connect/`. A system that answers in another shape is not changed for it: in the builder ("Connectors of your own") a contract is where one begins, and each question and each field can be written as the system has it.

## Rules

1. `GET` over https, at the root of the server, on the usual port, with a certificate that is valid. The name of the server is entered here by one person and approved by another. A server inside a private network is not asked.
2. `Authorization: Bearer <reading key>`: at least 32 random signs, made for Premier Dash alone, good for these questions and nothing else, and able to be taken back. A wrong key is answered with 401. The key is entered in the platform and never sent by mail or written into a page.
3. JSON. An amount is text with a point (`"12.500"`), with its currency beside it. A moment is ISO 8601 with its zone, a day is `YYYY-MM-DD`. A number of a record never changes and is never given twice.
4. What is not known is `null` or left out, never `0`, `"-"` or a guess.
5. Lists come in pages: `limit` is how many at most, `cursor` is what the last answer gave as `next`, `more` says whether there is another page. They are in the order of `changed_at`, then of `id`.
6. `since` asks for all that changed at or after it, ended and cancelled ones too. `from` and `to` are days, both included. What was taken away stays, with its state.
7. Too fast: 429 with `Retry-After` in seconds. Any other trouble: 400 or above with `{"error": "key" | "not_allowed" | "slower" | "question" | "later"}`.
8. No name, address, telephone number or e-mail of a person. A customer or a subscriber is a number of theirs, and it is turned into a sign here before it is kept.
9. A new field may be added at any time. A field that changes its meaning, or goes, is a new version (`/premier/v2/`), and both answer for 90 days.
10. `measure` in `usage` is a word that is counted here: `documents`, `calls`, `failed_calls`, `images`, `installs`, `removals` for what a day adds, `active_people`, `cpu`, `memory`, `disk` for what stands that day. Another word is kept, and no figure is made of it before it was agreed on.

## By file, until it answers

In "Files" there is a template for each: "Orders of a shop", "Parcels of a delivery company", "Cash on delivery paid out by a carrier", "Subscribers and their plans", "Invoice of a cloud or software provider". The columns stand for the same fields as above, the names of the columns may be the system's own, and a person confirms what each one means. A file brought twice changes nothing.

## A platform with subscribers: `own_platform` `v1`

`GET /premier/v1/platform`

```json
{
 "platform": {
  "id": "main",
  "name": "Invented platform",
  "currency": "USD",
  "zone": "Asia/Kuwait"
 }
}
```

`GET /premier/v1/platform/plans?cursor=&limit=`

```json
{
 "plans": [
  {
   "id": "pro",
   "name": "Pro",
   "project": "web",
   "price": "19.00",
   "currency": "USD",
   "every": "month",
   "every_count": 1,
   "state": "on"
  }
 ],
 "more": true,
 "next": "p-2"
}
```

`GET /premier/v1/platform/subscriptions?since=&cursor=&limit=`

```json
{
 "subscriptions": [
  {
   "id": "s-501",
   "changed_at": "2026-12-22T18:05:00Z",
   "customer": "member-7001",
   "plan": "pro",
   "project": "web",
   "state": "active",
   "started_at": "2026-11-22T09:00:00+03:00",
   "trial_ends_at": null,
   "from": "2026-12-22T09:00:00+03:00",
   "to": "2027-01-22T09:00:00+03:00",
   "ends_at": null,
   "ended_at": null,
   "end_reason": null,
   "seats": 3,
   "price": "57.00",
   "currency": "USD",
   "every": "month",
   "every_count": 1,
   "reduction": "7.00",
   "is_tax_inside": false
  },
  {
   "id": "s-502",
   "changed_at": "2026-12-21T08:00:00Z",
   "customer": "member-7002",
   "plan": "pro",
   "project": "web",
   "state": "ended",
   "started_at": "2026-10-01T09:00:00+03:00",
   "ended_at": "2026-12-21T11:00:00+03:00",
   "end_reason": "too_expensive",
   "seats": 1,
   "price": "19.00",
   "currency": "USD",
   "every": "month",
   "every_count": 1
  }
 ],
 "more": false,
 "next": null
}
```

`GET /premier/v1/platform/bills?since=&cursor=&limit=`

```json
{
 "bills": [
  {
   "id": "b-901",
   "changed_at": "2026-12-22T18:06:00Z",
   "subscription": "s-501",
   "customer": "member-7001",
   "number": "INV-901",
   "state": "paid",
   "issued_at": "2026-12-22T09:00:00+03:00",
   "due_on": "2026-12-29",
   "paid_at": "2026-12-22T09:01:00+03:00",
   "total": "50.00",
   "tax": "0.00",
   "paid": "50.00",
   "credit": null,
   "currency": "USD",
   "from_day": "2026-12-22",
   "to_day": "2027-01-21"
  }
 ],
 "more": false,
 "next": null
}
```

`GET /premier/v1/platform/usage?from=&to=&cursor=&limit=`

```json
{
 "usage": [
  {
   "day": "2026-12-22",
   "project": "web",
   "measure": "documents",
   "value": "1240",
   "unit": "count",
   "limit": "5000",
   "plan": null
  }
 ],
 "more": false,
 "next": null
}
```

`GET /premier/v1/platform/checks?from=&to=&cursor=&limit=`

```json
{
 "checks": [
  {
   "day": "2026-12-22",
   "service": "web",
   "name": "Web",
   "project": "web",
   "watched_seconds": 86400,
   "up_seconds": 86100,
   "down_seconds": 300,
   "checks": 1440,
   "failed": 5,
   "p50_ms": 120,
   "p95_ms": 480,
   "errors": 17,
   "calls": 90210
  }
 ],
 "more": false,
 "next": null
}
```

`GET /premier/v1/platform/incidents?since=&cursor=&limit=`

```json
{
 "incidents": [
  {
   "id": "i-31",
   "changed_at": "2026-12-22T14:10:00Z",
   "service": "web",
   "project": "web",
   "kind": "outage",
   "severity": "high",
   "state": "closed",
   "opened_at": "2026-12-22T17:00:00+03:00",
   "closed_at": "2026-12-22T17:05:00+03:00",
   "count": 1,
   "code": "E503"
  }
 ],
 "more": false,
 "next": null
}
```

States of a subscription: `trial`, `active`, `overdue`, `paused`, `ending`, `ended`. States of a bill: `draft`, `open`, `paid`, `written_off`, `void`. Kinds of an incident: `outage`, `errors`, `slow`, `security`, `dependency`. A word that is none of these is kept as "unknown" and shown for a person to name.

## How it is tried

1. In "Connectors of your own", begin with the contract and put an example answer of the system in: the first rows are shown as they would be taken in, with what would be refused and why. Nothing of the example is kept, and one with something like a real key is refused.
2. Approve the server, then ask the system once.
3. Hand the version in. Somebody else approves it. Only then can an account be connected, and it is called "verified" only after a real answer was read.

---

<a id="العربية"></a>

<div dir="rtl">

# عقد الأنظمة الخاصة بالشركة

لمن يتولى نظامًا من أنظمة الشركة نريد أن تقرأه بريمير داش: متجر، أو نظام توصيل، أو منصة لها مشتركون. المنصة تسأل والنظام يجيب. لا يُكتب فيه شيء أبدًا، ولا يُطلب منه إلا ما هو مذكور هنا. وحتى يجيب النظام يبقى في القائمة «مسجَّلًا» وتُستورد البيانات نفسها ملفًا.

## لكل نظام عقده

| النظام | العقد | الإصدار | ما يقدّمه | مثال لكل إجابة |
| --- | --- | --- | --- | --- |
| متجر سوريا (`store_syria`) أو أي متجر | `own_shop` | `v1` | الطلبات وأسطرها، والمرتجعات، والمنتجات بأسعارها | [OWN_SHOP.md](data/OWN_SHOP.md) |
| توصيل سوريا (`delivery_syria`) أو أي نظام توصيل | `own_logistics` | `v1` | الشحنات، والنقد المحصَّل وتسوياته | [OWN_SUPPLY.md](data/OWN_SUPPLY.md) |
| لينوميا (`lynomia`) أو أي منصة لها مشتركون | `own_platform` | `v1` | الخطط، والاشتراكات، والفواتير، والاستخدام، وفحوص الخدمات، والحوادث | في القسم الإنجليزي أعلاه |

كل عقد ملف بيانات في `backend/resources/connect/`. إن كان النظام يجيب بشكل آخر فلا حاجة إلى تغييره: يبدأ البناء في «موصلاتك الخاصة» من العقد، ثم يُكتب كل سؤال وكل حقل كما هو في النظام.

## القواعد

1. السؤال بطريقة `GET` عبر https من جذر الخادم، على المنفذ المعتاد وبشهادة صالحة. يُدخل اسمَ الخادم شخص ويعتمده شخص آخر. لا يُسأل خادم داخل شبكة خاصة.
2. ‏`Authorization: Bearer <مفتاح القراءة>`: ‏32 رمزًا عشوائيًا على الأقل، يُنشأ لبريمير داش وحدها، ولا يصلح إلا لهذه الأسئلة، ويمكن سحبه. المفتاح الخاطئ يُجاب عنه بـ 401. يُدخل المفتاح في المنصة ولا يُرسل بالبريد ولا يُكتب في صفحة.
3. الإجابة JSON. المبلغ نص بنقطة عشرية (`"12.500"`) وبجانبه عملته. اللحظة بصيغة ISO 8601 مع منطقتها، واليوم `YYYY-MM-DD`. رقم السجل لا يتغيّر ولا يُعطى مرتين.
4. ما لا يُعرف يكون `null` أو يُترك، ولا يكون `0` ولا `"-"` ولا تخمينًا.
5. القوائم صفحات: `limit` أقصى عدد، و`cursor` هو ما أعطته الإجابة السابقة في `next`، و`more` يبيّن وجود صفحة أخرى. الترتيب حسب `changed_at` ثم `id`.
6. ‏`since` يطلب كل ما تغيّر منذ تلك اللحظة، ومنه المنتهي والملغى. و`from` و`to` يومان مشمولان. ما حُذف يبقى ظاهرًا بحالته.
7. عند السرعة الزائدة: 429 مع `Retry-After` بالثواني. وعند أي خطأ آخر: 400 أو أعلى مع كلمة من الكلمات المذكورة في القسم الإنجليزي.
8. لا اسم شخص ولا عنوانه ولا هاتفه ولا بريده. العميل أو المشترك رقم لديكم، ويُحوَّل هنا إلى علامة قبل حفظه.
9. تجوز إضافة حقل جديد في أي وقت. أما الحقل الذي يتغيّر معناه أو يُزال فيحتاج إلى إصدار جديد (`/premier/v2/`)، ويجيب الإصداران معًا 90 يومًا.
10. ‏`measure` في `usage` كلمة تُعدّ هنا: ‏`documents` و`calls` و`failed_calls` و`images` و`installs` و`removals` لما يضيفه اليوم، و`active_people` و`cpu` و`memory` و`disk` لما هو قائم في اليوم. الكلمة الأخرى تُحفظ، ولا يُحسب منها رقم قبل الاتفاق عليها.

## بالملفات حتى يجيب النظام

في «الملفات» قالب لكل نوع: «طلبات متجر»، وشحنات شركة التوصيل، والدفع عند الاستلام الذي سلّمه الناقل، والمشتركون وخططهم، وفاتورة مزوّد سحابي. الأعمدة هي الحقول نفسها، ويجوز أن تبقى أسماؤها كما هي في النظام، ويؤكد شخص معنى كل عمود. والملف الذي يُستورد مرتين لا يغيّر شيئًا.

## كيف يُجرَّب

1. في «موصلاتك الخاصة» ابدأ من العقد وضع مثالًا لإجابة النظام: تظهر السجلات الأولى كما ستُؤخذ، وما سيُرفض وسببه. لا يُحفظ شيء من المثال، ويُرفض المثال الذي فيه ما يشبه مفتاحًا حقيقيًا.
2. اعتمدوا الخادم، ثم اسأل النظام مرة واحدة.
3. سلّم النسخة ليعتمدها شخص آخر. عندها فقط يمكن ربط حساب، ولا يوصف بأنه «متحقَّق منه» إلا بعد قراءة إجابة حقيقية.

</div>
