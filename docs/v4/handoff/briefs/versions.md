# versions: Odoo 14 to 20.1 as they really are

Gaps: `gaps.py --list versions` (P2.5, P2.7, P2.8, P2.12, P2.15, P2.16, P2.20). Prefix `2027_04_08_`.

The owner: "compatibility with different supported Odoo releases, hosting environments and editions", "Do not mark a server version as live-verified based solely on synthetic fixtures."
- **P2.5, P2.8**: where a release calls a model or a field by another name, the registry says so by release and the mapper reads either: kinds of account, batches, tax groups, moved quantities, units. What a release does not have is unknown and never stored as nought, and does not hold the account's first reading open for good. Odoo's published source is the witness: the facts were read from its branches 14.0 to 20.0 and saas-20.1 on 23 December 2026 (see the gap); read again what you rely on, and send nothing about this project or its owner to anybody.
- **P2.7**: the version is asked where a server says it without signing in, through the host guard like every request, and `saas~20.1` is understood. What the owner typed stays what the owner typed.
- **P2.12, P2.16**: asking the server which protocol it speaks finds the two older ones where a login is given, the page has the field, and says for each protocol what it answered; `has_access` over the older protocols carries what Odoo expects.
- **P2.15**: a key without an end date where the release has none, and the hint of the release in question. **P2.20**: a port besides 443 can be allowed with its host on the page, by who may allow hosts, with the same refusals for private addresses.
Then the compatibility table of the documents says for each release: what is asked under which name, by which protocol, tried on fixtures or on a live server. No live server was tried here, and it says so. `accounts` works beside you on health, alerts and freshness.
