# Privacy policy

**Premier Dashboard** · last updated 25 December 2026

Premier Dashboard is a private management tool. It is not a public service: there is no
sign-up, no trial, and no way to create an account. Every account is created by the
operator of the installation for a named person who already works with the businesses the
app reports on.

This document describes what the app holds, where it holds it, and who can reach it. It
covers the web dashboard and the iOS and Android apps, which are three ways into the same
installation.

## Who runs this installation

Premier Dashboard is self-hosted. The organisation that installed it is responsible for
the data in it and is the point of contact for any question about that data.

> **Operator:** _to be completed by the organisation running this installation_
>
> **Contact:** _to be completed by the organisation running this installation_

The authors of the software do not host it, do not operate it, and receive no data from
it.

## Where the data comes from

Almost everything the app shows is read from the operator's own Odoo system: customers,
suppliers, products, orders, invoices, payments, deliveries and stock. The app reads this
data; it never writes back to Odoo and never changes a business record there.

A copy of what has been read is kept in the installation's own database so the app stays
usable and fast between synchronisations. That copy lives on the operator's
infrastructure.

Beside it stands what people of the operator write and file in the app itself: legal papers,
plans, decisions and notes. And, where the operator uses this, what was read on public pages
of the web: official texts of the law, and pages of businesses and markets the operator
follows. The installation asks for such a page under its own name. It has no account on any
site, posts nothing, and does not go past a sign-in, a payment wall or a test for visitors.
It does not look for people. What the public writes about the operator's businesses, such as
reviews, is kept in sums only, without who wrote it.

## What the app holds about the people who use it

For each account: a name, an email address, a hashed password, the companies and
permissions granted to that account, the two-factor secret when two-factor authentication
is enabled, and a record of signing in and out.

For each device signed in: a token identifying that session, the device's own identifier,
its platform and app version, and — when push notifications are switched on — the
notification token the operating system issues for it.

An audit record of administrative actions: who changed a user, a role, a connection
setting or an export, and when.

## What the mobile apps keep on the device

* The session token and the device identifier, in the iOS Keychain or in Android's
  encrypted preferences. Neither is readable by other apps.
* The address of the installation the app connects to, the chosen language, and the chosen
  light or dark appearance, in ordinary app preferences.
* Report files you export, in the app's own temporary storage, until you remove them or the
  operating system reclaims the space.
* A spoken question, while it is being recorded, as a single file in the app's own temporary
  storage. It is sent for transcription and deleted immediately afterwards, whether that
  succeeded or failed; a recording you cancel is deleted without being sent anywhere.

If your device supports Face ID, Touch ID or a fingerprint, the app can ask for it before
unlocking. That check happens inside the operating system. The app is told only whether it
succeeded; it never sees or stores a biometric.

Signing out deletes the token and the device identifier from the device.

## Notifications

A push notification says that something happened — a sync finished, a figure crossed a
threshold you configured. It does not carry amounts, customer names or any other business
detail. Those are shown only inside the app, after you have authenticated.

## The AI assistant

The app can answer questions about the business in ordinary language, in writing or spoken.
This part arrives switched off, and what it does depends on whether the operator has switched
it on.

**While it is off.** There is nothing to ask, no question leaves the installation, and the
microphone is never opened. The rest of this document is then the whole picture.

**Once the operator switches it on.** Answering a question means sending it to a language
model, and that model is the one part of this app that need not be the operator's own system.
Requests leave through a gateway the operator runs themselves; the provider's key lives in
that gateway and the app itself never holds one. What a model receives is the question you
asked, the earlier questions and answers in the same conversation, the figures from the
operator's data that are needed to answer it, the text read out of any file you attached,
and — if you asked by speaking rather than by typing — the recording itself.

What a provider does with a request after it arrives is governed by that provider's own terms,
not by this document. The operator chooses the provider and is the person to ask about it. A
model running on the operator's own hardware is a supported choice too, and nothing leaves
their systems in that case.

**Names are replaced before a request leaves.** In the default setting, which the app calls
protected mode, a provider that is not on the operator's own hardware receives the operator's
own figures and nothing more. Customers, suppliers, products and people are replaced by
references — `[[C1]]`, `[[S2]]` — and the list of what each reference stands for stays in the
installation's database and is never part of a request. "Which customer owes the most" leaves
as a question about `[[C1]]` and `[[C2]]` and comes back to you as a real name, because the
installation holds the mapping and the model does not.

Under that same default, a file you attach and a question you speak are not sent to such a
provider at all. Neither can be rewritten into references — nothing here knows which words in
a document are names, and nothing can rewrite a recording — so the request is refused rather
than answered by something approved for less. That is also why the microphone is not offered
at all unless the operator has approved a model that may hear a recording.

**What that does not cover.** Replacing names is not anonymity: "`[[C1]]` owes 412,000" still
says what the business is owed. A telephone number or an email address written into the free
text of a record is not a name, and nothing strips it out of a request before it leaves. And
the operator can switch protected mode off and approve a provider for named records, or for
personal details, instead. Every provider starts approved for nothing until the operator
raises it, and that choice is theirs; the contact above is the place to ask what it is set to.

**The two advisers.** For legal matters and for strategy the app has an adviser that can also
work without being asked. Each does only what a mandate names that the operator approved, and
where it uses a model, the same rules hold for what is sent.

## What the app does not do

* It contains no advertising, and no advertising identifier is read or sent.
* It contains no analytics, tracking or attribution software. Nothing about your use of
  the app is sent to the authors or to any third party.
* It does not read your contacts, your photos, your location or your calendar.
* It opens the microphone only while you are recording a question yourself, and only where the
  assistant above is switched on and the operator has approved a model that may hear one. It
  does not listen at any other time, there is no wake word, and the recording indicator moves
  while it is listening so you can tell at a glance.
* It does not sell or rent data, and it shares none of it for anybody else's purposes. What
  leaves the installation at all is listed in the next section. With the assistant switched on,
  what reaches a model provider is what the section above describes, and nothing beyond it.
* It does not profile you or make automated decisions about you.

## Where data goes

Nowhere outside the operator's own systems, with these exceptions:

1. **Notifications.** If the operator enables push, the text described above passes through
   Apple's and Google's notification services, because that is the only way a notification
   reaches a phone. If the operator enables e-mail, the same text goes to your address through
   the mail service they chose.
2. **Sharing an export.** When you share a report you have generated, the file goes to
   whichever app you pick in the share sheet. What happens to it then is governed by that
   app.
3. **A question to the AI assistant**, if the operator has switched it on and the model
   answering is not running on their own hardware. What is sent, and what is replaced by a
   reference first, is described above. With the assistant off, or with the model on the
   operator's own machine, this exception does not arise.
4. **Public pages**, where the operator has them read. A site sees a request from the
   installation, as from any visitor, and not who asked or why. A search service is asked only
   where the operator entered a key for it and approved a budget. It receives the words that are
   searched for: common words, a place, and names the operator marked as public. No customer,
   no figure and nothing about you is among them.
5. **A filing handed to an authority's own system**, where the operator has set up that
   connection. Each sending is approved and confirmed by a person.
6. **Signing in through another provider**, where the operator allows it and you choose it.
   That provider then knows that you signed in here.

The first is the operator's setting, and so is whether the last three exist at all. The second
and the third happen when somebody asks for them, or within the mandate of an adviser.

## How long data is kept

Business data mirrored from Odoo is kept for as long as the installation is running, and
is replaced by each synchronisation. What people file and decide in the app stays, and a
correction stands beside it. The words of a public page are dropped after a time the operator
sets, 180 days as delivered; the fact that was taken from it stays, with its day and its
address. Audit records and sign-in history are kept so the
operator can answer questions about who did what. Session tokens expire on their own and
are deleted when you sign out. The operator can delete any account and its records at any
time.

For the AI assistant, four different answers:

* **Conversations.** Your questions and the answers to them are kept in the installation's
  own database until you delete the conversation, or until the time is over that the operator
  has set for all of them. As delivered none is set, and the contact above can tell you. The
  list of what each reference stood for is kept with them, so that an old answer can still be
  read back with real names in it. What an open meeting or decision rests on stays as long as
  that is open.
* **Recordings.** Not kept. The audio is streamed from the request's own temporary file to
  the gateway and is never written to a disk of the installation's; on the handset the file
  is deleted as soon as the transcription returns.
* **Files you attach.** Kept on the installation's private storage, reachable only through a
  download that checks it is yours, until you remove the file or delete the conversation it
  belongs to — either of which deletes the stored bytes. Where a time is set for conversations,
  a file goes with its conversation. It has no end of its own.
* **The record of a request.** Which model answered, what it cost and what it was for. Not
  its contents.

## Security

Connections use HTTPS. Passwords are stored hashed, never in a form that can be read back.
Two-factor authentication is available and can be required. Access is restricted per
company and per permission, so an account sees only the companies it has been granted.
Administrative changes require the password to be confirmed again shortly beforehand.

No system is beyond compromise. If the operator discovers a breach affecting personal
data, they are responsible for notifying the people affected and any authority that
requires it.

## Your rights

Because every account belongs to a person the operator already knows, requests about data
go to the operator directly, using the contact above. They can show you what is held about
you, correct it, or delete your account.

## Children

The app is a business tool and is not directed at children. No account is created for
anyone under 18.

## Changes to this policy

The current version of this document is published by each installation at `/legal/privacy`
and the date at the top is the date it last changed. The history of the document is in the
project's source repository.

---

[العربية](/legal/privacy?lang=ar)
