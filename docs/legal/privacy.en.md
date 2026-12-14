# Privacy policy

**Premier Dashboard** · last updated 13 December 2026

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

If your device supports Face ID, Touch ID or a fingerprint, the app can ask for it before
unlocking. That check happens inside the operating system. The app is told only whether it
succeeded; it never sees or stores a biometric.

Signing out deletes the token and the device identifier from the device.

## Notifications

A push notification says that something happened — a sync finished, a figure crossed a
threshold you configured. It does not carry amounts, customer names or any other business
detail. Those are shown only inside the app, after you have authenticated.

## What the app does not do

* It contains no advertising, and no advertising identifier is read or sent.
* It contains no analytics, tracking or attribution software. Nothing about your use of
  the app is sent to the authors or to any third party.
* It does not read your contacts, your photos, your location, your calendar or your
  microphone.
* It does not sell, rent or share data with anyone. There is nobody to share it with: the
  installation talks to the operator's Odoo system and to nothing else.
* It does not profile you or make automated decisions about you.

## Where data goes

Nowhere outside the operator's own systems, with two exceptions, both of which you start
yourself:

1. **Push notifications.** If the operator enables them, the text described above passes
   through Apple's and Google's notification services, because that is the only way a
   notification reaches a phone.
2. **Sharing an export.** When you share a report you have generated, the file goes to
   whichever app you pick in the share sheet. What happens to it then is governed by that
   app.

## How long data is kept

Business data mirrored from Odoo is kept for as long as the installation is running, and
is replaced by each synchronisation. Audit records and sign-in history are kept so the
operator can answer questions about who did what. Session tokens expire on their own and
are deleted when you sign out. The operator can delete any account and its records at any
time.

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
