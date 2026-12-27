# Marketing of one's own

For whoever looks after an affiliate programme, a sender of e-mails or messages, a tracker or any other marketing that has no connector of its own. The platform asks; the system answers. Nothing is ever written to it. The manifest is `backend/resources/connect/own_marketing.php`.

**Totals only.** There is no place for a name, an address, a number or a code of a person: not of those who received something, not of those who bought, not of partners. Whatever else an answer holds is not taken.

## Rules for all questions

- `GET` under `https://<the server>/premier/v1/`, at the root of the server, on the usual port, with a certificate that is valid. A person here enters the name of the server, a second one approves it.
- `Authorization: Bearer <reading key>`: at least 32 random signs, good for these questions and for nothing else, and able to be taken back. A wrong key is answered with status 401.
- An answer about days is all there is of these days, over all its pages. The last 29 days are asked for again each time, and a row that is not named any more is taken away here too.
- The answer is JSON. An amount is text with a point (`"9.500"`). A day is `2026-12-22`, in the zone told by the first question. What is not known is `null` or left out, never `0` or a guess.
- Lists come in pages: `limit` is how many at most, `cursor` is what the last answer gave as `next`; `more` says whether there is another page.
- `from` and `to` are days, both included. The last 29 days are asked again each time, because figures of marketing change after the day.
- Too many questions: status 429 with `Retry-After` in seconds. Any other trouble: a status of 400 or above and `{"error": "key" | "not_allowed" | "slower" | "question" | "later"}`.

## `GET /premier/v1/marketing`

```json
{
 "marketing": {
  "id": "programmes",
  "name": "Invented programmes",
  "currency": "KWD",
  "zone": "Asia/Kuwait"
 }
}
```

## `GET /premier/v1/marketing/campaigns?cursor=&limit=`

All there are, each time. `kind`: `search`, `social`, `shopping`, `app`, `display`, `video`, `email`, `affiliate`, `other`. `state`: `on`, `paused`, `ended`, `draft`. An `id` never changes and is never given twice.

```json
{
 "campaigns": [
  {
   "id": "aff-1",
   "name": "شركاء البيع",
   "kind": "affiliate",
   "state": "on",
   "starts_on": "2026-01-01"
  },
  {
   "id": "mail-7",
   "name": "Letter of December",
   "kind": "email",
   "state": "ended",
   "starts_on": "2026-12-20",
   "ends_on": "2026-12-20",
   "currency": "KWD",
   "budget": "40.000"
  }
 ],
 "more": false,
 "next": null
}
```

## `GET /premier/v1/marketing/days?from=&to=&cursor=&limit=`

One row for each day and campaign. `spend` is what the day cost (for affiliates the commission, less what was taken back; for e-mails what sending cost), `shown` how many were delivered, `clicks` how many clicks. `is_final` says that this day will not change any more. `brought` is what the system counts as its doing: `action` is `purchase`, `lead`, `cart`, `checkout`, `install`, `signup` or `other`, each at most once; `window` says after how many days it still counts (`30d_click`). `value` is in the currency of its day. It is shown beside what the shop sold and never added to it.

```json
{
 "days": [
  {
   "day": "2026-12-22",
   "campaign": "aff-1",
   "currency": "KWD",
   "spend": "9.500",
   "shown": null,
   "clicks": 310,
   "is_final": false,
   "brought": [
    {
     "action": "purchase",
     "window": "30d_click",
     "number": "6",
     "value": "95.000"
    }
   ]
  },
  {
   "day": "2026-12-20",
   "campaign": "mail-7",
   "currency": "KWD",
   "spend": "0.000",
   "shown": 4200,
   "clicks": 88,
   "is_final": true,
   "brought": [
    {
     "action": "purchase",
     "number": "2",
     "value": "21.500"
    },
    {
     "action": "signup",
     "number": "1"
    }
   ]
  }
 ],
 "more": false,
 "next": null
}
```

## `GET /premier/v1/marketing/visits?from=&to=&cursor=&limit=`

Visits to the site by day and where they came from. A system that does not count them answers with an empty list.

```json
{
 "visits": [
  {
   "day": "2026-12-22",
   "came_from": "partner",
   "medium": "affiliate",
   "campaign": "aff-1",
   "visits": 300,
   "people": 280,
   "purchases": 6,
   "value": "95.000",
   "currency": "KWD"
  }
 ],
 "more": false,
 "next": null
}
```

## No interface at all

A table is enough: the kinds "Report of an ad account or programme, by day" and "Report of visits to the site, by day" are read from CSV and Excel, with a template to fill in, on the page where files are brought in.
