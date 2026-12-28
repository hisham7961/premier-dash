# What happened, and who hears of it

A change at a source is one fact and at most one event, by whichever way it was learned: a message of the provider, a reading, or a file. The event is written in the transaction that writes the fact, with a key of its own, so that it stands exactly when the fact does and exactly once. Whoever has something to do hears of it in turns of their own.

What comes back is told each time: a service that goes down again, a dispute, a charge, a parcel, a subscription, an order. The moment the source gives for this time belongs to the key; where it is an older one, that of the state does. Something new here whose source says neither when it ended nor since when it is so is told of nobody: only a change that was seen here takes the moment of seeing. A source whose account was connected again goes on where it was, and what is only read in another way did not happen.

| What | Tables |
|---|---|
| The address at which the provider of one source leaves its messages: the digest of the address, the sealed secret and the one before it, how it stands, who made it. One source has one | `connect_hooks` |
| The messages: their own number at the provider, kind, dataset and key, when they were said and came, how often, how the work on them stands, why it did not go on. The words of a message only while they are needed, sealed | `connect_deliveries` |
| What was turned away at an address, a number a day for each reason and no word of it | `connect_hook_refusals` |
| What happened: type with version, severity, moment there and here, source, fact, the thread it belongs to, numbers and codes. Never changed, and taken away only when the company no longer keeps what it is about | `fabric_events` |
| Who hears of each, a row each: how it stands, how often it failed, why, what came of it, when it is tried again | `fabric_event_turns` |
| What follows of a type in a company, where it chose otherwise than is usual | `fabric_event_follows` |
| Who played events again, when and why, and with each event and hearer what had come of it before and came of it then | `fabric_event_replays`, `fabric_event_replayed` |

## The door

`POST /api/v1/hooks/{door}` needs no session, and is the one such address that brings something in. Size and kind are looked at first, then the address by its digest, then the secret over the bytes as they came, then the moment, then the store the message names. Whatever is wrong is answered like an address that does not exist. What is let in is put away once by its own number and answered; the work is done in the line `hub`. Nothing in a message chooses what is done: its kind is looked up in the manifest, its key is only used to ask the source again.

The secret before stays good for two days beside a new one, unless somebody else may know it. No subscription is made at a provider from here: address and secret are shown once, and a person enters them.

## Types and what follows

`EventType` names every type with its version, usual severity, how long after it happened it is still worth telling, and the facts it carries: numbers, amounts, codes, days and moments, never a text from outside. `NEEDS` says who may read what it says.

`WhatFollows` says by type which kinds of hearers it sets off and from which severity on, and a company may choose otherwise. A hearer implements `Hears` (`key`, `kinds`, `hear`) and is tagged; two are bound in `Providers/Enterprise/Hub`: the guardians of the strategic center and the employees that wait for `source_told`. Work is worth nothing twice: a turn that is done is not repeated by playing again, one that found nothing to do may be.

A hearer that fails is tried seven times at growing distances and then set aside for a person. Nobody else waits for it, and nothing it wrote stays. A source that was taken back, an account that was disconnected or a center that is off reads and wakes nothing. The first message whose provider says that the right has ended stops the whole account, and it is told once.

## What holds it

| What is held | Test |
|---|---|
| The door as somebody tries it who does not belong there: no signature, a wrong, old, doubled or foreign one, too large, another kind, a clock that is wrong by an hour, a flood | `TheDoorForMessagesTest::whatever_is_wrong_is_answered_like_a_door_that_is_not_there`, `TheDoorForMessagesTest::a_flood_at_one_door_leaves_the_others_open_and_writes_a_handful_of_rows` |
| Message, reading and replay in every order are one fact and one event; a text in a message orders nothing; a source taken away on the way is not read | `OneChangeIsOneEventTest::by_message_by_reading_and_by_replay_in_every_order_a_change_is_one_fact_and_one_event`, `OneChangeIsOneEventTest::a_source_that_is_taken_away_between_the_message_and_the_work_is_not_read` |
| Once and never changed; one that always fails holds up nobody; a thousand of one company beside one of another; what follows is the company's choice | `WhoHearsTest::one_that_always_fails_holds_up_neither_its_neighbours_nor_the_next_event_nor_another_company`, `WhoHearsTest::a_thousand_of_one_company_do_not_keep_the_one_of_another_waiting` |
| Every type that is offered is told by somebody; money that came with less or came late is told once with its case, and again where it happens again | `WhatIsOfferedIsToldTest::every_type_that_is_offered_is_told_by_somebody`, `WhatIsOfferedIsToldTest::a_payout_that_came_with_less_is_told_once_with_its_case_and_sets_off_what_was_chosen` |
| Workers at the same moment, outside of a transaction | `TwoWorkersTest::the_same_messages_at_the_same_moment_are_one_each_and_each_is_heard_once` |
| What is news, when it happened, and what is told once more | `WhatIsNewsTest::what_comes_back_is_told_each_time_and_a_state_that_lasts_once`, `WhatIsNewsTest::history_that_does_not_say_when_it_ended_is_told_as_nothing`, `WhatIsNewsTest::a_source_that_is_connected_again_goes_on_where_it_was` |
| The addresses, by right and by company, and what they say in both languages | `HubAddressesTest::what_belongs_to_another_company_is_not_there`, `HubAddressesTest::an_event_is_told_with_its_trace_and_what_it_says_only_to_those_who_may_read_it` |
| The guardians, the employees and the brief of the executive office | `WhatAnEventSetsOffTest::an_office_that_listens_learns_the_type_and_how_grave_it_is_and_nothing_a_provider_wrote` |
