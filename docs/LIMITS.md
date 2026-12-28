# Limits

Every ceiling this installation runs into on purpose: how much, where the number stands, and what
happens when it is reached. A number that is only a threshold of one check or one notice is not here;
that is explained where the check is.

How to read the third column:

- A name with dots is a setting. The name in capitals beside it is its variable in `.env`. After a change
  the configuration is cached again and the workers start again, as at the end of [`UPGRADE.md`](UPGRADE.md).
  With Docker the variable goes into `.env.prod`, and `compose up -d` starts the containers again with it.
  Leave out what you do not change: a name with nothing behind it does not stand for the number here, and
  for most settings it means 0.
  A setting without a variable is changed in its file under `backend/config/`.
- A name with `::` is fixed in the program. Changing it is a change of the program.
- "limiter" is a count per minute or hour, kept in Redis. All of them answer 429 with the seconds to
  wait.
- The numbers are the ones the program is delivered with. What an installation really uses is in its
  own `.env`.

1 MB is 1,048,576 bytes. `backend/tests/Architecture/LimitsTableTest.php` compares every row with the
program and finds a setting that is missing here.

What is never done: no ceiling shortens a figure without saying so. An answer that would be too large
is withheld with a sentence, a list that was cut says how many there are, and a file that crosses its
ceiling is deleted and reported as failed.

## 1. Figures, lists and periods

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Dimensions in one question | 3 | `AnalyticsQuery::MAX_DIMENSIONS` | Refused with 422, naming the field |
| Metrics in one question | 12 | `AnalyticsQuery::MAX_METRICS` | Refused with 422, naming the field |
| Rows on one page of an answer | 500 | `AnalyticsQuery::MAX_LIMIT` | Refused with 422; the next page has the rest |
| Groups one question may form | 20,000 | `AnalyticsQuery::MAX_GROUPS` | No figure is given. The answer says that it is too large and asks for a shorter period or fewer dimensions |
| Rows added up in memory for one question | 100,000 | `premier.analytics.max_fold_rows`, `PREMIER_ANALYTICS_MAX_FOLD_ROWS`; when it is empty `AnalyticsQuery::MAX_FOLD_ROWS` | The same. No figure from part of the rows |
| Longest period of a question | 1,830 days | `AnalyticsRequest::MAX_RANGE_DAYS` | Refused with 422 |
| Longest period of a report of one's own | 1,830 days | `CustomReport::LONGEST_CUSTOM_PERIOD` | Refused with a sentence |
| Cash flow looked ahead | 365 days | `Horizon::MAX_DAYS` | Refused with 422 |
| Renewals looked ahead | 365 days | `RenewalSchedule::MAX_DAYS` | Refused with 422 |
| Forecast looked ahead | 24 months | `ForecastRequest::MAX_HORIZON` | Refused with 422 |
| Days an exchange rate is carried forward | 31 days | `premier.fx_rate_tolerance_days` | The amount is reported as not convertible. A rate of 1 is never used instead |
| Rows on one page of a list | 200 | `ListQuery::MAX_PER_PAGE` | Refused with 422 |
| Rows of a report on the screen | 200 | `ReportExecutor::MAX_PER_PAGE` | 200 are given; the next page has the rest |
| Products of one customer | 500 | `CustomerProducts::MAX_LIMIT` | The rest is not listed. The number of all of them stands beside the list, and the total is the total of what is listed |
| Results of the search box, for each kind of record | 20 | `GlobalSearch::MAX_PER_GROUP` | Refused with 422 |
| Budgets measured in one answer | 240 | `BudgetProgress::MAX_BUDGETS` | No figure. The answer asks for one company or a shorter period |
| Products sized for reordering in one answer | 100 | `ReorderEngine::MAX_PRODUCTS` | Refused with 422 when they are named; the list of low stock is sized for its first 100 |
| Plans compared side by side | 5 | `ScenarioLibrary::COMPARISON_LIMIT` | Refused with 422 |
| Widgets on one dashboard | 24 | `DashboardLayout::MAX_WIDGETS` | Refused with a sentence |
| Months in one comparison with Odoo | 36 months | `FinancialReconciler::MAX_MONTHS` | The first month is moved, and the run shows the period it covered |
| Opportunities put in order by their score | 1,000 | `OpportunityController::RANKED_AT_MOST` | The newest are put in order. The rest is found with the filters, the search or by day |
| Opportunities of one stage on the board | 12 | `OpportunityController::ON_A_BOARD` | The first by score are shown with how many there are; the list shows all of them |

Some answers take seconds to work out, and a dozen readers may ask in the same second. One of them
works it out, the others wait for it.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Waiting for a dashboard somebody else is working out | 5 seconds | `premier.kpi_build_wait_seconds`, `PREMIER_KPI_BUILD_WAIT_SECONDS` | The reader's own request works it out |
| How long the first one keeps the others waiting | 30 seconds | `premier.kpi_build_lock_seconds`, `PREMIER_KPI_BUILD_LOCK_SECONDS` | The next request works it out |
| Waiting for the insights | 8 seconds | `premier.insight_build_wait_seconds` | The reader's own request works them out |
| How long the first one keeps the others waiting | 60 seconds | `premier.insight_build_lock_seconds` | The next request works them out |
| Waiting for the data quality checks | 8 seconds | `premier.quality_build_wait_seconds` | The reader's own request works them out |
| How long the first one keeps the others waiting | 60 seconds | `premier.quality_build_lock_seconds` | The next request works them out |

## 2. Exports and packages of papers

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Rows in one file | 100,000 | `premier.exports.max_rows`, `EXPORT_MAX_ROWS` | Writing stops at the row that crosses it, the half-written file is deleted and the export is marked as failed with a sentence |
| Rows in one package of papers, all its tables together | 500,000 | `premier.exports.package_max_rows`, `EXPORT_PACKAGE_MAX_ROWS` | The same |
| Time to write one file | 600 seconds | `premier.exports.budget_seconds`, `EXPORT_BUDGET_SECONDS` | The same. The clock is read every 500 rows |
| Longest period written while somebody waits | 93 days | `premier.exports.inline_days`, `EXPORT_INLINE_DAYS` | A longer one goes to the exports lane, and so does one without a period |
| Most lines of the compliance registers written while somebody waits | 3,000 | `premier.exports.inline_rows`, `EXPORT_INLINE_ROWS` | A longer report and a larger package of evidence go to the exports lane, and the page shows how they stand |
| How long the request waits for that lane | 3 seconds | `premier.exports.inline_wait_seconds`, `EXPORT_INLINE_WAIT_SECONDS` | It answers 202 and the page asks again until the file is there |
| Files written at the same time | 2 | `horizon.defaults.supervisor-exports.maxProcesses` | The next one waits |
| Exports one person may ask for | 6 a minute | limiter `exports` | 429 |
| Keeping a file | 48 hours | `premier.exports.retention_hours`, `EXPORT_RETENTION_HOURS` | Deleted at 02:30. The entry in the history stays and says that it has expired. A file under a legal hold stays |

## 3. How often somebody may ask

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Requests of one signed-in person | 300 a minute | limiter `api` | 429 |
| Requests of one address without a sign-in | 30 a minute | limiter `api` | 429 |
| Questions to the statistics centre | 90 a minute | limiter `analytics` | 429 |
| Searches | 60 a minute | limiter `search` | 429 |
| Questions to the assistant | 12 a minute | limiter `ai` | 429, before any money is spent |
| Synchronisations started by hand | 4 a minute | limiter `sync` | 429 |
| Requests with a link and no account | 30 a minute | limiter `outside` | 429 |
| Pages opened with such a link | 60 a minute | limiter `outside-page` | 429 |

## 4. Signing in, and getting an account back

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Attempts on one account | 5 a minute | limiter `login` | 429 |
| Attempts from one address | 20 a minute | limiter `login` | 429 |
| Wrong passwords and codes in a row, at whatever door | 5 | `premier.login.max_attempts`, `LOGIN_MAX_ATTEMPTS` | The account is locked, and an entry is written in the audit log |
| How long it stays locked | 15 minutes | `premier.login.lockout_minutes`, `LOGIN_LOCKOUT_MINUTES` | It opens by itself |
| Codes of the second factor in one sign-in | 10 a minute | limiter `two-factor` | 429 |
| A code from the authenticator that was right | 120 seconds | `SecondFactorCheck::A_CODE_LIVES_SECONDS` | It is remembered that long, which is longer than it is good for, and is not taken a second time at any door |
| The password asked for again inside a session | 5 a minute | limiter `password-verify` | 429 |
| A sign-in on one device | 10,080 minutes | `premier.token_ttl_minutes`, `SANCTUM_TOKEN_TTL_MINUTES` | The device signs in again |
| After the password was given for an administrative act | 15 minutes | `premier.admin_reauth_window_minutes`, `ADMIN_REAUTH_WINDOW_MINUTES` | The password is asked for again |
| The password together with a code, for letting somebody back into an account | 5 minutes | `StrongReauthentication::MINUTES` | Both are asked for again. It is good for one act |
| Recoveries one administrator may open | 20 an hour | limiter `recovery-open` | 429 |
| Attempts on one recovery link | 10 a minute | limiter `recovery-use` | 429 |
| Before a recovery link works | 30 minutes | `RecoveryTerms::LEAST_WAIT` | It works. The owner may make the wait longer and not shorter |
| The same for an account with wide rights | 120 minutes | `RecoveryTerms::LEAST_WAIT_PRIVILEGED` | The same, after a second person agreed |
| A recovery link, from when it works | 60 minutes | `RecoveryTerms::LINK_MINUTES` | It no longer works. A new one is made |
| Links for one recovery | 5 | `RecoveryTerms::LINKS_AT_MOST` | A new recovery has to be opened |
| Wrong passwords, wrong six digits or wrong codes on one link | 5 | `RecoveryTerms::WRONG_AT_MOST` | The link is used up. A new one is made |
| A recovery nobody finished | 24 hours | `RecoveryTerms::STANDS_HOURS` | It ends within five minutes, and the person can sign in again |
| Recoveries of one account in 7 days | 3 | `RecoveryTerms::OPENED_PER_PERSON` | Refused with a sentence |
| Recoveries opened by one administrator in 24 hours | 10 | `RecoveryTerms::OPENED_PER_ADMINISTRATOR` | Refused with a sentence |
| How long a second person has to agree to a recovery | 24 hours | `RecoveryTerms::SECOND_PERSON_HOURS` | The recovery is over, and the person can sign in again |
| After somebody else gave a person a password or another name to sign in with | 14 days | `RecoveryTerms::CHANGED_DAYS` | Until then a recovery of their account takes a second person, unless an owner opens it |
| After a person stopped a recovery of their account | 30 days | `RecoveryTerms::CONTESTED_DAYS` | Until then the next one takes a second person |
| Attempts to stop a recovery, for one name from one address | 5 a minute | limiter `recovery-stop` | 429, and the answer names what else can be done. Nobody can use it up from another address |
| The same from one address, whatever the name | 20 a minute | limiter `recovery-stop` | The same |

## 5. Work behind the screens

Nine lanes, read by six groups of workers. A job on a lane whose workers are busy waits. It is not
lost and not skipped, and no other lane waits for it. The numbers are those of `production` in
`backend/config/horizon.php`.

| Lane | What runs on it | Workers | Longest job | Memory of one worker | Horizon warns after |
|---|---|---|---|---|---|
| `sync` | The first Odoo account | 4 | 1,860 seconds | 512 MB | 300 seconds |
| `sync-2` | The second Odoo account | 4 | 1,860 seconds | 512 MB | 300 seconds |
| `sync-3` | The third Odoo account | 4 | 1,860 seconds | 512 MB | 300 seconds |
| `sync-4` | The fourth Odoo account | 4 | 1,860 seconds | 512 MB | 300 seconds |
| `notifications` | Notices to devices and by mail | 4 | 120 seconds | 192 MB | 60 seconds |
| `exports` | Files somebody asked for | 2 | 600 seconds | 768 MB | 180 seconds |
| `legal` | Duties, official pages, checks of the books, the legal officer | 2 | 960 seconds | 512 MB | 900 seconds |
| `reading` | Files read in the background: photographs, scans, and what the malware scan let through | 1 | 960 seconds | 512 MB | 900 seconds |
| `strategy` | Guardians, briefs and scores of the strategic center, and what follows from a change | 2 | 960 seconds | 512 MB | 900 seconds |
| `workforce` | The work of AI employees, one run at a time for each process | 3 | 960 seconds | 512 MB | 900 seconds |
| `connect` | Reading the sources of the connectivity center, one slice at a time | 3 | 360 seconds | 512 MB | 900 seconds |
| `hub` | Messages of providers, and those who hear of what happened. The same workers as `connect`, asked after it | 3 | 360 seconds | 512 MB | 120 seconds |
| `research` | Public pages | 2 | 960 seconds | 512 MB | 900 seconds |
| `default` | Everything else | 3 | 120 seconds | 192 MB | 60 seconds |

The four lanes of the Odoo accounts share four workers. A job may name a longer time of its own: an
export stops itself after its budget of section 2 and is given two minutes more to say so. The worker
of `reading` starts programs that recognise text, and those take up to 2 GB beside its own memory.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Lanes for Odoo accounts | 4 | `SyncLane::LANES` | A fifth account shares a lane, and the page of the accounts says so |
| Before Redis gives a job to another worker | 2,000 seconds | `queue.connections.redis.retry_after`, `REDIS_QUEUE_RETRY_AFTER` | The job would run twice. It has to stay above the longest job of the table |

## 6. Odoo

The numbers of an account are chosen on its form. What stands here is where the form starts.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Requests to one account at the same time | 4 | `odoo.max_concurrency`, `ODOO_MAX_CONCURRENCY` | The step is left out and comes again at its next turn. The form takes 1 to 8 |
| Records read at a time | 200 | `odoo.page_size`, `ODOO_PAGE_SIZE` | The next page is read. The form takes 20 to 2,000, and never fewer than 50 are used |
| Waiting for one answer | 30 seconds | `odoo.timeout`, `ODOO_TIMEOUT` | Tried again. The form takes 5 to 300 |
| Trying again | 3 times | `odoo.max_retries`, `ODOO_MAX_RETRIES` | The step is reported as failed. The form takes 0 to 5 |
| Failures in a row before an account is left alone | 5 | `odoo.circuit.failure_threshold`, `ODOO_CIRCUIT_FAILURE_THRESHOLD` | Nothing is asked of it for a while |
| How long at first | 60 seconds | `odoo.circuit.cooldown_seconds`, `ODOO_CIRCUIT_COOLDOWN` | One request is tried. If it fails, the time doubles |
| How long at most | 900 seconds | `odoo.circuit.max_cooldown_seconds`, `ODOO_CIRCUIT_MAX_COOLDOWN` | It does not grow further |
| How far back the first reading goes | 3 years | `odoo.backfill_years`, `SYNC_BACKFILL_YEARS` | Older records are not read. Open documents and lists without a date are read whole |
| How far each reading goes back over the last one | 10 minutes | `odoo.overlap_minutes`, `SYNC_OVERLAP_MINUTES` | A record saved in that time is read again and written once |
| Records named one by one when a reading goes on | 5,000 | `odoo.resume_id_limit`, `SYNC_RESUME_ID_LIMIT` | It goes on by position instead |
| Records marked as gone in one comparison | 25% | `odoo.max_removal_share`, `SYNC_MAX_REMOVAL_SHARE` | None is marked. It is reported as refused, and somebody allows it by hand with `--allow-large-removal` |
| Below how many that share is not looked at | 100 | `odoo.max_removal_floor`, `SYNC_MAX_REMOVAL_FLOOR` | Fewer than that are marked whatever their share is |
| Records compared one by one with Odoo | 50,000 | `CompletenessVerifier::ID_LIMIT` | Above it the two numbers are compared, and the screen says that it was only the numbers |
| What an account can do is looked up again | 24 hours | `odoo.capability_ttl_hours`, `ODOO_CAPABILITY_TTL_HOURS` | Before the next synchronisation |
| How far ahead an API key may end without a question | 90 days | `odoo.key_max_lifetime_days` | Whoever enters it confirms that Odoo shows that day. Keys of Odoo 17 and older have no end, and none is asked for |
| Reminders before a key ends | 30, 14, 7, 1 days | `odoo.key_expiry_reminder_days`, `API_KEY_EXPIRY_REMINDERS` | One notice on each of these days |
| The port of an Odoo address | 443 | `odoo.allowed_ports`, `ODOO_ALLOWED_PORTS` | Any other is refused before anything is sent, until somebody allows it together with its host on the Odoo accounts page |

## 7. How long things are kept

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Files of exports | 48 hours | `premier.exports.retention_hours`, `EXPORT_RETENTION_HOURS` | See section 2 |
| Notices somebody has read | 90 days | `premier.notifications.retention_days`, `NOTIFICATION_RETENTION_DAYS` | Deleted at 02:45. One nobody has read stays four times as long. 0 keeps all of them |
| Shortest time conversations with the assistant can be set to stay | 30 days | `ConversationsKept::LEAST_DAYS` | A shorter one is refused with 422. Nothing is set at first, and then they stay until whoever had them deletes them. What was set, on the page of the assistant's settings, is counted from the last word |
| Longest time they can be set to stay | 3,650 days | `ConversationsKept::MOST_DAYS` | A longer one is refused with 422 |
| Conversations that end in one night | 5,000 | `ConversationsKept::A_NIGHT` | The next night goes on, and the page says so before a period is set that takes more. One that an open meeting, a review under way or a decision that is not over rests on stays |
| Occurrences of one fault | 50 | `platform.errors.events_per_group`, `PLATFORM_ERROR_EVENTS_PER_GROUP` | The older ones are deleted at 02:50. The fault keeps its count, and the last occurrence of each person stays |
| Occurrences of a fault somebody settled | 30 days | `platform.errors.quiet_group_event_days`, `PLATFORM_ERROR_QUIET_DAYS` | The same |
| The daily runs of the checks on the books | 90 days | `BooksSweep::KEPT_DAYS` | The run is deleted. What it found stays |
| Jobs that failed, in Horizon | 10,080 minutes | `horizon.trim.failed` | No longer shown there |
| Jobs that were done, in Horizon | 60 minutes | `horizon.trim.completed` | No longer shown there |

Without a setting of their own: sign-ins that ran out are deleted after 24 hours, and failed jobs in the
database after 336 hours.

A legal document is deleted only when somebody recorded a day until which it has to be kept, the day has
passed, no legal hold stands over it and no letter that is still open needs it.

Nothing deletes the audit log and its seals, the runs of the synchronisation, the conversations with the
assistant (their owner can), the versions of a legal source, a legal duty, an approval, a consolidation,
or the mandates and the work of the strategy adviser.
Nor what the strategic center concluded and what it rests on: facts read from public pages, evidence, and every version of a
profile, a plan, a paper and a decision ([v5/UPGRADE.md](v5/UPGRADE.md) §7 has what leaves there).
They grow. The first two are the ones to watch in a backup.

## 8. The assistant

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Length of a question | 4,000 characters | `Conversations::MAX_QUESTION` | Refused with 422 |
| Time for one answer | 90 seconds | `premier.ai.answer_deadline_seconds`, `AI_ANSWER_DEADLINE_SECONDS` | It says that it took too long and asks for a narrower question. Nothing is answered from part of a reading |
| How long a question waits for the answer to the one before it | 20 seconds | `premier.ai.turn_wait_seconds`, `AI_TURN_WAIT_SECONDS` | Refused with 409 without being asked. The clients put it again |
| How long a conversation takes in what is asked before its first answer | 10 minutes | `Threads::FIRST_ANSWER_MINUTES` | The next question about the same thing begins another |
| Longest answer a model is asked for | 3,000 tokens | `premier.ai.answer_max_tokens`, `AI_ANSWER_MAX_TOKENS` | It is shown and says that it was cut short |
| Turns with the model in one answer | 6 | `Answerer::MAX_TURNS` | It says that it reached no answer |
| Look-ups in the figures and records in one answer | 12 | `ToolRegistry::CALL_CEILING` | Further ones are refused to the model |
| Legal entities in one answer | 8 | `LegalGround::MOST_ENTITIES` | The answer says how many were left out |
| Records cited under one answer | 60 | `LegalBasis::MOST_CITED` | The first 60 are listed |
| Failures in a row before the model is left alone | 4 | `premier.ai.breaker.failures`, `AI_BREAKER_FAILURES` | Questions are refused with a sentence, and nothing is spent |
| In what time | 120 seconds | `premier.ai.breaker.window_seconds`, `AI_BREAKER_WINDOW_SECONDS` | Older failures no longer count |
| How long it is left alone | 60 seconds | `premier.ai.breaker.cooldown_seconds`, `AI_BREAKER_COOLDOWN_SECONDS` | One question is let through as a trial |
| Size of an attached file | 10 MB | `premier.ai.attachments.max_bytes`, `AI_ATTACHMENT_MAX_BYTES` | Refused with a sentence. The same number holds for a legal document |
| Waiting for the malware scan of an upload, where one is connected | 30 seconds | `premier.ai.attachments.clamav.seconds`, `CLAMAV_SECONDS` | The file is held and opens for nobody. The scanner is asked again within five minutes, with more time |
| The time the scanner is given then | 150 seconds | `ClamAvScanner::PATIENCE` | The file goes on being held and the scanner is asked again |
| Pages read of one scan or photograph | 50 | `premier.ai.attachments.recognition.max_pages`, `TEXT_RECOGNITION_MAX_PAGES` | The rest is not read, and the file is marked as read in part |
| Time for reading one such page | 60 seconds | `premier.ai.attachments.recognition.page_seconds`, `TEXT_RECOGNITION_PAGE_SECONDS` | Nothing of that page is taken, and the file names it |
| Time for reading one such file | 600 seconds | `premier.ai.attachments.recognition.seconds`, `TEXT_RECOGNITION_SECONDS` | The pages read by then are kept, and the file is marked as read in part. No more than 840 seconds count |
| Dots of one picture that is not drawn anew first | 64,000,000 | `TesseractRecognition::MOST_DOTS` | It is not read, and the file asks for a smaller copy |
| Files in one conversation | 20 | `premier.ai.attachments.max_per_conversation`, `AI_ATTACHMENT_MAX_PER_CONVERSATION` | Refused with a sentence |
| Files with one question | 4 | `premier.ai.attachments.max_per_question`, `AI_ATTACHMENT_MAX_PER_QUESTION` | Refused with a sentence |
| Text kept of one file | 200,000 characters | `premier.ai.attachments.max_text_characters`, `AI_ATTACHMENT_MAX_TEXT_CHARACTERS` | The rest is not read, and the file is marked as read in part |
| Text of one file sent to the model at a time | 12,000 characters | `premier.ai.attachments.max_model_characters`, `AI_ATTACHMENT_MAX_MODEL_CHARACTERS` | It is told which part it has and may ask for the next |
| Rows read of a table | 5,000 | `premier.ai.attachments.max_rows`, `AI_ATTACHMENT_MAX_ROWS` | Marked as read in part |
| Columns read of a table | 64 | `premier.ai.attachments.max_columns`, `AI_ATTACHMENT_MAX_COLUMNS` | Marked as read in part |
| Characters kept of one cell of a table | 200 | `Text::OF_A_CELL` | The cell ends in a mark, and the file is marked as read in part |
| Pages of a PDF that are told apart | 200 | `premier.ai.attachments.max_pages`, `AI_ATTACHMENT_MAX_PAGES` | The text of a longer one is read all the same, and no page is named for a passage of it |
| One part of a PDF once it is unpacked | 32 MB | `premier.ai.attachments.max_inflated_stream_bytes`, `AI_ATTACHMENT_MAX_INFLATED_STREAM_BYTES` | That part is not read, and its page is named as not read whole |
| Length of a recording | 120 seconds | `premier.ai.voice.max_seconds`, `AI_VOICE_MAX_SECONDS` | Refused with a sentence |
| Size of a recording | 25 MB | `premier.ai.voice.max_bytes`, `AI_VOICE_MAX_BYTES` | Refused with a sentence. The web server stops earlier, see section 10 |
| Lines of the strategic center in one lookup | 40 | `StrategyLines::MOST` | It says that there is more than is listed, and that the pages show all of it |
| Days of changes the strategy adviser looks back over | 90 days | `StrategyChangesTool::MOST_DAYS` | The question is answered for that many days |
| Record of the strategic center a model puts into words | 24,000 characters | `StrategyWriter::MOST_LETTERS` | Nothing is written, and the record is shown as it is |
| Such a text | 1,500 tokens | `StrategyWriter::TOKENS_BACK` | A text that was cut short is thrown away |

What may be spent is a budget the owner sets on its page. It is checked before each call to a model, so it
holds for all turns of one question together. A question that does not fit is refused, and one that no longer
fits halfway shows what was read by then and says why it stopped. A call that had left counts, whether or not
an answer came back. A routing profile can also say what one request may cost at most.

An answer kept before whom it names was written down beside it is not handed to a model again while names are
withheld. The reader keeps it; a question that builds on such an answer is best asked again in full.

### The studio of an office

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Templates an office keeps open | 200 | `Templates::MOST` | A new one is refused with the number until one is closed |
| People named to approve one field | 10 | `Approvers::MOST` | The next one is refused with the number |
| Proposals of staff shown at once | 8 | `Proposals::MOST` | Those that weigh less are told by their number |

### Work in an office of the workforce

How deep it is divided, its attempts, time, pages and tokens stand with the ceilings of an employee, further down.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Work not finished yet in one office | 500 | `premier.workforce.orders.open`, `WORKFORCE_OPEN_ORDERS` | New work is refused with the number until some of it is finished |
| Parts of one piece of work that are worked on at once | 4 | `premier.workforce.orders.children_at_once` | The fifth waits for its turn |
| What a piece of work is given to work with | 20,000 bytes | `premier.workforce.orders.input_bytes` | Refused with the number |
| Sources a piece of work may name | 50 | `premier.workforce.orders.sources` | The same |
| Runs of employees under way at once, of all offices | 3 | `premier.workforce.runs.at_once`, `WORKFORCE_RUNS_AT_ONCE` | The next waits for a place |
| Of these for one office | 2 | `premier.workforce.runs.of_an_office`, `WORKFORCE_RUNS_OF_AN_OFFICE` | Its next one waits, and another office comes first |
| Time a run is not heard of before another worker takes it up | 180 seconds, or as long as one call to a model may take and a minute where that is more | `premier.workforce.runs.lease_seconds` | It goes on behind the last step that ended |
| Time a step is kept instead of made again | 240 minutes | `premier.workforce.runs.keep_minutes` | It is read anew |
| First pause before a fault is tried again | 60 seconds | `premier.workforce.runs.pause_seconds` | Five times as long after each further attempt |
| Times a result that did not pass is worked over by itself | 1 | `premier.workforce.runs.rework` | A person looks at it |
| Characters of one message or point of a meeting | 4,000 | `premier.workforce.talk.words` | Refused with 422 |
| Records one message points to | 20 | `premier.workforce.talk.references` | Refused with 422 |
| People one message names | 10 | `premier.workforce.talk.mentions` | Refused with 422 |
| Messages one employee writes about one piece of work | 12 | `premier.workforce.talk.of_an_employee_about_one_order`, `WORKFORCE_MESSAGES_OF_AN_EMPLOYEE` | The next is refused with the reason, and the work goes on |
| People and employees in one meeting | 20 | `premier.workforce.talk.people_in_a_meeting` | Refused with 422 |
| Points laid before one meeting | 300 | `premier.workforce.talk.items_of_a_meeting` | Refused with 422 |
| Time somebody who did nothing still counts as present in a meeting | 30 minutes | `premier.workforce.talk.present_minutes` | The picture of the office does not show them there any more |
| Time a meeting nobody does anything in stays open | 120 minutes | `premier.workforce.talk.quiet_minutes`, `WORKFORCE_MEETING_QUIET_MINUTES` | It ends and says that nobody ended it |
| Messages of one thread shown at once | 200 | `MessageList::MOST` | The first 200 are shown |
| Rows of a page of work | 100 | `OrdersRequest::MOST_ROWS` | Refused with 422 |
| Words of a paper an office teaches from | 200,000 characters | `Materials::LONGEST` | Refused with 422 |
| Part of a paper that is told at once | 600 characters | `TaughtPapers::LETTERS` | The part that speaks of what was asked, and a link to the whole |
| Expected answers of one exercise | 20 | `OwnExercises::MOST_POINTS` | Refused with 422 |
| Days a test of an employee holds | 365, or fewer where a curriculum of the office says so | `Curricula::HOLDS_DAYS` | Whoever is to begin is tested anew. Whoever works goes on and is shown as due 30 days before |
| Minutes a test may be under way | 30 | `TrialDesk::LOST_AFTER_MINUTES` | It counts as not run |
| Projects not finished yet in one office | 60 | `premier.workforce.projects.open`, `WORKFORCE_OPEN_PROJECTS` | A new request is refused until one is finished |
| Versions of the plan of one project | 30 | `premier.workforce.projects.versions` | The plan is not changed any more |
| Steps of a plan | 12 | `premier.workforce.ceilings.children` | The plan does not pass |
| Steps of a plan behind each other | 6 | `PlanCheck::LONGEST` | The same |
| Days the rest waits for a step that may be missing, while that waits for a person | 3 | `premier.workforce.projects.patience_days`, `WORKFORCE_PROJECT_PATIENCE_DAYS` | It goes on, and the result says what is missing |

## 9. The legal centre

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Passages a search in the law and in the papers gives | 30 | `KnowledgeSearch::MOST_RESULTS` | The best 30 are shown, and the page says that 30 are the most |
| Legal documents on one page | 100 | `DocumentSearch::MAX_PER_PAGE` | Refused with 422 |
| Products whose papers come first, in each of the two lists of them | 50 | `ProductsToSeeTo::MOST` | The number of all of them stands above. More are refused with 422 |
| Products at or below their stock threshold that are looked at for it | 20,000 | `DemandOfProducts::MOST` | None is counted as running low, and the page says so |
| Letters on one page | 100 | `CorrespondenceSearch::MAX_PER_PAGE` | Refused with 422 |
| Duties in one compliance report on the screen | 200 | `StatusReport::LIMIT` | The number of all of them stands above. The file has every one |
| How far back duties of periods already over are looked for | 24 months | `premier.legal.look_back_months`, `LEGAL_LOOK_BACK_MONTHS` | What fell due before that is on no list, and the page says from which day it was looked. A look back that somebody asks for goes further |
| Entries of the calendar, in each of its three lists | 500 | `CalendarView::LIMIT` | The numbers above count all of them |
| Longest period of the calendar | 366 days | `LegalCalendarController::LONGEST_DAYS` | Refused with 422 |
| Pieces of work in the inbox | 500 | `Inbox::LIMIT` | The 500 with the nearest dates are listed; the numbers above count all |
| Finished work on the list of everybody's work | 500 | `Inbox::LIMIT` | The latest 500 of what was asked for are listed, and the page says that only those were looked through. What is still to do is listed whole |
| Finished work on the page of what it was about | 10 | `WorkAbout::FINISHED` | The latest 10 are shown. What is still to do is all there, and what is older is on the list of everybody's work |
| Records behind one number of the control tower | 50 | `References::CAP` | The number is exact, the first 50 are linked |
| Entities compared side by side | 10 | `LegalGroupComparisonController::MOST_AT_ONCE` | The next page has the rest |
| Plans compared side by side for what they would bring in law | 5 | `ScenariosSideBySide::LIMIT` | Refused with 422 |
| Different kinds of sale in one tax period | 2,000 | `RateDecision::MAX_SIGNATURES` | No tax is worked out for the period, and the reason is given |
| Longest period of three tax pages: tax withheld, tax beside the books, tax in other countries | 1,096 days | `LegalWithholdingController::LONGEST`, `LegalTaxReconciliationController::LONGEST`, `LegalTaxesAbroadController::LONGEST` | Refused with 422 |
| Documents put to the rules to find the country they belong to, in one answer about one registration | 5,000 | `PlacedDocuments::MOST_ASKED` | No rule is asked, those documents stay without a country, and the answer names the reason |
| Documents shown of tax that customers in other countries held back, for one period | 500 | `TaxWithheldAbroad::MOST` | The page says how many more there are, and a shorter period shows them |
| Exchange rates in one list copied from an authority's text | 400 | `RateLists::MOST_RATES` | Refused with 422. A longer table is copied down as several lists |
| Taxes worked out for one look at whether books, rules and register agree | 24 | `TaxInThreePlaces::MOST` | The last period of each tax comes first. A tax there was no room for is counted, and the page asks for one company |
| Periods of one tax in that look | 4 | `TaxInThreePlaces::PERIODS_AT_MOST` | The one that ended last is always among them. Older ones are not looked at, and the page says so |
| Periods in one comparison of past filings | 480 | `HistoricalAudit::MAX_PERIODS` | Refused with a sentence that names the number asked for |
| Periods worked out in one pass of it | 12 | `HistoricalAudit::BUDGET` | The next pass goes on |
| How deep a condition of a rule may be nested | 12 | `RuleExpression::MAX_DEPTH` | The rule cannot be saved |
| Parts of one condition | 200 | `RuleExpression::MAX_NODES` | The rule cannot be saved |
| Values in one list of a condition | 1,000 | `RuleExpression::MAX_SET_VALUES` | The rule cannot be saved |
| Records one rule may look at together | 500 | `RuleEvaluator::MAX_SET_MEMBERS` | The rule is not decided. It never answers from the first 500 |
| Rules in one file of a law pack | 300 | `PackFile::MOST_RULES` | The file is refused |
| Test cases of one rule | 40 | `RuleCases::MOST` | The rule cannot be saved |
| An official page that is fetched | 8 MB | `premier.legal.fetch.max_bytes`, `LEGAL_FETCH_MAX_BYTES` | It is not kept, and the source shows that it could not be read |
| Pages read in a day where law is looked for and no company asked | 400, at most 5,000 | `LawLimits::PAGES_A_DAY`, until it is set under Legal | The walks stop and go on the next day |
| What such pages may weigh in a day | 300 megabytes, at most 5,000 | `LawLimits::MEGABYTES_A_DAY`, until it is set under Legal | The same |
| Pages opened in the browser on such a day | 40, at most 500 | `LawLimits::RENDERS_A_DAY`, until it is set under Legal | The page is noted as one that needs a browser |
| Free searches on such a day | 30, at most 300 | `LawLimits::SEARCHES_A_DAY`, until it is set under Legal | No further search that day |
| Pages of one walk for one place and one subject | 40, at most 200 | `LawLimits::PAGES_A_WALK`, until it is set under Legal | The walk ends and says how far it came |
| Sites of public bodies read in one walk | 5 | `Discoveries::SITES` | The others are named as not reached, and come first in the next walk |
| New pages read in one walk | 12 | `Discoveries::READ_AT_ONCE` | The walk says how many it left, and the next one goes on with those nobody tried |
| Steps by which a page that could not be kept is left alone for longer: 3, 7, 14, 30 and 60 days | 5 | `Discoveries::LEFT_ALONE` | It is tried again behind those nobody tried, and every 60 days in the end |
| Tries after which a site that gives nothing counts as walked for a subject | 3 in 30 days | `Discoveries::TRIES` | The legal officer goes on to a search, where one is allowed |
| Days before a place is walked again | 7, at most 90 | `LawLimits::DAYS_BETWEEN_WALKS`, until it is set under Legal | It is not walked before |
| Places walked in one night | 5, at most 50 | `LawLimits::PLACES_A_DAY`, until it is set under Legal | The next ones come the next night |
| Days between two looks at a page kept as observed | 3, at most 60 | `LawLimits::DAYS_BETWEEN_LOOKS`, until it is set under Legal | It is not looked at before |
| Sources looked at in one hour | 25 | `premier.legal.monitoring.batch_size`, `LEGAL_MONITORING_BATCH_SIZE` | The rest comes in the next hour, the one that waited longest first |
| How often one source is looked at | 24 hours | `premier.legal.monitoring.recheck_hours`, `LEGAL_MONITORING_RECHECK_HOURS` | It is due again |
| Reviewed research about a country that the strategic center calls something clear on | 365 days | `premier.legal.research_current_days`, `LEGAL_RESEARCH_CURRENT_DAYS` | It is told with its day, as partly known, and nothing is called clear on it |
| Shortest pause before this platform asks an authority's system about a filing again | 1 hour | `FilingSubmissions::ASKED_AGAIN_AFTER` | Each pause is as long as the filing has waited so far, and never shorter than this |
| Longest such pause | 24 hours | `FilingSubmissions::ASKED_AGAIN_WITHIN` | The pauses grow no further. It is asked once in this time until there is a decision |
| Between two readings of one source when somebody asks for it | 2 minutes | `ReadOnRequest::MINUTES_BETWEEN` | Refused with a sentence |
| Readings of official texts the legal officer begins in one run, and searches for where a law is published | 2 of each | `LawCoverage::BEGUN_AT_ONCE` | The rest is left for its next run, which says how many |
| Pages kept from one search for where a law is published | 20 | `KeptPages::AT_MOST` | The rest is counted and not kept |
| Searches of the web a spending limit has to cover before one question is asked | 5 | `PublicWebSearch::SEARCHES_FOR_OFFICIAL` | The question is not asked. What the provider charges is what counts afterwards |
| Rows in one file of records | 500 | `RecordsFile::MOST_ROWS` | The whole file is refused and nothing is written |
| Size of such a file | 5 MB | `EntityIntakeController::LARGEST_KILOBYTES` | Refused with a sentence |
| Lines in one file of ledger entries | 20,000 | `EntriesFile::MOST_LINES` | The whole file is refused and nothing is written |
| Size of such a file | 10 MB | `EntityBooksController::LARGEST_KILOBYTES` | Refused with a sentence |
| Records in one list of what is on its way into a company's own books | 100 | `BookRecordsController::MOST` | The oldest are shown first, and the page says that there are more |
| Accounts offered when an entry is typed | 300 | `OwnBooks::MOST_ACCOUNTS` | The form says how many there are. One that is not in the list is typed by its name |
| Entries out of files shown under one month | 200 | `EntityEntriesController::LINES_SHOWN` | The latest are shown, and the page says how many there are |
| Days in one statement or check of a company's own books | 3 years | `EntityStatementsController::LONGEST_YEARS` | Refused with a sentence |
| A workbook once it is unpacked | 100 MB | `TableFile::MOST_UNPACKED` | Refused with a sentence |
| Rows in one sanctions list | 100,000 | `SanctionsLists::MOST_ROWS` | The whole list is refused |
| The files of one filing taxonomy, together | 24 MB | `TaxonomyLibrary::MOST_BYTES` | The file that crosses it is refused |
| The schemas of one layout an authority asks for, together | 8 MB | `LayoutLibrary::MOST_BYTES` | The same |
| Documents of one period compared between two companies | 2,000 | `IntercompanyLedgers::MOST_ROWS` | No comparison is given; a shorter period is asked for |
| Pairs of documents settled at once | 200 | `MatchDesk::MOST_AT_ONCE` | Refused with 422 |
| Documents without a counterpart shown at once | 300 | `LeftAlone::MOST` | A shorter period shows the rest |
| Longest period in which counterparts are looked for | 370 days | `MatchFinder::LONGEST_DAYS` | Refused with a sentence |
| A room of documents for somebody outside | 180 days | `premier.legal.data_rooms.longest_days`, `LEGAL_DATA_ROOM_LONGEST_DAYS` | A later day cannot be chosen |
| Copies of one paper such a room gives | 100 | `DataRooms::MOST_DOWNLOADS` | More cannot be chosen; when the chosen number is reached, the paper is no longer given |
| Dots of a picture such a room gives | 64,000,000 | `PaperFitness::MOST_DOTS` | It cannot be put in a room, and a sentence asks for a smaller copy. One that is in a room already is not given |
| One part of a PDF such a room gives, once it is unpacked | 64 MB | `Packing::MOST` | The same |
| Access of an adviser from outside | 366 days | `premier.legal.access.advisor_max_days`, `LEGAL_ADVISOR_ACCESS_MAX_DAYS` | A later day cannot be chosen |
| An invitation to an adviser | 7 days | `premier.legal.advisers.invitation_days`, `LEGAL_ADVISER_INVITATION_DAYS` | The link no longer works |
| An exception from a guardrail | 168 hours | `premier.legal.guardrails.override_max_hours`, `LEGAL_GUARDRAIL_OVERRIDE_MAX_HOURS` | It ends, and the guardrail holds again |
| Leave to correct something first | 720 hours | `premier.legal.guardrails.correction_max_hours`, `LEGAL_GUARDRAIL_CORRECTION_MAX_HOURS` | The same |
| An emergency release | 24 hours | `premier.legal.guardrails.emergency_max_hours`, `LEGAL_GUARDRAIL_EMERGENCY_MAX_HOURS` | The same |
| How long a refusal stands | 24 hours | `premier.legal.guardrails.refusal_stands_hours`, `LEGAL_GUARDRAIL_REFUSAL_STANDS_HOURS` | Until then the same request meets the same refusal and nobody is asked again. After it, somebody is |
| How long the same answer to the same person is not written down again | 60 minutes | `premier.legal.guardrails.quiet_minutes`, `LEGAL_GUARDRAIL_QUIET_MINUTES` | It is written again |
| Years in one check of the whole books | 40 years | `BooksSweep::MAX_YEARS` | Refused with a sentence |

How much law and how many papers the search looks through has no ceiling. It finds them through an index
in the database, so it grows more slowly than they do. A year's evidence package has no ceiling of its own:
it is held to the rows of a package in section 2.

Notices have ceilings that keep one bad night from becoming a thousand messages:

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Records one kind of notice looks at in one run | 200 | `premier.notifications.detector_row_limit`, `PREMIER_DETECTOR_ROW_LIMIT` | The rest is not told, now or later. The run and the log say that there was more |
| How old something may be to be told | 48 hours | `premier.notifications.max_event_age_hours` | No notice. It is still on its page |
| Before a notice nobody took on is sent again | 48 hours | `premier.notifications.escalate_after_hours`, `NOTIFICATIONS_ESCALATE_AFTER_HOURS` | It is sent once more, to the people who can act on it, and never a third time. What is still open after its day is asked about again under a notice of its own: once a week for a month, then every 30 days |

## 10. The server in front

These are in the files of `infrastructure/`, and an installation built another way has its own.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Size of one request | 12 MB | `client_max_body_size` in `infrastructure/nginx/premier.conf` | 413 from the web server, before the program sees it |
| The same in PHP | 12 MB | `post_max_size` in `infrastructure/php/php.ini` | Refused |
| Size of one file in it | 12 MB | `upload_max_filesize` in `infrastructure/php/php.ini` | Refused |
| Time for one request | 120 seconds | `fastcgi_read_timeout` in `infrastructure/nginx/premier.conf` | 504 |
| The same in PHP | 120 seconds | `max_execution_time` in `infrastructure/php/php.ini` | The request is ended |
| Requests worked on at the same time | 12 | `pm.max_children` in `infrastructure/php/www.conf` | The next one waits |
| Memory of one request | 512 MB | `memory_limit` in `infrastructure/php/php.ini` | The request fails and is recorded as a fault |

A file larger than 12 MB never reaches the program, whatever the sections above allow. That concerns only
a recording, and one of two minutes is far smaller.

What is not finished yet lies in memory: an upload on its way in, a page that is printed, a package that
is put together. Each container of the application has 1 GB for it (`tmpfs` in
`infrastructure/docker-compose.prod.yml`), which is taken only as far as something lies there. What does
not fit is not made, and says so.

## 11. Reading the public web

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| A public page that is read | 4 MB | `premier.research.max_bytes`, `RESEARCH_MAX_BYTES` | The connection is closed and the page is refused as too large |
| A public paper that is read, where the reader was told to look for one | 8 MB | `premier.research.max_document_bytes`, `RESEARCH_MAX_DOCUMENT_BYTES` | It is not read, and the page that names it says why |
| Waiting for such a page, all its redirections together | 20 seconds | `premier.research.timeout_seconds`, `RESEARCH_TIMEOUT_SECONDS` | The reading failed, and says so |
| Redirections it follows | 5 | `premier.research.max_redirects` | The same |
| Tries after a connection that broke or an error of the server | 1 | `premier.research.retries` | The reading failed, and the host is left alone for a while |
| Between two requests to one host | 3 seconds | `premier.research.seconds_between`, `RESEARCH_SECONDS_BETWEEN` | The work waits. A robots file or a person can ask for longer, not for less |
| Waiting for a turn at a host | 10 seconds | `premier.research.longest_wait` | The page is told as paused and is asked for at another time |
| Pages asked of one host in a day | 300 | `premier.research.pages_a_day`, `RESEARCH_PAGES_A_DAY` | Nothing more is asked of it that day. A person can set another number for a host |
| Pages of one of our own sites in one round, beside its first | 46 | `SiteWalk::MOST` | Nothing more is read of it that week, and the site says that it was not gone through whole |
| Looks at single pages of a site | 400 days | `PresenceAtWork::KEPT_DAYS` | Older ones are deleted. What was found and the scores stay |
| Rows of statistics of a channel in one file | 5,000 | `ChannelController::MOST_ROWS` | The whole file is refused and nothing is written |
| How long a robots file is believed | 24 hours | `premier.research.robots_hours` | It is asked for again before the next page |
| Errors in a row before a host rests | 5 | `premier.research.breaker_failures` | It rests, and one request is tried after the rest |
| The first such rest | 60 minutes | `premier.research.breaker_minutes` | Each further error doubles it, up to a day |
| Words kept of one page | 200,000 characters | `premier.research.max_wording` | The rest is left out, and the page says that it was longer |
| Addresses kept of one page | 300 | `premier.research.max_links` | The rest is left out, those of its own site come first. A walk through a site map or a feed that names more says that it was not read whole |
| Words kept round one fact | 300 characters | `premier.research.excerpt_length` | They are cut. A page that asks for less gets less |
| Facts read out of one page | 1,000 | `Facts::AT_MOST` | The rest is left out |
| Marks read between the words of one page | 20,000 | `SchemaTree::MOST_MARKED` | The rest is left out, and the page says that a part of it was not read |
| Things those marks describe | 2,000 | `SchemaTree::MOST_THINGS` | The rest is left out, and the page says that a part of it was not read |
| How long the words of a page are kept after it was last seen so | 180 days | `premier.research.keep_days`, `RESEARCH_KEEP_DAYS` | The words go. The facts, their short excerpts and the mark of the text stay |
| How long it is kept that a skill was used in an office | 400 days | `premier.workforce.skill_uses_keep_days`, `WORKFORCE_SKILL_USES_KEEP_DAYS` | The line goes. What the skill left behind, a draft or a file, stays under its own rules |
| Opening a page in the browser | 20 seconds | `premier.research.render_seconds`, `RESEARCH_RENDER_SECONDS` | What stands by then is the page, marked as still loading, and where nothing does the reading failed. A page that holds the browser is ended 3 seconds later |
| Requests one page may make in the browser | 120 | `premier.research.render_requests` | The rest is refused, and the page is read as it stands |
| Site maps and feeds looked into for one walk through a site | 5 | `SiteFollower::MOST_LISTS` | The walk goes on along the links of the pages, and says that the lists of the site were not read whole |
| Words of one search | 200 characters | `Words::LONGEST` | The search is not made |
| Public lists looked through for one search | 12 | `PublicLists::MOST_LISTS` | The rest is not looked through, those for the country and the language come first |
| Lines translated of one page in one go | 60 | `Translations::MOST` | The rest is translated when it is asked again |
| How long the list of visits is kept | 90 days | `premier.research.visit_days` | Older lines are deleted at night |
| Months a goal is carried forward from | 24 | `GoalsMeasured::MONTHS_READ` | Older months are not looked at |
| Strategic plans side by side | 4 | `PlanMaterialController::MOST_SIDE_BY_SIDE` | The comparison is refused |
| How long a reading says how a goal of a plan stands | 45 days | `GoalProgress::READING_HOLDS_DAYS` | The goal is told as not known, with the day of the reading |

## 12. An employee of the workforce

A version of an employee may ask for less and never for more. Lowered here, a ceiling is lower at once for whoever was approved with more.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Work an employee does at once in one office | 3 | `premier.workforce.ceilings.at_once` | The next waits |
| How deep work is handed on from one employee to another | 3 | `premier.workforce.ceilings.depth` | It is not handed on, and the order says so |
| Pieces one order is divided into | 12 | `premier.workforce.ceilings.children` | The same |
| Attempts at one order | 3 | `premier.workforce.ceilings.attempts` | The order fails and is with a person |
| Time one attempt works | 900 seconds | `premier.workforce.ceilings.seconds` | The attempt ends |
| Public pages read for one order | 40 | `premier.workforce.ceilings.pages` | Nothing more is read for it |
| Tokens of a model for one order | 200,000 | `premier.workforce.ceilings.tokens` | No further call is made for it |
| The instructions of an employee | 4,000 characters | `TermsCheck::MOST_INSTRUCTIONS` | Refused with 422 |
| Departments that are open in one office | 40 | `DepartmentDesk::MOST` | The same |
| Calls to models and paid sources in one run | 40 | `premier.workforce.calls_of_a_run` | The run stops with what it has, and says so |
| A permission lent to an employee | 30 days | `premier.workforce.governance.grant_days` | It has to be asked for again |
| Requests looked at for what waits for one reader | 300 of an office | `ApprovalCenter::LOOKED_AT` | The oldest are told |
| Schedules of one office | 100 | `premier.workforce.schedules.of_an_office`, `WORKFORCE_SCHEDULES_OF_AN_OFFICE` | Refused with 422 |
| Schedules one AI employee has proposed and nobody has answered | 10 | `premier.workforce.schedules.proposals_of_an_employee` | It proposes no other until a person has answered one |
| How long a time that was missed is made up: of every day | 6 hours | `premier.workforce.schedules.worth_hours.day` | It is written down as missed, with its cause, and told, and never on another day |
| How long a time that was missed is made up: of every working day | 6 hours | `premier.workforce.schedules.worth_hours.workday` | It is written down as missed, with its cause, and told, and never on another day |
| How long a time that was missed is made up: of a week | 36 hours | `premier.workforce.schedules.worth_hours.week` | It is written down as missed, with its cause, and told |
| How long a time that was missed is made up: of a month | 72 hours | `premier.workforce.schedules.worth_hours.month` | It is written down as missed, with its cause, and told |
| How long a time that was missed is made up: of a quarter | 168 hours | `premier.workforce.schedules.worth_hours.quarter` | It is written down as missed, with its cause, and told |
| How long changes that are alike are joined | 10 minutes, none for what is critical | `premier.workforce.heard.settle_minutes` | They become one piece of work |
| Work made of one kind of change in an office | 6 in 24 hours, what is critical aside | `premier.workforce.heard.a_day`, `WORKFORCE_HEARD_A_DAY` | No more work is made of it that day; the change is kept with that reason, and an alarm tells |
| What was heard is kept | 90 days | `premier.workforce.heard.keep_days`, `WORKFORCE_HEARD_KEEP_DAYS` | It is forgotten; the work that came of it stays |
| Failures of one skill in a row before every office leaves it in peace | 5 | `premier.workforce.recovery.breaker.failures` | Work that rests on it comes back later |
| Within which they count | 20 minutes | `premier.workforce.recovery.breaker.minutes` | Older ones are forgotten |
| How long it is left in peace | 15 minutes | `premier.workforce.recovery.breaker.rest_minutes` | After the last failure it is asked again |
| Jobs that wait to read the books before the employees keep one place | 60 | `premier.workforce.runs.gives_way_to.sync` | Runs that go on are not cut off; new ones wait |
| Jobs that wait to send notices before the employees keep one place | 200 | `premier.workforce.runs.gives_way_to.notifications` | Runs that go on are not cut off; new ones wait |
| Jobs that wait to write files before the employees keep one place | 20 | `premier.workforce.runs.gives_way_to.exports` | Runs that go on are not cut off; new ones wait |
| Jobs that wait for the pages before the employees keep one place | 100 | `premier.workforce.runs.gives_way_to.default` | Runs that go on are not cut off; new ones wait |
| Times told of the days ahead | 400 | `SchedulesController::MOST_TIMES` | The answer says that it is not all |
| How long a result that was paid for is given again | 12 hours | `premier.workforce.kept_result_hours` | It is worked out anew. It is also when the books, the day or the rights are others |
| Real use before a month is looked ahead to | 7 whole days | `Outlook::LEAST_DAYS` | No figure is given, and the page says why |
| Calls paid for in that time | 10 | `Outlook::LEAST_CALLS` | The same |
| Whole days it looks back on | 28 | `Outlook::DAYS` | What is older is not looked at |
| Seconds until a page asks what changed in an office where somebody works | 5 | `premier.workforce.picture.poll_busy` | It is asked later. A page that is hidden does not ask |
| The same where nobody works | 20 | `premier.workforce.picture.poll_quiet` | The same |
| How long whoever handed in work is shown so | 10 minutes | `premier.workforce.picture.handed_in_minutes` | They are shown as available |
| How long what a page was given last is remembered | 10 minutes | `premier.workforce.picture.known_minutes` | The page is told to ask for the office anew |
| Events told at one asking | 200 | `premier.workforce.picture.events` | The same |
| Offices side by side on the table of the group, and in the control tower | 12 to a page | `premier.workforce.picture.houses` | The next page is asked for |
| A form that an advice opened leads back to it for | 24 hours | `AdviceTaken::NOTE_HOURS` | What is done later stands by itself and is not said to come of the advice |
| Tasks of one list asked about at once: who of the workforce has them | 100 | `WhoWorksOn::MOST_TASKS` | The server refuses more; the pages ask for the first hundred |
| Floors of the house of an office | 12 | `LayoutPlanner::FLOORS` | Whoever finds no desk stands in the lists, and whoever arranges is told |
| Desks in the house of an office | 300 | `LayoutPlanner::PLACES` | The same |
| Rooms on a floor somebody arranges | 20 | `LayoutBody::ROOMS` | The draft is refused in words |
| Pieces in a room somebody arranges | 120 | `LayoutBody::PIECES` | The draft is refused in words |
| Length and depth of a house somebody arranges | 40 m | `LayoutBody::LONG` | The draft is refused in words |
| Days a room stands empty before it is given back | 30 | `LayoutPlanner::EMPTY_DAYS` | The room goes, never one kept by hand |
| Rooms an office keeps to use them again | 60 | `RoomSetDesk::MOST` | One has to be removed first |
| People and employees of the past shown with an organisation | 100 each | `OrganisationController::FORMER` | The latest are shown, and how many there are is said |
| Employees named beside a task, decision or specialist | 12 | `WhoWorksOn::MOST` | The first are shown |
| Counted before a share is given for a measure | 20 | `QualityRules::LEAST_COUNTED` | The counts are shown and no share. An office may ask for more, or for no less than ten |
| Cases of a kind before a model is called good enough for it | 30 | `ModelFit::LEAST_CASES` | It says that it cannot say |
| How long an evaluation of a model speaks for it | 180 days | `ModelFit::MOST_DAYS` | The same |
| Results asked to be looked at again in one going over | 25 in an office | `Auditing::AT_ONCE` | The rest waits for the next hour |
| How long finished work can still be drawn | 14 days | `Auditing::DAYS` | It is not drawn any more |
| Findings in one review | 20 | `GiveReviewRequest::MOST_FINDINGS` | Refused with 422 |
| Days one page of performance reads | 731 | `PerformanceRequest::MOST_DAYS` | Refused with 422 |

## 13. Statements and tables brought by hand

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Size of a statement or table | 12 MB | `Ceiling::LARGEST_BYTES` | Refused with 422 before it is read |
| Rows in it | 250,000 | `Ceiling::MOST_ROWS` | It is refused as a whole, never cut |
| Columns in it | 200 | `Ceiling::MOST_COLUMNS` | The same |
| Characters in a cell | 32,767 | `Ceiling::LONGEST_CELL` | The same |
| Depth of JSON or XML | 24 | `Ceiling::DEEPEST` | The same |
| How long one reading of it takes | 240 s | `Ceiling::MOST_SECONDS` | It stops with its reason and can be gone on with |
| Files of a company that wait for a decision | 20 | `Imports::MOST_WAITING` | Refused with 422 until one is taken in or let go |
| How long a file is kept that nobody took in | 60 minutes | `ForAWhile::MINUTES` | It is deleted. What was found in it stays in the history |
| How long a file is kept while it is being taken in | 24 hours | `Imports::HOURS_WHILE_TAKING` | The same |
| Lines left out that are kept with their reason | 5,000 | `Takes::REFUSED_KEPT` | They are counted and no longer listed |

## 14. Reading the sources of the connectivity center

What a provider allows in a second and in a day stands with its connector, and is kept to as well.
One account is asked by one reading at a time, and what is new goes before what is past.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Readings under way at once | 3 | `horizon.defaults.supervisor-connect.maxProcesses`, `CONNECT_READINGS_AT_ONCE` | The next waits |
| Readings of one company at once while others wait | 2 | `premier.connect.of_a_company`, `CONNECT_READINGS_OF_A_COMPANY` | The other company goes first |
| Seconds a reading keeps its turn | 45 seconds | `premier.connect.slice_seconds` | It goes back to the end of the line and on from its last page |
| Pages a reading takes in one turn | 40 | `premier.connect.slice_pages` | The same |
| A reading nobody hears of | 240 seconds | `premier.connect.lease_seconds` | Another worker takes it up where it was, and the one before writes nothing more |
| Tries at a provider that fails | 8 | `premier.connect.tries` | The reading ends as it is, partial or failed, and says why |
| Tries where a page for people, nothing or half an answer came | 4 | `Runner::STUMBLES` | The same. The past goes on from that page six hours later |
| First wait before the next try | 60 seconds | `premier.connect.pause_seconds` | Each wait is twice as long as the one before |
| Longest wait between two tries | 3,600 seconds | `premier.connect.longest_pause_seconds` | The wait grows no more |
| Waiting for a provider that says "too fast", or for a report that is not ready | 36 hours | `premier.connect.wait_hours` | The reading ends as it is and says why |
| What the reading of the past takes of a day's quota | 60 % | `premier.connect.past_of_a_day` | It waits for the next day. What is new goes on |
| Numbers a carrier turns down one after the other before the first answer | 5 | `Reader::MOST_TURNED_DOWN` | The reading ends: the right does not reach. One turned down between others is laid aside |
| Days that are compared to find what is gone at the source | 35 days | `premier.connect.compare_days` | What is older is compared when somebody asks |
| Rows that may be missing from a short list before it is doubted | 3 | `Gone::VERY_FEW` | Where they are more than half of what stood here, none is marked as gone until somebody confirms it |
| Rows that may be missing from a long list before it is doubted | 25 | `Gone::FEW` | The same, where they are more than a fifth of what came |
| Between two readings of everything that were made for a new mark | 12 hours | `Ending::FRESH_HOURS` | The stream stands until somebody looks |
| Between two such comparisons | 7 days | `premier.connect.compare_every_days` | The next one is due |
| Hours after a page came in which a person can say that it was right | 24 | `Proof::HOURS` | A page is asked for once more |
| Readings and moves told in a diagnosis | 10 | `Diagnosis::LAST` | The latest are told |
| Readings put into the line in one minute | 200 | `Due::AT_ONCE` | The rest is put there in the next, the longest waiting first |
| Refused rows kept of one page | 200 | `Refusals::OF_A_PAGE` | The others are counted and not kept one by one |
| Refused rows asked for again at once | 100 | `PlayRefusedRequest::MOST_ROWS` | Refused with 422 |
| A report the provider makes first, unpacked | 128 MB, or less where the manifest says so | `Made::MOST_BYTES` | It is refused as a whole, and the reading says so |
| The same as it comes, packed | 32 MB | `Made::MOST_PACKED` | Refused as a whole |
| How many times larger it may become than it came | 200 | `Made::MOST_TIMES` | Refused as a whole |
| Up to which size nobody asks how many times larger it became | 1 MB | `Made::SMALL` | The row above holds from there on |
| The longest a manifest may let one report be waited for | 1,440 minutes | `Made::LONGEST_MINUTES` | The reading stands still and says why |
| Time to fetch one | 120 seconds | `Line::SECONDS_TO_FETCH` | The reading tries again as with any answer that does not come |

## 15. Messages of providers, and what happened

A message is at most a reason to look at the source. Who sends too many is asked to come back, and no reading is lost by it.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| One message | 1 MB | `premier.hub.most_bytes` | Turned away with 413 before it is read |
| Messages at one address in a minute | 3,000 | `premier.hub.of_a_door`, `HUB_MESSAGES_A_MINUTE` | Told to come back with 429 |
| Messages from one place on the internet in a minute, at all addresses | 12,000 | `premier.hub.of_an_address`, `HUB_MESSAGES_A_MINUTE_FROM_ONE_ADDRESS` | Told to come back with 429 |
| The same words under another number | 300 seconds | `premier.hub.same_words_seconds` | Looked at once in that time |
| The secret before, beside a new one | 48 hours | `premier.hub.secret_overlap_hours` | It ends. It ends at once where somebody else may know it |
| Messages or events one worker takes of a company at once | 50 | `premier.hub.slice` | Another company has its turn |
| Seconds of such a turn | 20 seconds | `premier.hub.slice_seconds` | The same |
| Workers on one company at once | 2 | `premier.hub.at_once_for_a_company` | Another company goes first |
| Work nobody hears of | 180 seconds | `premier.hub.lease_seconds` | Another worker takes it up, and the one before writes nothing more |
| Tries at one message, or at one who hears | 7 | `premier.hub.tries` | It is set aside and waits for a person. Nobody else waits for it |
| First wait before the next try | 20 seconds | `premier.hub.pause_seconds` | Each wait is longer than the one before |
| Longest wait between two tries | 10,800 seconds | `premier.hub.longest_pause_seconds` | The wait grows no more |
| The words of a message that was set aside | 14 days | `premier.hub.keep_words_days` | Taken away. That it came and why it failed stays |
| That a message came | 120 days | `premier.hub.keep_messages_days` | Taken away, but for the newest of each address |
| No message while readings find what one should have told | 6 hours | `premier.hub.quiet_hours` | Somebody hears of it |
| Events played again at once | 500 | `premier.hub.again_at_once` | Refused with 422 |

## 16. What belongs together and where it does not agree

Nothing here leaves money out of a figure. What is not tied is told as not tied.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Records of one kind shown on the way of the money | 20 | `TheWay::SHOWN` | The page says how many more there are |
| Records of one kind the way is followed on from | 200 | `TheWay::AT_ONCE` | The way goes on from the first of them. A payout of many orders is followed from the payout, order by order |
| Ties shown in one case | 50 | `CaseDesk::SHOWN` | The largest are shown, and the page says that there are more |
| Records offered to be tied by hand | 8 | `CaseDesk::TO_CHOOSE` | The nearest by amount and then by day are offered |
| Days a payout may take to its bank | 60 days | `WhatFollows::DAYS_TO_ARRIVE` | What comes later is tied by a person |
| Days around a payment its order is looked for by number | 120 days | `WhatFollows::DAYS_AROUND` | The payment stands as one without an order, and a person ties it |
| Days before an order something that only carries its number may lie | 10 days | `WhatFollows::DAYS_BEFORE` | It is asked and not tied. After the order it may be 120 days |
| Figures a reference of figures alone needs to say something by itself | 8 | `WhatFollows::FIGURES_THAT_SAY_LITTLE` | A shorter one is asked, unless the amount goes with it |
| Distance from the exchange rate of the day | 3% | `RateOfTheDay::NEAR` | What arrived is worth what it is at the rate of that day, and the rest is missed |
| Days around those looked at in which the amounts of a decision are worked out again | 180 days | `Shares::DAYS_AROUND` | They are worked out again when something of those days comes in |
| How far back the nightly look goes | 120 days | `Reconciling::NIGHTLY_DAYS` | Older days are gone over when something of them comes in |

## 17. How work runs

|---|---|---|---|
| Records a page reads by itself to go through the steps of a process | 4,000 | `Looks::AT_ONCE` | The process is read in the background, and the last answer is shown with its day |
| Minutes before a long log that moved is read again | 30 minutes | `Looks::REST` | The last answer is shown with its day meanwhile |
| Days before the first one asked about in which the beginning of a case is looked for | 90 days | `Looks::BACK` | A case that is older counts, and its length is not known |
| People a team needs to be shown by itself | 5 | `Template::LEAST_PEOPLE` | The page says how many teams are not shown |
| Cases on each side before what long ones share is told | 20 | `Causes::LEAST` | Nothing is told of what goes with them |
| Finished cases needed before a process stands out | 10 | `WhatStandsOut::LEAST` | It is described and not asked about |
| Share of the weights, of a hundred, that has to be known for a score | 50 | `OperationalScore::LEAST` | The parts are shown and no score |
| Hours an agreed time may have | 8,784 | `Definition::MOST_HOURS` | Refused with 422 |
| What may be said for and against one thought | 40 | `Hypotheses::MOST_SAID` | Refused with 422 |
| Things paid for by the month that are looked at together | 2,000 | `Rented::MOST` | The page says that there are more |

## 18. What selling comes to

A limit here says from when something is told. No figure is changed by it. Before the audit of selling finds anything it needs 1 to 20 orders, payments or pieces, by the kind of finding; the page says how many. A pair of articles is advised from 20 orders and 5 with both on. Prices up to 5% apart count as the same, and a fee is told once it rose by 0.2 points.

|---|---|---|---|
| How old a count of stock may be | 14 days | `CommercialAudit::STOCK_DAYS` | An older one is told as unknown |
| Customers of a month before their share is told | 10 | `ReturningCustomers::LEAST` | The share is left out, and the reason stands there |
| Months customers are followed for | 12 | `ReturningCustomers::MONTHS` | Later orders stand in the other figures |
| Articles among which pairs are looked for | 60 | `Basket::AMONG` | Those in most orders are taken: a rarer one never comes to enough |
| Orders before another country or store is proposed | 20 | `SoldElsewhere::LEAST_ORDERS` | Nothing is proposed |

## 19. What a company hangs on, and how things are done

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Days over which a share is worked out | 90 days | `HowMuch::DAYS` | A company with fewer days of figures has no share, and the page says so |
| Things whose amounts are worked out on one page | 50 | `HowMuch::MOST` | The heaviest come first |
| Share of the purchases from which a supplier is asked about | 5 percent | `Proposals::LEAST_OF_THE_PURCHASES` | Somebody can add a smaller one |
| Share by one of them that is called too much | 50 percent | `Weak::TOO_MUCH` | It is named as a weakness, and nothing is changed |
| Cases a procedure is held against | 5,000, the newest | `Conformance::CASES` | The page says that not all are counted |
| Steps read of one case | 500 | `CasesTold::STEPS_OF_ONE` | Later ones are not looked at |
| Letters of one passage of a procedure or its paper | 1,200 | `PartsOfAText::LETTERS` | A longer paragraph is cut at a sentence |
| Papers to choose from in a form | 200, the newest | `Papers::TO_CHOOSE` | Older ones are named in the archive |

## 20. Software, its services and what they cost

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Days a server is watched before it is called idle | 14 | `IdleResources::LEAST_DAYS` | It is told as not known |
| How busy an idle one is at most | 5 in a hundred | `IdleResources::BUSY_PERCENT` | It is in use |
| How long a service that nobody watches any more is still shown | 90 days | `Watched::KNOWN_FOR` | It is no longer on the page |
| Who began together, before their share is more than a hint | 30 | `StayingView::FEW` | The page says that they are few |
| Warnings and outages looked at | 300 | `Troubles::MOST` | The latest are taken |
| Items of one plan of a project | 200 | `ProposeProjectPlanRequest::ITEMS` | It is refused |
| Plans of projects on their page | 200 | `ProjectPlansController::MOST` | Those that wait and hold come first |
| Rules about whose a cost is on their page | 200 | `CostRulesController::MOST` | Those that wait and hold come first |

### Improvements, and money that seems to be missing

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| How long a bill or an order may stay unpaid before it can be suspected, where no day was agreed | 30 days | `WhatIsMissing::DAYS_UNTIL_PAID` | It is told as not late yet |
| How long after its period something may stay unbilled before it can be suspected | 7 days | `WhatIsMissing::DAYS_UNTIL_BILLED` | It is told as not late yet |
| How far back what is usually billed is read | 180 days | `WhatIsMissing::LOOKS_BACK` | Older bills say nothing of what is usual |
| How far back missing money is looked for each night | 120 days | `Leaks::LOOKS_BACK` | What was found before stays and is followed |
| Steps of one improvement on its page | 60 | `ImprovementTold::STEPS` | The latest are shown |
| Lessons on one page | 300 | `LearnedView::AT_MOST` | The latest are shown |
| What the center saw and nobody follows, for one company | 15 | `ImprovementsView::IDEAS` | The first are shown |

## 21. What contracts promise in numbers

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Prices taken in from one table for one price list | 20,000 | `PriceTable::MOST` | It is refused, and nothing is taken in |
| Steps of one rebate, bonus or service level | 12 | `Body::MOST_STEPS` | It is refused |
| Months looked back for what happened beside a term, where nobody asks for days | 3 | `WhatStandsOut::MONTHS` | Older ones are on the page of the term, for the days that are asked for |
| Days ahead for the days that come next | 120 | `TermDates::AHEAD` | Later ones stand in the calendar |
| How long before the days an order can have been placed that came in them | 365 days | `Bought::OLDER` | An older one is not counted where what came is counted |
| Orders written out under one figure | 200, the latest | `TermInWords::LINES` | How many there are is told beside them, and all of them count |
| Terms on their page | 300 | `TermsController::MOST` | Drafts and what holds come first |

## 22. The guardians of the connected areas

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Minutes a guardian may work in a day | 10, from 1 to 240 | `Guardians::MINUTES_A_DAY`, each company on the page of the guardian | It goes on the next day where it stood, and the page says so |
| Tasks it may open by itself in a day | 3, from 0 to 50 | `Guardians::TASKS_A_DAY`, the same way | The next one has its turn on one of the next seven days (`GuardLook::TASK_WAITS_DAYS`) |
| Hours nobody takes a matter before somebody else hears of it | 48 | `Together::HOURS`, each company on the page of the guardian over all | It is told once for each time the matter opens |
| The same, where it is critical | 12 | `Together::HOURS_WHERE_CRITICAL`, the same way | The same |
| Days between two matters that are laid beside each other | 35 | `Together::DAYS_APART` | They stand apart |
| Looks out of which it is told what a day costs | 10, the latest | `ADay::MEASURED_OVER` | Before the first it is told with `ADay::SECONDS_A_QUESTION`, 0.2 seconds a question |
| Matters of which somebody reads one part | 200, the latest | `InPart::AT_MOST` | Older ones are not in that list |
| Matters laid beside each other on the page | 200, the longest open | `GuardiansController::OPEN_AT_MOST` | The rest stands in the list of matters |
| Matters to begin with | 3 | `GuardiansController::BEGIN_WITH` | The rest stands in the list of matters |
| Days before it out of which a usual week is known | 63 days | `SalesFell::USUAL_OVER` | Older days are not asked |
| Days alike that a day needs to be judged | 3 | `SalesFell::ALIKE` | It is told as not known |
| Things of one matter that are judged each by itself: payouts, movements, warnings | 300 | `OverACompany::NAMED_AT_MOST` | It is judged as a sum, and is back once there is twice as much (`IncidentBook::ANOTHER_FROM`) |
| Days the fall of sales rests on, however few are looked at | 42 | `SalesFell::RESTS_ON` | A store that was not read for all of them holds the question |

## 23. What may come, and what if

Told on the pages called "What may come" and on the what-if page. The engines are in `Intelligence\Forecast`, `Intelligence\Response` and `Intelligence\WhatIf\Models`, what they are asked over in `Enterprise\WhatIf`.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Parts of one question: channels, articles, plans or suppliers | 12 | `Checked::MOST_PARTS` | It is refused with the reason |
| Levers whose weight is told beside each other | 8 | `Tried::MOST_LEVERS` | Those that move the most are told |
| Articles a question about the shop begins with | 30 | `CommerceGround::ARTICLES` | Those that sold the most are offered |
| Articles a question about supply begins with | 30 | `SupplyGround::ARTICLES` | Those that sold the most are offered |
| Kept scenarios on the page | 100 | `Desk::MOST` | One's own come first, then the latest |
| Weeks before an effect of advertising is learned | 13 | `Response::LEAST_WEEKS` | It is told as not known, with the weeks there are |
| How far the spend must have moved before | 30 in a hundred | `Response::LEAST_CHANGE` | It is told that the spend never changed |
| How much better than "no effect" it must be | 10 in a hundred | `Response::BETTER_BY` | No effect is told |
| Ups and downs of a spend that must be its own | 50 in a hundred | `Response::LEAST_OF_ITS_OWN` | It is told that it cannot be told apart from the others |
| What all that was learned may say of what was sold | 105 in a hundred | `WeeksOfAdvertising::MOST_OF_WHAT_WAS_SOLD` | None of it is taken |
| How far above the most and below the least that was ever spent it speaks | 25 in a hundred | `ScalingAdvice::BEYOND` | Nothing is said of more or of less than that |
| Weeks of advertising read | 52 | `WeeksOfAdvertising::WEEKS` | Older ones are left out |
| How much better than the simple method a forecast must be | 5 in a hundred | `Ahead::BETTER_BY` | No forecast is offered, and the page says so |
| Days waited before what came is counted | 3 | `WhatCame::DAYS_AFTER` | It is looked at the next night |
| How far what was done may be from what a scenario supposed | 10 in a hundred | `WhatCame::AS_GOOD_AS` | It is told beside what came and not counted |
| Forecasts counted for how often it was right | 26 | `WhatCame::LAST` | The latest are counted |
| Processes on the page of excellence that look ahead | 3 | `ExcellenceAhead::MOST` | The first ones that anything is known of are told |

## 24. What has no ceiling

Companies, legal entities, people and Odoo accounts. A fifth account shares a lane with another one, which
makes both slower and neither wrong. What the installation does as it grows is measured in
[`docs/v4/PERFORMANCE_RESULTS.md`](v4/PERFORMANCE_RESULTS.md).

## 24. The tower

Told on the first page of the center. The engines are in `Enterprise\Tower`, what the workforce adds in `Providers\Workforce`. Whatever is left out of a list, a critical matter never is: the critical ones are counted before anything is cut.

| What | Limit | Set by | When it is reached |
|---|---|---|---|
| Matters on the first page | 7 | `TodayView::NOW` | The rest is counted and stands on the page of alerts |
| Requests that wait, on the first page | 4 | `TodayView::OTHERS` | The rest stands on the page of decisions |
| Chances beside the areas | 4 | `AreasView::OTHERS` | The rest stands on the page of opportunities |
| Differences of money, and missing money, of one company | 200 each, the largest | `OfTheMoney::AT_MOST` | The rest is counted and named as left out |
| Notices looked through | 300, the latest | `OfTheNotices::AT_MOST` | It is said that there are more |
| Days of notices looked through | 30 | `OfTheNotices::DAYS` | Older ones stand among the notices |
| Matters of which somebody reads one part | 200, the latest | `OfTheGuardians::PARTS` | They stay counted among what is closed to the reader |
| Work of employees that waits or came to nothing | 100 | `WorkForTheCenter::AT_MOST` | The rest stands in the office |
| Requests of the center in the inbox | 100 | `RequestsOfTheCenter::AT_MOST` | The rest stands on the page of approvals |
| Days a matter can be put off | 90 | `AlertDesk::DAYS` | A later day is refused with the reason |
| Risks of the law, and gravest matters, on the page of risks | 25 | `RisksView::MOST` | The rest is counted |
| Opportunities and improvements on their page | 25 each | `ChancesView::MOST` | The rest is counted |
| Companies laid beside each other in one figure | 5 | `CompaniesView::BESIDE` | The others are in the table |
| Days a strategic health score holds in the score of a company | 45 | `EnterpriseHealth::STRATEGY_HOLDS_DAYS` | That side is told as not known |
| Days one score a day is worked out over | 30 | `HealthKeptDaily::DAYS` | - |
| Days of scores the course goes back | 365 | `HealthView::TREND_DAYS` | Older ones are kept and not drawn |
