# The house of an office and who sits where

Three tables. The pictures are drawn from the first two; nothing of anybody's work hangs on them.

| What | Tables |
|---|---|
| The house of an office by versions. One is `current`, those before are `past` and never rewritten; a `draft` is its maker's, one each, without a number. `body` holds floors, rooms, walls and furniture with the numbers of departments and no name of theirs; `made_by` is empty where the office did it by itself. `empty` says since when nobody sits in a room, `told` what whoever arranges should know | `workforce_layouts` |
| Who has which desk: one row for an employee or a colleague in an office, unique both ways in the database, with what they sit there as and whether a person put them there. Whoever left keeps the row with `left_at`, so that they find their desk when they come back | `workforce_seats` |
| Rooms an office keeps to use them again: walls and furniture by their place in the room, without department, person or number | `workforce_room_sets` |

## How it goes on by itself

`settle(office, why)` of `Office\Seats` is called in the step in which the registry changes, behind a savepoint, one at a
time in an office. `Office\Settlement` reads who belongs there, `Office\LayoutPlanner` plans, and what is different is
written: a version of the house, a desk, an event for each. Run twice it writes nothing. What failed is made up by the
next reader or by `premier:workforce-desks`, which also takes in whoever begins today and gives back rooms that stood
empty for thirty days. A failure never stops an employee from beginning.

Where a person arranges, `Office\LayoutDesk` is the one door. A mark `hand` on the office, a floor or a room keeps it as
it was set; the rest goes on. In a room by hand a desk may be added where it fits, and nothing in it moves.

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| Server and engine know one law of what can be built | `LayoutRulesTest::the_server_says_of_each_case_what_the_engine_says`, `resources/js/office/rules.test.mjs` |
| After any act everybody has one desk, the same is answered twice, and nobody moves who need not | `LayoutRulesTest::offices_of_every_size_after_many_acts_are_right_by_both_and_nobody_is_moved_who_need_not` |
| Three hundred are planned in a fifth of a second; more are told and stand in lists | `LayoutRulesTest::a_house_for_three_hundred_is_planned_in_a_fifth_of_a_second`, `LayoutRulesTest::beyond_the_house_it_says_so_and_seats_the_others` |
| A failing planner stops no activation and is made up | `OfficeHouseTest::a_failing_planner_stops_no_activation_and_the_next_reader_makes_it_up` |
| Several who begin at once have a desk each, in one house | `ManyBeginAtOnceTest::of_four_who_begin_at_once_each_has_a_desk_and_there_is_one_house` |
| Nobody overwrites what another person published | `HouseAddressesTest::nobody_overwrites_what_another_person_published_and_what_the_office_did_is_taken_along` |
| A version, a draft, a seat or a kept room of another office is not there | `HouseAddressesTest::nothing_of_the_house_of_another_office_is_found_from_here` |
| A copy says nothing of where it comes from, and a move to another company nothing in either office | `HouseAddressesTest::a_room_is_kept_and_copied_as_furniture_and_says_nothing_of_where_it_comes_from`, `HouseAddressesTest::to_another_company_is_an_end_here_and_a_beginning_there_and_neither_tells_of_the_other` |
| What is not known in a layout is refused, and a name is text | `HouseAddressesTest::what_is_not_known_is_refused_and_a_name_is_text_and_nothing_else` |
