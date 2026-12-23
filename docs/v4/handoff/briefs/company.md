# company: what a company was, owes its owners and shows

Gaps: `gaps.py --list company` (S1.7, S1.8, S11.6, S16.14, S16.15, S16.16, S16.19). Prefix `2027_03_28_`.

- **S1.7, S16.14**: what a particular said before, who changed it, why and on which paper; and the whole company as it stood on a day: owners, who may sign, capital, places, registrations. The server answers both (`/legal/entities/{id}/changes`, `as_of`); both clients get them. A page that shows an earlier day says so all the time, offers no act, and a link carries the day.
- **S16.16**: a declared dividend shows what each owner is due on the record day by the ownership recorded then, what tax is held back where an approved rule states it (else unknown, never nought), and what was paid and when. Paying is recorded and never done. The audit's check of distributions is held against the decision. Ownership that does not add up to the whole gives no split and says why.
- **S11.6**: the last day of an agreement and the day a dividend is payable in the calendar and the notices.
- **S1.8, S16.15, S16.19**: on the phone: linking and unlinking an Odoo company (look first: `add` and `acts` were at these pages), what a bank asked and was sent, who stands behind an owner that is a company.
Read what `acts` and `add` left (`$S/reports`, `docs/v4/handoff/reports`) before the phone.
- **What `acts` saw on the web** (loose ends 4 and 5), to be done as its phone pages do them: a correction of a finished step opens with what was said before, and is offered after the work is finished too; a tax registration that is over is not offered; what needs `legal.approve_actions` is offered only to who holds it; the day of filing and the English title are marked as needed; the notice about the last proof of existence (`meta.reasons`) is shown when it is asked for and when it is done.
