# Parcels, stock and supplies of one's own

For whoever looks after a delivery system, a warehouse system or the portal of a supplier that has no connector of its own. The platform asks; the system answers. Nothing is ever written to it, and nothing is booked, cancelled or ordered. The rules for all questions are those of [OWN_SHOP.md](OWN_SHOP.md): `GET` under `https://<server>/premier/v1/`, the reading key as `Authorization: Bearer`, JSON, amounts as text, moments with their zone, pages by `cursor` with `more` and `next`, `since`, and the words of an error. What is not known is `null` or left out, never `0`.

There are three manifests, and each is a worked example of what the builder writes: `own_logistics`, `own_warehouse` and `supplier_portal` in `backend/resources/connect/`. The answers below are the very files the tests read, and `SuppliesOfOnesOwnTest` holds this page to them.

A system that cannot answer questions brings the same as a file: the kinds "Parcels", "Stock", "Orders to suppliers" and "Freights" are in Files, each with a template.

## The delivery system

`GET /premier/v1/carrier`

```json
{
 "carrier": {
  "id": "own-drivers",
  "name": "Invented drivers",
  "currency": "KWD",
  "zone": "Asia/Kuwait"
 }
}
```

`GET /premier/v1/parcels?since=&cursor=&limit=`, and `GET /premier/v1/parcels/<number>` for one as `{"parcel": {…}}`

```json
{
 "parcels": [
  {
   "number": "P-1001",
   "changed_at": "2026-12-22T18:05:00Z",
   "order": "9001",
   "order_number": "A-9001",
   "carrier": "own-drivers",
   "service": "next_day",
   "direction": "out",
   "state": "delivered",
   "made_at": "2026-12-21T09:00:00+03:00",
   "picked_at": "2026-12-21T17:00:00+03:00",
   "promised_on": "2026-12-22",
   "first_try_at": "2026-12-22T12:00:00+03:00",
   "delivered_at": "2026-12-22T19:30:00+03:00",
   "closed_at": "2026-12-22T19:30:00+03:00",
   "tries": 2,
   "failure": null,
   "from_country": "KW",
   "from_city": "Shuwaikh",
   "country": "KW",
   "city": "Salmiya",
   "zone": "KW-3",
   "weight_grams": 850,
   "charged_grams": 1000,
   "pieces": 1,
   "price": "1.250",
   "currency": "KWD",
   "price_parts": {
    "delivery": "1.000",
    "cash": "0.250"
   },
   "cod_amount": "12.250",
   "cod_currency": "KWD",
   "cod_collected_at": "2026-12-22T19:30:00+03:00",
   "cod_payout": "S-77",
   "return_of": null,
   "events": [
    {
     "at": "2026-12-21T17:00:00+03:00",
     "state": "picked_up",
     "code": "PICK",
     "country": "KW",
     "city": "Shuwaikh"
    },
    {
     "at": "2026-12-22T12:00:00+03:00",
     "state": "failed",
     "code": "NOHOME",
     "country": "KW",
     "city": "Salmiya"
    },
    {
     "at": "2026-12-22T19:30:00+03:00",
     "state": "delivered",
     "code": "DONE",
     "country": "KW",
     "city": "Salmiya"
    }
   ]
  }
 ],
 "more": true,
 "next": "P-1001"
}
```

- `number` is the number on the label. It is what a carrier is asked by, so write it as it stands there. One order may go in several parcels, each with the same `order`, and `order` may be left out where a parcel holds several.
- `state`: `made` `picked_up` `in_transit` `out_for_delivery` `delivered` `failed` `returning` `returned` `lost` `cancelled`. `delivered` means handed to the customer. What was handed back to you is `returned`, also where the driver presses the same button. A word that is not in this list is shown as unknown.
- `direction` is `out`, or `back` for a parcel the customer sends; `return_of` is the parcel it answers to.
- `weight_grams` is what it weighs, `charged_grams` what you are charged for. `price` is what is charged; a quote is left out.
- `cod_amount` is what is to be taken at the door, in `cod_currency`. `cod_collected_at` is when it was taken, `cod_payout` the settlement in which it was handed over. Leave each out until it has happened.
- No name, no telephone and no street of a customer: country, city and your own zone are enough.

`GET /premier/v1/payouts?since=&cursor=&limit=`

```json
{
 "payouts": [
  {
   "id": "S-77",
   "changed_at": "2026-12-23T09:00:00Z",
   "state": "paid",
   "made_on": "2026-12-23",
   "expected_on": null,
   "arrived_on": null,
   "amount": "20.750",
   "currency": "KWD",
   "covers_from": "2026-12-22",
   "covers_to": "2026-12-22",
   "reference": "S-77",
   "items": [
    {
     "parcel": "P-1001",
     "kind": "cod",
     "amount": "12.250",
     "fee": "0.250",
     "net": "12.000",
     "currency": "KWD",
     "on_day": "2026-12-22"
    },
    {
     "parcel": "P-0990",
     "kind": "cod",
     "amount": "10.000",
     "fee": "0.250",
     "net": "9.750",
     "currency": "KWD",
     "on_day": "2026-12-22"
    },
    {
     "parcel": "P-0990",
     "kind": "shipping",
     "amount": "-1.000",
     "fee": null,
     "net": "-1.000",
     "currency": "KWD",
     "on_day": "2026-12-22"
    }
   ]
  }
 ],
 "more": false,
 "next": null
}
```

- One settlement of the cash. `amount` is what is handed over, the sum of `net` of its `items`. What was collected and is not in it is missing, and is asked about.
- `kind`: `cod` `fee` `shipping` `adjustment` `tax` `other`. What is taken off is written with a minus.

## The warehouse system

`GET /premier/v1/warehouse`

```json
{
 "warehouse": {
  "id": "main",
  "name": "Invented warehouse",
  "currency": "KWD",
  "zone": "Asia/Kuwait"
 }
}
```

`GET /premier/v1/stock?cursor=&limit=`

```json
{
 "stock": [
  {
   "id": "71",
   "place": "A",
   "place_name": "Shuwaikh",
   "place_kind": "own",
   "product": "77",
   "sku": "ABC-RED",
   "barcode": "6290000000017",
   "lot": "L-9",
   "expires_on": "2027-06-30",
   "unit": "piece",
   "on_hand": "40",
   "free": "34",
   "reserved": "4",
   "damaged": "2",
   "coming": "100",
   "unit_value": "2.125",
   "currency": "KWD"
  }
 ],
 "more": true,
 "next": "71"
}
```

- What lies there now, all of it. One line for each product, place and lot, with an `id` that stays. It is kept once for each day.
- `on_hand` is everything there: `free`, `reserved` and `damaged` are parts of it, `coming` is not. `place_kind`: `own` `carrier` `marketplace` `shop` `on_the_way`.
- `expires_on` is left out where it is not known. `unit_value` is what one costs you, in `currency`.

`GET /premier/v1/freights?since=&cursor=&limit=`, asked of the warehouse system and of the supplier portal alike

```json
{
 "freights": [
  {
   "id": "F-5",
   "changed_at": "2026-12-22T09:00:00Z",
   "mode": "sea",
   "carrier": "Invented Lines",
   "origin": "Shenzhen",
   "destination": "Shuwaikh",
   "incoterm": "FOB",
   "state": "on_the_way",
   "booked_on": "2026-12-01",
   "expected_out": "2026-12-10",
   "left_on": "2026-12-12",
   "expected_in": "2027-01-18",
   "arrived_on": null,
   "cleared_on": null,
   "received_on": null,
   "weight_kg": "820",
   "volume_m3": "4.2",
   "declaration": null,
   "lines": [
    {
     "id": "1",
     "supply": "PO-77",
     "purchase_number": "PO-77",
     "sku": "ABC-RED",
     "quantity": "300",
     "received": null,
     "unit_price": "3.40",
     "currency": "USD",
     "weight_kg": "800",
     "volume_m3": "4"
    }
   ],
   "costs": [
    {
     "id": "1",
     "kind": "freight",
     "amount": "640.00",
     "currency": "USD",
     "is_recoverable": false,
     "is_in_stock_value": true,
     "by": "volume"
    },
    {
     "id": "2",
     "kind": "tax",
     "amount": "95.500",
     "currency": "KWD",
     "is_recoverable": true,
     "is_in_stock_value": false,
     "by": "value"
    }
   ]
  }
 ],
 "more": false,
 "next": null
}
```

- `mode`: `air` `sea` `road` `courier`. `state`: `planned` `on_the_way` `arrived` `cleared` `received` `cancelled`. Dates that have not come yet belong to `expected_out` and `expected_in`, never to `left_on` or `arrived_on`.
- `costs` are what was charged, each in its own currency. `by` says how it is spread over the goods: `quantity` `value` `weight` `volume` `named`. A tax you get back is `is_recoverable` and does not belong to the value of the stock.
- Of the number of the customs declaration only the last four signs are kept.

## The supplier portal

`GET /premier/v1/portal`

```json
{
 "portal": {
  "id": "invented-maker",
  "name": "Invented maker",
  "currency": "USD",
  "zone": "Asia/Shanghai"
 }
}
```

`GET /premier/v1/supplies?since=&cursor=&limit=`, and `GET /premier/v1/supplies/<id>` for one as `{"supply": {…}}`

```json
{
 "supplies": [
  {
   "id": "PO-77",
   "changed_at": "2026-12-21T09:00:00Z",
   "number": "PO-77",
   "supplier": "maker-3",
   "supplier_name": "Invented maker",
   "state": "partly_received",
   "ordered_on": "2026-11-20",
   "promised_on": "2026-12-10",
   "received_on": null,
   "currency": "USD",
   "total": "1360.00",
   "terms_days": 30,
   "lines": [
    {
     "id": "1",
     "sku": "ABC-RED",
     "name": "Invented ABC",
     "quantity": "400",
     "received": "290",
     "refused": "10",
     "unit_price": "3.40",
     "total": "1360.00"
    }
   ]
  }
 ],
 "more": true,
 "next": "PO-77"
}
```

- `state`: `asked` `ordered` `partly_received` `received` `cancelled`. `received` and `refused` stand on the line, as what was counted when it came in.
- `terms_days` is after how many days it is to be paid.
