# Carriers, fulfilment and supplies

Four carriers, the stores of Amazon, three contracts for systems of one's own, and three kinds of file. Each connector is a manifest in `backend/resources/connect/`, with invented answers in `backend/tests/Fixtures/connect/` and a proof beside it; no provider was ever asked. All of them only read: no label, no booking, no pickup.

| Provider | Parcels with events | Stock | Supplies | Freights | Cash paid out |
|---|---|---|---|---|---|
| FedEx | 30 numbers in one question | - | - | - | - |
| DHL (Unified) | one number each, 250 a day | - | - | - | - |
| UPS | one number each; amount at the door | - | - | - | - |
| LogesTechs | one number each, states only | - | - | - | - |
| Amazon (`amazon_seller`) | - | each day, by product and condition | - | - | with its payouts |
| `own_logistics` | yes, with cash and charged weight | - | - | - | by parcel |
| `own_warehouse` | - | each day, by place and lot | - | with lines and costs | - |
| `supplier_portal` | - | - | with lines | with lines and costs | - |
| By file | `carrier_parcels` | `stock_count` | `purchase_orders` | `landed_costs` | `cod_statement` |

M5AZN, Torod, Aramex, SMSA and the stores of noon stand in the catalogue as `blocked`, each with whom to ask for what and which file to bring until then.

## Asked by the number

A carrier hands out nothing by itself. It is asked about the parcels the company knows from its shops, its own systems and its files: those that are open, and those that came to their end within three days, because a word may be taken back. Older ones are never asked about again. A parcel that bears the name of another carrier is not told to this one. Only UPS has numbers whose form proves whose they are, so only there the number an order names is enough. The word for it is `by.kind` = `numbers` in [MANIFEST.md](MANIFEST.md).

Without a number nobody is asked, and the reading says so. What a carrier does not know is counted and said. That is another thing than a key that is turned down, which ends the reading, and than a number the carrier could not answer for, which is laid aside with its reason.

## What each says in its own way

- **Delivered is not always delivered.** What was handed over after it was sent back is `returned` and has no `delivered_at` (FedEx, LogesTechs). LogesTechs has a word that names the receiver, `DELIVERED_TO_RECIPIENT`: after a refused try it means delivered. `COMPLETED` and `RESOLVED_FAILURE` leave an end as it was. DHL and UPS have no word for the way back that can be read: what was handed over in the country it came from, and was to go to another, is `unknown`. Inside one country they do not tell the two apart.
- **A code nobody describes is `unknown`** and not in transit. For UPS that is every code but "out for delivery" and "delivered": its list stands behind a sign-in.
- **A failure is a failed try** at FedEx and LogesTechs. At DHL it is every reason, customs among them, so no tries are counted. FedEx counts besides by itself and does not say whether the last try is among them: the larger count holds, and where that leaves open whether it was the first try, the tries are unknown.
- **The hour of the place.** Some answers of DHL carry no zone. They are read by the one clock of the country they name; where a country has several, the event is left out, because its hour is not known.
- **Weight** is what the parcel weighs, in grams, from kilograms or pounds. What is charged stands on the invoice and comes from no carrier here. A weight of nought is one nobody took.
- **Cash.** `cod_amount` is what is to be taken, `cod_collected_at` when it was taken, `cod_payout_key` the settlement it came in. UPS tells the amount and not when. Collected and not handed over is the difference of parcels and `payout_items`, each in its own currency.
- **One number, two parcels.** FedEx and DHL give a number out twice. Neither is taken.
- **What cannot be read is not known.** A weight that is no plain number, or a day the calendar does not have, leaves its field empty, and the parcel is taken. Where the last thing that happened has no readable moment and the carrier does not tell the state by itself, the state is `unknown`.
- **Two things of one second** stand in the order of the carrier's own list, whichever end it begins at.
- **Nothing of a person.** Name, telephone, street, signature and photograph of the receiver are not read, only country, city and zone.
- **Stock is kept by day.** The day is in the key, so what lay there yesterday stays. It is the day the reading began, for all of its pages. Amazon tells neither lot nor expiry.

## What the owner does

Each `how` says it in both languages. In all of them: an app or a project for this platform alone, with tracking and nothing else. LogesTechs has no key that only reads, which its page says before the key is entered. Then parcels have to be known: through a shop, an own system or the file `carrier_parcels`.

## Pages read on 26 December 2026

FedEx: `developer.fedex.com` (Track, Authorization, limits, codes). DHL: `support-developer.dhl.com` (articles 47001197242, 47001197243, 47001248615, 47001209322, 47001224413, 47001175751) and the shape of the answer from `github.com/netresearch/dhl-sdk-api-unified-tracking`. UPS: `github.com/UPS-API/api-documentation` (Tracking, OAuthClientCredentials, UPSTrackAlert). LogesTechs: `docs.logestechs.com`. Amazon: `developer-docs.amazon.com` (getInventorySummaries, roles). Not readable: `docs.torod.co`, `aramex.com`, `m5azn.com`, the list of codes of UPS.

## What is held by tests

- Never a number of another company or another carrier, and nothing of a person: `CarriersTest::a_carrier_is_asked_only_about_his_own_parcels_that_are_open_or_only_just_over`, `CarriersTest::nothing_of_a_person_comes_out_of_a_carrier`, `WhatIsMadeOfACarriersWordsTest::two_houses_on_the_same_system_are_asked_each_about_its_own_parcels`.
- What became of a parcel, and what an answer that is none means: `WhatIsMadeOfACarriersWordsTest`.
- The page for systems of one's own shows what is read: `SuppliesOfOnesOwnTest::the_page_shows_the_answers_that_are_read_and_no_others`.
- Every manifest keeps the contract: `EveryConnectorKeepsTheContractTest`. Every question by POST only reads: `ReadingPostsTest`.
