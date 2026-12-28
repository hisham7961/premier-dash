# A shop of one's own

For whoever looks after a shop, a till or a system that has no connector of its own. The platform asks; the shop answers. Nothing is ever written to it. The manifest is `backend/resources/connect/own_shop.php`, and it is the worked example of what the builder writes: data alone, checked by `ManifestCheck`, read by the one reader. The answers below are the very files the tests read (`backend/tests/Fixtures/connect/own_shop/`), and `WhatAStoreSaysTest` holds this page to them.

## Rules for all questions

- `GET` under `https://<the shop's server>/premier/v1/`, at the root of the server, on the usual port, with a certificate that is valid. A person here enters the name of the server, a second one approves it.
- `Authorization: Bearer <reading key>`. The shop makes the key: at least 32 random signs, good for these questions and for nothing else, and able to be taken back. A wrong key is answered with status 401.
- The answer is JSON. An amount is text with a point (`"12.250"`), as many places as its currency has. A moment is ISO 8601 with its zone. A number of an order, a line or a product never changes and is never given twice.
- What is not known is `null` or left out, never `0`, `"-"` or a guess: it is then shown as not told.
- Lists come in pages: `limit` is how many at most, `cursor` is what the last answer gave as `next`. `more` says whether there is another page. Order them by `changed_at`, then by `id`, or a row that changes in between is missed.
- `since` (ISO 8601) asks for all that changed at or after it, cancelled ones too. A row that is taken away stays, as `cancelled` or `ended`.
- Too many questions: status 429 with `Retry-After` in seconds. Any other trouble: a status of 400 or above and `{"error": "key" | "not_allowed" | "slower" | "question" | "later"}`. An error under status 200 with that word is understood too; a page of HTML never is.

## `GET /premier/v1/shop`

```json
{
 "shop": {
  "id": "main",
  "name": "Invented shop",
  "currency": "KWD",
  "zone": "Asia/Kuwait",
  "is_tax_inside": false
 }
}
```

`currency` is that of the prices, `zone` a name of the IANA list, `is_tax_inside` whether prices are shown with tax.

## `GET /premier/v1/orders?since=&cursor=&limit=`

`GET /premier/v1/orders/<id>` answers one of them as `{"order": {…}}`.

```json
{
 "orders": [
  {
   "id": "9001",
   "number": "A-9001",
   "changed_at": "2026-12-22T18:05:00Z",
   "placed_at": "2026-12-21T00:30:00+03:00",
   "state": "delivered",
   "payment_state": "paid",
   "pay_way": "card",
   "currency": "KWD",
   "goods": "12.500",
   "reduction": "1.250",
   "shipping": "1.000",
   "other_charges": "0.000",
   "tax": "0.000",
   "total": "12.250",
   "is_tax_inside": false,
   "coupon": "WINTER",
   "channel": "web",
   "country": "KW",
   "city": "Kuwait",
   "customer": "buyer@invented-shop.example",
   "is_test": false,
   "shipped_at": "2026-12-21T08:00:00Z",
   "delivered_at": "2026-12-22T18:05:00Z",
   "cancel_reason": null,
   "lines": [
    {
     "id": "1",
     "product": "77",
     "variant": "77-R",
     "sku": "ABC-RED",
     "barcode": null,
     "name": "Invented ABC",
     "quantity": 2,
     "returned": 0,
     "price": "6.250",
     "reduction": "1.250",
     "tax": "0.000",
     "total": "11.250",
     "is_gift": false
    }
   ]
  }
 ],
 "more": true,
 "next": "9001"
}
```

- `total` = `goods` − `reduction` + `shipping` + `other_charges`, and + `tax` where `is_tax_inside` is false. `goods` is what the lines cost before any reduction, `reduction` is written as a positive amount.
- `state` is where the order is: `placed` `confirmed` `processing` `shipped` `delivered` `completed` `cancelled` `returned` `failed`. It never says whether it is paid: that is `payment_state`: `unpaid` `authorised` `paid` `partly_paid` `refunded` `partly_refunded` `failed`.
- `pay_way`: `card` `cod` `bank` `wallet` `later` `other`. `cod` is paid at the door, `later` in parts to a company that pays the shop.
- `currency` is the one the customer pays in, also where another was shown.
- `cancel_reason`: `customer` `no_stock` `no_payment` `address` `other`. A word and never a sentence: what somebody typed about a customer is not wanted, and comes in as `other`.
- `is_test` marks orders that are none. `customer` is an e-mail address or a number of the shop's own: only a digest of it is kept here, and names, streets and telephone numbers are not wanted.
- An order that is changed after it was placed is given again as it now is, with all its lines.

## `GET /premier/v1/returns?since=&cursor=&limit=`

`kind`: `return` `refund` `cancellation` `exchange`. `stage`: `asked` `approved` `received` `refunded` `refused`. `amount` is what the customer gets back in all. `reason` is one of `size` `damaged` `wrong` `not_as_described` `late` `changed_mind` `other`, and any other text is taken as `other`.

```json
{
 "returns": [
  {
   "id": "r-1",
   "changed_at": "2026-12-22T20:00:00Z",
   "order": "9001",
   "kind": "refund",
   "stage": "refunded",
   "reason": "size",
   "currency": "KWD",
   "amount": "5.625",
   "shipping_back": "0.000",
   "fee": "0.000",
   "made_at": "2026-12-22T20:00:00Z",
   "closed_at": "2026-12-22T20:05:00Z",
   "lines": [
    {
     "id": "1",
     "line": "1",
     "sku": "ABC-RED",
     "quantity": 1,
     "amount": "5.625"
    }
   ]
  }
 ],
 "more": false,
 "next": null
}
```

## `GET /premier/v1/listings?cursor=&limit=`

One row for each thing that can be bought, a size or a colour being one. `state`: `live` `draft` `hidden` `ended`.

```json
{
 "listings": [
  {
   "id": "77-R",
   "product": "77",
   "variant": "77-R",
   "sku": "ABC-RED",
   "barcode": null,
   "name": "Invented ABC",
   "brand": "Invented",
   "category": "Cups",
   "state": "live",
   "price": "6.250",
   "was_price": "7.000",
   "currency": "KWD",
   "stock": 14
  }
 ],
 "more": false,
 "next": null
}
```

## Messages, where the shop can send them

`POST` to the address shown at the connection, with the body `{"id": "9001"}` and the headers `X-Shop-Topic` (`order.changed`; returns are asked for by the clock), `X-Shop-Message` (a number of its own for each), `X-Shop-Moment` (seconds since 1970) and `X-Shop-Signature`: HMAC-SHA256 in hexadecimal over the moment, a point and the body, with the secret shown there. The message only says that something changed; the order itself is asked for.
