# The tables an office stands on

Every row names its office, never null, and is found only while that office is in scope; with none there is nothing.
A key between two of them carries the office on both sides, so the database itself refuses to tie a record to one of
another office. The companies of an office are fixed when it is made. What rests on more than the door of the office
names in `needs` the permissions it costs, held for every company of the office.

| What | Tables |
|---|---|
| An office of one company or of several named ones, whether it is on, and the number of the last thing that happened in it | `workforce_offices` |
| The companies of an office. They never change | `workforce_office_members` |
| The departments of an office, in a tree, with who answers for each | `workforce_departments` |
| Which of our own people work there, in which part, and where they are now. It opens nothing: that is their permissions | `workforce_people` |
| One face, name and look. The kind says whether they are of one office, of a group or shared; no private word stands here | `workforce_employees` |
| The place of an employee in one office: state, manager, department, responsible person and the terms in force | `workforce_deployments` |
| The terms, by number. One that was approved is never rewritten, only replaced | `workforce_deployment_versions` |
| What an employee is asked for, beside its row in `tasks`: for whom, why, by which terms, with which risk and budget. `task_id` has no foreign key, because work an older release cannot hold is set aside from `tasks` and comes back | `workforce_orders` |
| Which work waits for which | `workforce_order_needs` |
| What happened, in the order of its office, with codes and numbers and never a name or a sentence. The database refuses to change or remove one | `workforce_events` |

`tasks` stays the one board. It names the office a task is of, and who has it: a person or a deployment, never both.
