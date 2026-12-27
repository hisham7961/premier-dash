# Connectors written here (`builder`)

For a system nobody has a ready connector for. What is written here is a manifest like every other: the same words (`MANIFEST.md`), the same check, the same reader, the same gate. Nothing of it is code.

| What | Tables |
|---|---|
| A version of a connector that was handed in: its words, what it was tried on, who wrote it and why, who decided and when, whether other companies may read by it. Its words never change once they are written; the database holds that itself | `connect_manifests` |
| A connector while it is being written: its words so far, proposed lines with what each rests on and the answer of a person, addresses of pages that were read, what was left out, examples it was tried on (only counts and a digest) | `connect_proposals` |

## The way of a version

1. **Begun** by hand, with a contract for a system of one's own, or from a version that is there (`Connect\Build\Builder::begin`, `goOnFrom`).
2. **Written** in ten steps (`Steps`): system, server, signing in, account, questions, pages, fields, changes, rhythm, messages. Each word a step does not know is refused.
3. **Proposed lines** come from a description (`FromOpenApi`, versions 2 and 3, JSON or a plain part of YAML), from pages (`FromPages`, read by the worker of the public web with no credential) and from an example (`Mappings`). None counts before a person says yes. A model may propose through `Ports\ProposesFromPages`; nobody binds it yet, and what it says has to stand in the page word for word.
4. **Tried** on an example (nobody is asked) or by one question to an approved server (the right is typed for it and forgotten). Whatever a try writes is rolled back. An example with something like a real key is refused.
5. **Handed in** as a version, and approved by somebody else in the one approval center (`enterprise.connector.approve`). The approval is for these very words: another digest is no approval.
6. **In force**, and offered for accounts of the company; for other companies once somebody who administers the center shares it. One step back is a yes with a password; stopping it ends the reading of every account that runs on it.

## What a change of reading does

`WouldChange` reads what is here already in the new way and says how many records, which fields and months, and which amounts would differ. It changes nothing. After approval, old records are read again only by the replay of `runs`, on a person's word. A mapping with money, days, persons, keys or states always needs a yes, whoever proposed it.

## What is left to a file of ours

The steps know every word of `MANIFEST.md` but these, which stand for code or for the hand of an engineer: `retired`, `shape` (also in `parts`), `report`, `format` and `bare`. A version that goes on from a contract keeps none of them. Signing in by exchange (`client`, `refresh`) can be written but not asked in a preview, because the exchange belongs to the gate of an account.

## Systems of one's own

`docs/v7/OWN_SYSTEMS_CONTRACT.md` holds the contracts in both languages: `own_shop`, `own_logistics`, `own_platform` and the others. Lynomia, Store Syria and Delivery Syria stay *catalogued* until something of them answers. By file they bring orders (`shop_orders`, a kind of table that came with this piece), stock, parcels, payouts, subscriptions and costs.

## Bounds

6 MB and 5,000 questions of one description, 2 MB of an example, 8 pages at once, 600 proposed lines, 40 connectors being written for a company, 20,000 records compared. A description is read as data: a server inside a network, a redirect, a question that writes and a line with a key are left out and counted.
