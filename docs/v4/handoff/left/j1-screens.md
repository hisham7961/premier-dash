# §28 screens: what the server already answers, for whoever builds them

Everything here is in 21b9488. Read the controller if a detail matters: `app/Http/Controllers/Api/V1/Legal/{Advisor,Engagement,AdviserPortal,DataRoom,RedactedCopy}Controller.php`,
`Outside/GuestRoomController.php`, `Auth/InvitationController.php`; what a row holds is in `app/Http/Support/{EngagementView,AdviceView,RoomView}.php`. Every refusal has `message`, `message_ar`, `problems`, `details`.
Words the clients share: "adviser" / «مستشار», engagement «تكليف», data room «غرفة بيانات», privileged «موسومة بالسرّية».

## Advisers (permission `legal.manage_advisors`; every write also asks the password again)
- GET `legal/advisors` → rows {id, name, signs_in_as, role, active, invitation, engagements[], may_sign_in[]}; meta {choices{roles, disciplines(usual_areas), areas, categories(means, means_ar)}, invitation_days, today}
- POST `legal/advisors` {name, username or email, role, locale} → 201 with `data.link`, said once and never again. The page must say so and offer to copy it. We send no mail.
- GET `legal/advisors/{advisor}` adds standings and meta.standing_note. POST `…/invitation` renews (201, a new link), `…/invitation/withdrawal` takes it back.
- POST `…/credentials` {discipline, body, body_ar, number, jurisdiction_id, valid_from, valid_until, attested_on} 201; `…/credentials/{credential}/withdrawal` {reason}. A licence is what we were shown. Never call it verified.

## Engagements `legal/entities/{entity}/engagements`
- GET → rows; meta {waiting[], choices, needs_a_second_person, today, latest_end, notes.accounts}
- POST {adviser_id or signs_in_as, discipline, purpose, from, until, areas[], opens[], copies} → 201; `data` is null and meta.waits_for_approval / approval_id say so when a second person decides.
- GET `/{engagement}` terms + reviews, requests, notes, documents. GET `…/activity`. GET `…/askable?kind=&q=` for choosing what to ask about.
- POST `…/end` {reason}; `…/reviews` {kind, subject_id, question, wanted_by}; `…/reviews/{review}/withdrawal`; `…/notes` {body, privileged}; `…/requests/{adviceRequest}/answer` {answer, document_id}
- States: standing, not_begun, ended, revoked. Name each one on the page; never a blank or an error.
- The advisor pack exists (POST `legal/entities/{entity}/advisor-packs`). Offer that one here, make no second.

## The adviser's own page `legal/portal/entities/{entity}` (only a person from outside; staff get 404)
- `/auth/me` has `from_outside` and `engagements[]` with the entity and, while one stands, `permissions`. Start them here and not on a dashboard; with no engagement standing say which ended and when.
- GET show {terms, entity, permissions, reviews, requests, contacts, signs_as}; meta {verdicts, privileged_notes, may_mark, request_kinds, accepted_extensions, max_bytes}. GET `activity`, `reviews`, `reviews/{review}`, `reviews/{review}/file`.
- POST `reviews/{review}/verdict` {verdict, remarks, seen}, `…/rule-signature` and `…/report-approval` {remarks, seen}. `seen` is `data.versions.now` of that review: send back the one that was shown.
- `notes` GET, POST {body, privileged}, `notes/{note}/mark` {privileged}; `requests` GET, POST {kind, title, detail, needed_on, asked_of, subject_kind, subject_id}, `requests/{adviceRequest}/closure`; `documents` GET, POST (file, title, classification), `documents/{document}/download`.
- An adviser is refused most addresses the ordinary pages call (`legal/modules`, search, companies, dashboard, `legal/onboarding`, `legal/restatements`, `legal/mailboxes`…). A page opened from an engagement has to stand without them.

## Data rooms `legal/entities/{entity}/data-rooms` (`legal.manage_advisors`, writes ask the password again)
- GET `/?document=&per_page=` → rows {id, name, recipient, purpose, state, state_label, from, until, zone, made_by, made_at, released_at, ended_at, ended_by, ended_reason, papers, links_standing}; meta {limits{text, text_ar}, choices.allows[], most_downloads, can_be_shared[], today, latest_end, zone, agrees_alone}
- **`meta.limits` must be on the page before a link is made, not behind a help button (R28.23).**
- POST {name, recipient, purpose, from, until, documents[{document_id, allows, download_limit}]} 201. GET and PATCH `/{dataRoom}` → row + documents[{id, document_id, title, title_ar, masked, version, sha256, allows, allows_label, download_limit, downloads, added_by, added_at, released, is_redacted_copy, newer, in_the_way[]}], links[], waiting.
- After my next commit `title` is null with `masked: true` for a reader who may not see who a paper names. Draw it as the document pages do.
- POST `…/documents`, `…/documents/{roomDocument}/removal`, `…/release` {until}, `…/links` {holder, until} → 201 with `data.link` said once, `…/links/{roomLink}/revocation`, `…/end` {reason}. GET `…/activity`, `…/proof?sha256=`.
- States of a room: preparing, not_begun, open, over, ended. Of a link: standing, expired, revoked. A paper added after the release is not seen by the guest until it is released too: `released` says which.

## A copy with passages taken out (`legal.manage_documents`)
- GET `legal/entities/{entity}/documents/{document}/words` → {id, version, words}; meta {kinds, most_passages, means, in_the_way}. POST `…/redacted-copies` {passages[{text, kind}], reason, title, title_ar} → 201.
- A document's detail has `redacted_from`, `redacted_copies[]`, `may_be_redacted`. The copy holds words only: no layout, pictures or signatures. Say so.

## The guest of a room, web only: `/room#<key>`
- The key stands after `#` and goes to the server in the header `X-Room-Key`, never in an address. GET `outside/room`; GET `outside/room/documents/{document}` (a PDF to read); POST `…/copy` (a file).
- 404 is one sentence for a wrong, ended and revoked link alike: show it as it comes, add nothing. 403 `not_in_this_room`, `not_to_be_taken_away`, `allowance_used`, `not_available`; 503 `not_available`.
- Outside the shell: no menu, no name of the platform's pages, no session. `routes/web.php` needs its own throttled routes for `/room` and `/invitation` before the catch-all, with `Referrer-Policy: no-referrer` and `Cache-Control: no-store, private`.
- The application's CSP stops a `blob:` frame. For `/room` alone it needs `frame-src 'self' blob:; object-src 'self' blob:`; `SecurityHeaders` leaves a header alone that the response already set. There is no pdf.js here, and phones show no PDF in a frame: offer the browser's own viewer beside it.

## The invitation, web only: `/invitation#<token>`
- POST `auth/invitation/look` {token} → name, signs_in_as, locale, expires_at, password_policy; POST `auth/invitation` {token, password, password_confirmation}. One answer for every dead link.

## Where things go
- Web: `lib/legalModules.js` (`advisors` → `/legal/advisors`, `dataRoom` → `/legal/data-room`, group `advisors`, permission `['legal.view', 'legal.manage_advisors']`), `router.js`, `api/endpoints.js`, both dictionaries (`legal.problem.the_person_is_from_outside` is missing in both and on the phone).
- The approvals page needs words for the new payload keys: adviser, discipline, purpose, from, until, areas, opens, copies, subject, version_sha256; room, recipient, documents[].
- Records link to `/legal/advisors/{entity}/engagements/{id}` and `/legal/data-room/{id}` (`app/Domain/Legal/RecordPage.php`): the pages must stand at those addresses.
- Phone: `LegalGroup.advisors` is there; the guest's page and the invitation go in `legalWebOnly` with their reason (a link is opened by somebody who has no application).
