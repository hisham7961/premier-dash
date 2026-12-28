<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Business presentation
    |--------------------------------------------------------------------------
    | Everything is stored in UTC. The business timezone is used for day/period
    | boundaries in every report, so "today" means today in Kuwait, not in UTC.
    */
    'app_name' => env('PREMIER_APP_NAME', 'Premier Dashboard'),

    'business_timezone' => env('APP_BUSINESS_TIMEZONE', 'Asia/Kuwait'),

    /*
    | The day the working week begins. Kuwait's starts on Saturday, so a weekly figure that
    | began on Monday would split the weekend across two buckets. Used for every weekly
    | aggregation, in PHP and in SQL alike, so the two cannot disagree.
    */
    'week_starts_on' => env('APP_WEEK_STARTS_ON', 'saturday'),

    'default_reporting_currency' => env('PREMIER_DEFAULT_REPORTING_CURRENCY', 'KWD'),

    /*
    |--------------------------------------------------------------------------
    | KPI build lock
    |--------------------------------------------------------------------------
    |
    | Every client polls on the same interval, so every cached dashboard view expires for
    | all of them at once. One request computes the view and the rest wait for it rather
    | than each repeating some fifty queries. The lock lasts longer than the slowest view
    | takes to build; the wait is the longest a request will hold off before answering by
    | itself, so a stuck builder slows nobody down past it.
    |
    */

    'kpi_build_lock_seconds' => (int) env('PREMIER_KPI_BUILD_LOCK_SECONDS', 30),

    'kpi_build_wait_seconds' => (int) env('PREMIER_KPI_BUILD_WAIT_SECONDS', 5),

    /*
    |--------------------------------------------------------------------------
    | Audit trail
    |--------------------------------------------------------------------------
    |
    | Every entry of the audit log carries a mark made with this key, and the marks are how a
    | changed or removed entry is found. Without one of its own it is derived from APP_KEY. A key
    | kept only here, and not in the database's backups, is what makes the check worth something
    | against whoever holds the database. When it is replaced, the old one goes into the list
    | below, or everything marked with it can no longer be checked.
    |
    */
    'audit' => [
        'seal_key' => env('AUDIT_SEAL_KEY'),
        'previous_seal_keys' => array_values(array_filter(explode(',', (string) env('AUDIT_PREVIOUS_SEAL_KEYS', '')))),
    ],

    /*
    |--------------------------------------------------------------------------
    | API contract
    |--------------------------------------------------------------------------
    |
    | A single integer that a shipped mobile build and this backend agree on. Bump
    | `contract` only for a change an existing client cannot survive — a field removed or
    | renamed, a type changed, an envelope reshaped. Adding a field is not a bump.
    |
    | Raise `oldest_supported_client` only when a build older than it would now be served
    | something it would misread. Every build between the two is served normally.
    |
    | The matching constant in the app is `Env.contract` (mobile/lib/core/env.dart).
    */
    'api' => [
        'contract' => 1,
        'oldest_supported_client' => 1,
    ],

    'supported_locales' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('APP_SUPPORTED_LOCALES', 'ar,en'))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    | A deliberate application mode, not a fallback. When on, every API response
    | carries meta.demo = true and the UI shows a permanent, non-dismissible
    | "Demo data" badge. Demo records live in the same tables but are produced
    | only by the demo seeder against a connection whose provider is 'mock'.
    */
    'demo_mode' => env('PREMIER_DEMO_MODE', true),

    /*
    |--------------------------------------------------------------------------
    | Money
    |--------------------------------------------------------------------------
    | Per-currency decimal places. Odoo is authoritative once currencies sync;
    | this is the fallback for currencies we have not seen yet.
    */
    'currency_decimals' => [
        'KWD' => 3, 'BHD' => 3, 'OMR' => 3, 'JOD' => 3, 'TND' => 3, 'LYD' => 3,
        'JPY' => 0, 'KRW' => 0, 'VND' => 0, 'CLP' => 0, 'ISK' => 0,
    ],
    'default_currency_decimals' => 2,

    // How far back a conversion may look for a rate before the KPI is reported
    // unavailable. We never fall back to a rate of 1.
    'fx_rate_tolerance_days' => 31,

    /*
    |--------------------------------------------------------------------------
    | Expensive sweeps
    |--------------------------------------------------------------------------
    | Two answers in this platform are whole-history sweeps rather than queries:
    | the seventeen insight detectors and the twenty-four mirror checks. Each is
    | cached by the class every caller goes through, and each takes a lock before
    | rebuilding so that an expiry met by a dozen readers at once produces one
    | sweep rather than a dozen. Measured cold on the V3 §48 benchmark at about
    | sixteen and four seconds; see docs/v3/PERFORMANCE_RESULTS.md.
    |
    | `lock_seconds` must outlast the slowest sweep, so a holder still working is
    | not overtaken; it is also how long a holder that died blocks others.
    | `wait_seconds` is how long a reader waits for that holder before giving up
    | and doing the work itself — a request never fails because of the lock.
    */
    'insight_build_lock_seconds' => 60,
    'insight_build_wait_seconds' => 8,
    'quality_build_lock_seconds' => 60,
    'quality_build_wait_seconds' => 8,

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    */
    'login' => [
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),
    ],
    'token_ttl_minutes' => (int) env('SANCTUM_TOKEN_TTL_MINUTES', 10080),
    'admin_reauth_window_minutes' => (int) env('ADMIN_REAUTH_WINDOW_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Exports
    |--------------------------------------------------------------------------
    */
    'exports' => [
        // Left empty on purpose: ReportWriter::browser() looks for Chromium or Chrome
        // where this machine actually keeps it. Set CHROMIUM_BINARY to pin an exact path,
        // and the search is skipped — a pinned path that is not there is an error, not a
        // hint to go looking somewhere else.
        'chromium_binary' => env('CHROMIUM_BINARY'),
        'disk' => env('EXPORT_DISK', 'local'),
        'retention_hours' => (int) env('EXPORT_RETENTION_HOURS', 48),
        'max_rows' => (int) env('EXPORT_MAX_ROWS', 100000),
        // The rows of all the tables of one package together. Larger than the line above because a
        // package names every Odoo record a year's figures rest on, one to a row, and nobody can
        // choose a shorter period for it.
        'package_max_rows' => (int) env('EXPORT_PACKAGE_MAX_ROWS', 500000),
        // A range longer than this goes to the queue instead of being built inside the
        // request. Ninety-three days is a quarter: the ordinary export, which finishes in
        // under a second and should not make the reader wait for a worker to pick it up.
        // Five years of invoice lines is not that, and a web request is the wrong place to
        // find out. Replaces a `sync_threshold_rows` setting that said exports above 2,000
        // rows were queued; nothing read it and nothing was queued.
        'inline_days' => (int) env('EXPORT_INLINE_DAYS', 93),

        /*
         * The same for a file of the compliance registers, which has no range: up to this many lines
         * are written while their reader waits, and more go to a worker.
         */
        'inline_rows' => (int) env('EXPORT_INLINE_ROWS', 3000),
        // How long a queued export may run before it is stopped and says so. Below the
        // worker's own timeout on purpose, so the limit that fires is the one that can
        // explain itself in the export history.
        'budget_seconds' => (int) env('EXPORT_BUDGET_SECONDS', 600),
        // How long the request that asked for a queued export waits for it before answering
        // 202 and letting the client poll. Long enough to cover a worker that is idle and
        // picks the job up at once, short enough not to be a timeout of its own.
        'inline_wait_seconds' => (int) env('EXPORT_INLINE_WAIT_SECONDS', 3),
        // The queue a worker actually reads. `config/horizon.php` provisions `exports`; this
        // default said `reports`, a queue no supervisor there has ever listed, so every export
        // that took the asynchronous path was accepted with 202 'queued' and then neither ran
        // nor failed — no log line, nothing in `failed_jobs`, and the row deleted 48 hours
        // later by `premier:prune-exports`. `tests/Architecture/QueueNameTest` now checks every
        // job's queue against the provisioning plan, so the two cannot drift apart again.
        'queue' => env('EXPORT_QUEUE', 'exports'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    */
    'analytics' => [
        // How many rows the currency-converting path may fold in PHP before the engine
        // refuses the question instead. Null keeps AnalyticsQuery::MAX_FOLD_ROWS, which was
        // measured on one machine and says so; raise it on faster hardware, lower it if a
        // slow answer is worse here than no answer. This is not the number of rows a result
        // may have — that is AnalyticsQuery::MAX_GROUPS and it is part of the API contract.
        'max_fold_rows' => env('PREMIER_ANALYTICS_MAX_FOLD_ROWS') === null
            ? null
            : (int) env('PREMIER_ANALYTICS_MAX_FOLD_ROWS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        // null: nothing is sent, the in-app record is the whole delivery (the default, and
        // what runs until the owner creates a Firebase project). log: write what would have
        // been sent, for development. fcm: Firebase Cloud Messaging, which also carries iOS
        // through an APNs key uploaded to the Firebase console.
        'push_driver' => env('PUSH_DRIVER', 'null'),
        'fcm_enabled' => env('FCM_ENABLED', false),
        'fcm_project_id' => env('FCM_PROJECT_ID'),
        'fcm_service_account_path' => env('FCM_SERVICE_ACCOUNT_PATH'),
        // During an initial or backfill sync, event notifications are suppressed
        // so the owner is not buried under thousands of historical alerts.
        'suppress_during_initial_sync' => true,
        // Events older than this are never notified about, even on first sight.
        'max_event_age_hours' => 48,
        // How long a delivered notification is kept. It holds a figure and often a
        // counterparty's name, so it is not an audit record to keep for ever — the audit log
        // is. Read notifications go at this age; unread ones are given four times as long,
        // because an owner back from leave should still find what happened while they were
        // away. Zero keeps everything.
        'retention_days' => (int) env('NOTIFICATION_RETENTION_DAYS', 90),
        // The most rows one detector reads in a pass. A ten-minute window normally holds a
        // handful, so this only applies after an outage or a bulk re-sync — and a pass that
        // reaches it says so in its result and in the log, because the window moves on
        // whether or not everything in it was read.
        'detector_row_limit' => (int) env('PREMIER_DETECTOR_ROW_LIMIT', 200),
        'default_quiet_hours' => ['start' => '22:00', 'end' => '07:00'],
        // Alerts by e-mail, once a mail service that actually sends is configured in
        // config/mail.php. Off, and the `log` mailer is not counted as one: a person must not be
        // able to choose a channel that reaches nobody.
        'email_enabled' => (bool) env('NOTIFICATIONS_EMAIL_ENABLED', false),
        // How long a legal notice may go unanswered before the people who can act are told again.
        'escalate_after_hours' => (int) env('NOTIFICATIONS_ESCALATE_AFTER_HOURS', 48),
        // How much notice to give on an expiring lot when no threshold rule covers it.
        // Matches the schema default on inventory_thresholds.expiry_warning_days, so a
        // product with a rule and one without are judged by the same number until the
        // owner changes one of them.
        'expiry_fallback_days' => (int) env('PREMIER_EXPIRY_FALLBACK_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Core
    |--------------------------------------------------------------------------
    |
    | Only the parts that belong to the machine rather than to the owner's choices.
    | Which providers are approved, which models are enabled and what the budget is
    | all live in the database behind `ai.manage`, because they are decisions and not
    | configuration.
    */
    'ai' => [
        /*
         * How long one answer may take, end to end, before the loop stops asking for more.
         *
         * The loop was bounded by turns and by tool calls but not by the clock: six turns at a
         * sixty-second read timeout is three hundred and sixty seconds of gateway time alone,
         * against nginx's `fastcgi_read_timeout 120s`. The reader got a 504 and the application
         * never learned that anything had gone wrong, so the money was spent, the turn was
         * recorded, and nobody was told (AIA-01).
         *
         * Ninety seconds, deliberately under nginx's hundred and twenty, so the answer that
         * comes back is this application's own sentence about running out of time rather than
         * a gateway error page. A turn is never *started* unless its read timeout fits inside
         * what is left.
         */
        'answer_deadline_seconds' => (int) env('AI_ANSWER_DEADLINE_SECONDS', 90),

        /*
         * How long a question waits inside its request for the answer to the one before it in the same
         * conversation. Together with its own answer it has to end before nginx does. Past that it is refused
         * without having been asked, and the clients put it again.
         */
        'turn_wait_seconds' => (int) env('AI_TURN_WAIT_SECONDS', 20),

        /*
         * The longest answer a model is asked for, in its own tokens: some two thousand words of
         * English and half that of Arabic. Always sent, because the money held for a call is worked
         * out from it, and a call that may write without end cannot be held for. An answer that
         * reaches it is shown and says that it was cut short.
         */
        'answer_max_tokens' => (int) env('AI_ANSWER_MAX_TOKENS', 3000),

        /*
         * The circuit breaker: when to stop asking a gateway that has stopped answering.
         *
         * Timeouts bound one call and nothing bounded the tenth. Four consecutive health
         * failures — unreachable, timeout, gateway error, provider outage — pause calls for a
         * minute, and the first call after that minute is a trial: if it fails too, the pause
         * returns at once (GW-03). A rate limit is not counted; it is a healthy gateway
         * saying "not so fast", and `retry-after` already says how long to wait.
         */
        'breaker' => [
            'enabled' => (bool) env('AI_BREAKER_ENABLED', true),
            'failures' => (int) env('AI_BREAKER_FAILURES', 4),
            'cooldown_seconds' => (int) env('AI_BREAKER_COOLDOWN_SECONDS', 60),
            'window_seconds' => (int) env('AI_BREAKER_WINDOW_SECONDS', 120),
        ],

        'attachments' => [
            // Private disk. Nothing uploaded here is ever served from a public path:
            // the only way back out is the download route, behind the reader's own
            // ownership check.
            'disk' => env('AI_ATTACHMENT_DISK', 'local'),

            // Where ClamAV listens, as host:port. Empty, as shipped, means that nothing looks at a
            // file and every screen says so. With an address every file is held until the scanner
            // has looked at it, so an address nobody answers at holds them all. The file goes there
            // as it is, so a host outside a private network is sent none, and holds them all too.
            'clamav' => [
                'address' => env('CLAMAV_ADDRESS', ''),
                // How long an upload waits for the answer. What takes longer is held and looked at
                // by `premier:scan-files`, which has more time.
                'seconds' => (int) env('CLAMAV_SECONDS', 30),
            ],

            // Words read off photographs and scanned pages by Tesseract, on this server. It works where
            // the programs and both languages are installed, as they are in the production image; where
            // they are not, or this is false, every screen says that a picture is kept and not read.
            'recognition' => [
                'enabled' => (bool) env('TEXT_RECOGNITION', true),
                // Of one file. What lies beyond is said to be unread.
                'max_pages' => (int) env('TEXT_RECOGNITION_MAX_PAGES', 50),
                'page_seconds' => (int) env('TEXT_RECOGNITION_PAGE_SECONDS', 60),
                // For one file in all. No more than 840 count, so that the job reading it ends by itself.
                'seconds' => (int) env('TEXT_RECOGNITION_SECONDS', 600),
            ],

            'max_bytes' => (int) env('AI_ATTACHMENT_MAX_BYTES', 10 * 1024 * 1024),
            'max_per_conversation' => (int) env('AI_ATTACHMENT_MAX_PER_CONVERSATION', 20),
            'max_per_question' => (int) env('AI_ATTACHMENT_MAX_PER_QUESTION', 4),
            // Kept in the database so the reader can see what was read out of their file.
            'max_text_characters' => (int) env('AI_ATTACHMENT_MAX_TEXT_CHARACTERS', 200000),
            // Handed to a model, per file, per answer — much smaller, and when it bites
            // the answer says so rather than quietly reading the first page only.
            'max_model_characters' => (int) env('AI_ATTACHMENT_MAX_MODEL_CHARACTERS', 12000),
            'max_rows' => (int) env('AI_ATTACHMENT_MAX_ROWS', 5000),
            'max_columns' => (int) env('AI_ATTACHMENT_MAX_COLUMNS', 64),
            'max_pages' => (int) env('AI_ATTACHMENT_MAX_PAGES', 200),

            // A PDF stream is zlib data, and zlib compresses a run of identical bytes at
            // better than a thousand to one. Without a ceiling, a ten-megabyte upload can
            // inflate to ten gigabytes and take the worker with it (DOC-01).
            'max_inflated_stream_bytes' => (int) env(
                'AI_ATTACHMENT_MAX_INFLATED_STREAM_BYTES',
                32 * 1024 * 1024,
            ),
        ],

        'voice' => [
            // Spoken questions go to Premier's own gateway rather than to the browser's or
            // the handset's recogniser, because those ship the audio to a third party the
            // outbound policy never approved. Answers are read aloud on the device, where
            // nothing leaves it at all.
            //
            // Nothing is retained: the recording is streamed from the request's temporary
            // file and never written to a disk of ours.
            'max_bytes' => (int) env('AI_VOICE_MAX_BYTES', 25 * 1024 * 1024),
            // A spoken business question is seconds long. The ceiling exists so a phone left
            // recording in a pocket cannot turn into a paid transcription of a meeting.
            'max_seconds' => (int) env('AI_VOICE_MAX_SECONDS', 120),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard defaults
    |--------------------------------------------------------------------------
    */
    'dashboard' => [
        'default_range' => 'last_30_days',
        'default_widgets' => [
            'kpi_grid', 'main_chart', 'sales_by_company', 'latest_orders',
            'top_products', 'top_customers', 'target_progress',
            'outstanding_invoices', 'low_stock',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Legal & Compliance Center — the read-only source fetch
    |--------------------------------------------------------------------------
    |
    | V4 §8 asks for "a separately authorized, allowlisted read-only fetch mechanism". There are
    | two authorisations and they are deliberately held by different people:
    |
    |   `fetch_allowed` on the source   a reviewer decided this publication is one worth reading,
    |                                   and it costs `legal.manage_settings` plus the password
    |                                   again, because it is the moment the platform is let onto
    |                                   somebody else's network.
    |   `allowed_hosts` below           the operator decided this installation may reach that host
    |                                   at all. It is deployment, not a decision about the law.
    |
    | Both are required, and the default here is EMPTY: a fresh installation can reach nothing,
    | and that is the correct default for an outbound capability. A host appears here because
    | somebody running the platform put it here, never because a source named it — a source's URL
    | is somebody's claim about where a law lives, and treating the claim as the authorisation
    | would make the allowlist decorative.
    */
    'legal' => [
        /*
         * How many days before its due date an obligation with nothing to show for it is called at
         * risk. A warning distance chosen here, not a notice period any law states, so every answer
         * that used it says so.
         */
        'at_risk_days' => (int) env('LEGAL_AT_RISK_DAYS', 14),

        /*
         * For how many days what somebody read about a country, and somebody else reviewed, counts as
         * current when the strategic center asks whether anything stands in the way there. Older than
         * that it is still told, with its day, and nothing is called clear on it. Chosen here: a year,
         * because laws of tax and trade usually change with one. The rules approved in force have days
         * of their own and do not age by this.
         */
        'research_current_days' => (int) env('LEGAL_RESEARCH_CURRENT_DAYS', 365),

        /*
         * How many months back duties of periods that had ended before anybody looked are put on the
         * list. A distance chosen here and no period any law states, so the page says how far back
         * it was looked.
         */
        'look_back_months' => (int) env('LEGAL_LOOK_BACK_MONTHS', 24),

        /*
         * Whether this installation may hand a filing to an authority's own system. Off as shipped,
         * and turning it on is not enough: the address, the connection and each submission are
         * confirmed and approved separately.
         */
        'external_submission' => (bool) env('LEGAL_EXTERNAL_SUBMISSION', false),

        'fetch' => [
            /*
             * A narrowing of where the law is read. Where it names hosts, nothing else is reached for
             * it: not a source, not a page found by itself. Empty narrows nothing, and the rules for
             * sites decide as they do for all research. Exact lowercase names and no wildcards: a
             * pattern's width is easier to widen than to notice.
             */
            'allowed_hosts' => array_values(array_filter(array_map(
                static fn (string $host): string => mb_strtolower(trim($host)),
                explode(',', (string) env('LEGAL_FETCH_ALLOWED_HOSTS', '')),
            ))),

            /*
             * The response ceiling, in bytes. A legal text is words; anything past this is either
             * not the text or is a document that has to be handled deliberately rather than
             * streamed into a column. Enforced twice — on the declared length and on the bytes
             * actually read — because a server is free to lie about the first.
             */
            'max_bytes' => (int) env('LEGAL_FETCH_MAX_BYTES', 8_388_608),
        ],

        'monitoring' => [
            // How many sources one scan may enqueue. A ceiling rather than a page: the scan runs
            // again on its schedule, and a burst of a thousand outbound requests from one tick is
            // how an installation gets itself rate-limited by a tax authority.
            'batch_size' => (int) env('LEGAL_MONITORING_BATCH_SIZE', 25),

            // How long somebody has to read a changed text before the task to do so is late. Chosen
            // here, not by any law.
            'days_to_read_a_change' => (int) env('LEGAL_DAYS_TO_READ_A_CHANGE', 7),

            // How long after a check a source is due for another one.
            //
            // Deliberately NOT `staleness_days`, which is the easy conflation to make here.
            // `staleness_days` is the window a reviewer gave the source: how long a copy may go
            // without being refreshed before the reading `stale` is honest. This is how often the
            // platform looks. Driving the cadence from the window would mean a source given a
            // generous thirty-day window was only ever looked at on day thirty — so the first day it
            // could possibly be reported stale is the first day anybody looked.
            'recheck_hours' => (int) env('LEGAL_MONITORING_RECHECK_HOURS', 24),

            /*
             * When a scheduled look speaks up. Four distances somebody running the business chose,
             * and none of them a figure any law states.
             */

            // Confirmed orders of this many days are set against the same number of days before.
            'sales_window_days' => (int) env('LEGAL_WATCH_SALES_WINDOW_DAYS', 30),

            // By how much they must have moved, up or down, to be worth telling.
            'material_sales_change_percent' => (int) env('LEGAL_WATCH_SALES_CHANGE_PERCENT', 25),

            // From how much of a limit the entity is said to be near it.
            'near_a_limit_percent' => (int) env('LEGAL_WATCH_NEAR_LIMIT_PERCENT', 80),

            // How long a confirmed order may wait for its invoice before it is called missing.
            'days_to_invoice' => (int) env('LEGAL_WATCH_DAYS_TO_INVOICE', 7),
        ],

        'advisers' => [
            // How long the link that opens an adviser's account can be used.
            'invitation_days' => (int) env('LEGAL_ADVISER_INVITATION_DAYS', 7),
        ],

        'data_rooms' => [
            // The longest a room of papers for somebody outside may stand open, counted from the day
            // it is agreed to. Chosen here, not by any law.
            'longest_days' => (int) env('LEGAL_DATA_ROOM_LONGEST_DAYS', 180),
        ],

        'access' => [
            // The longest somebody from outside the business may be let in at one go. Long enough
            // for a year's audit, and then somebody looks at it again.
            'advisor_max_days' => (int) env('LEGAL_ADVISOR_ACCESS_MAX_DAYS', 366),
        ],

        'guardrails' => [
            // How long the same answer to the same request by the same person is not written twice.
            'quiet_minutes' => (int) env('LEGAL_GUARDRAIL_QUIET_MINUTES', 60),

            // How long a refusal to release something stands before it may be asked again.
            'refusal_stands_hours' => (int) env('LEGAL_GUARDRAIL_REFUSAL_STANDS_HOURS', 24),

            // The longest each kind of release may last. A release always ends: one that did not
            // would be a policy nobody approved.
            'override_max_hours' => (int) env('LEGAL_GUARDRAIL_OVERRIDE_MAX_HOURS', 168),
            'correction_max_hours' => (int) env('LEGAL_GUARDRAIL_CORRECTION_MAX_HOURS', 720),
            'emergency_max_hours' => (int) env('LEGAL_GUARDRAIL_EMERGENCY_MAX_HOURS', 24),
        ],
    ],

    /*
     * Reading the public web: official texts, shops, feeds, whatever is open to everybody. One reader for
     * every part that wants something from there, with one name, one pace and one switch.
     */
    'research' => [
        // Off keeps every request in. Pausing for a while is done on the page and needs no change here.
        'enabled' => (bool) env('RESEARCH_ENABLED', true),

        // The name the reader gives, which is also the one a robots file can speak to: letters, `-` and `_`.
        'reader' => 'PremierDashReader',

        // An address of the operator where a site can find out who reads it, and object. It goes out with
        // every request. Empty sends the name alone.
        'contact' => env('RESEARCH_CONTACT'),

        // A way out for research alone, as http://host:port. Empty goes the way everything else goes. The address is judged here before it is asked for.
        'egress_proxy' => env('RESEARCH_EGRESS_PROXY'),

        // Where that proxy opens what passes through it, the file with the authority it signs with.
        'egress_authority' => env('RESEARCH_EGRESS_AUTHORITY'),

        // Ask that proxy for the name and not for the judged address. Only for one that opens what passes
        // and judges every address itself: it looks the name up once more, and there ours no longer counts.
        'egress_by_name' => (bool) env('RESEARCH_EGRESS_BY_NAME', false),

        // The browser for pages a script writes, as http://renderer:3100, at an address inside alone. Empty is
        // none, and such a page is told as one that needs a browser. It goes out by a gate of its own.
        'renderer_url' => env('RESEARCH_RENDERER_URL'),
        'render_seconds' => (int) env('RESEARCH_RENDER_SECONDS', 20),
        'render_requests' => 120,

        // Hosts that are never read, with everything under their names.
        'never_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => mb_strtolower(trim($host)),
            explode(',', (string) env('RESEARCH_NEVER_HOSTS', '')),
        ))),

        // Where this server stands, in a word or two. A measured time is told with it, because it holds from there.
        'measured_from' => env('RESEARCH_MEASURED_FROM'),

        'timeout_seconds' => (int) env('RESEARCH_TIMEOUT_SECONDS', 20),
        'max_bytes' => (int) env('RESEARCH_MAX_BYTES', 4_194_304),
        // A paper, a PDF, where the reader was told that one is looked for. Laws are published as such.
        'max_document_bytes' => (int) env('RESEARCH_MAX_DOCUMENT_BYTES', 8_388_608),
        'max_redirects' => 5,
        'retries' => 1,

        // Between two requests to one host, unless its robots file or a person asks for longer.
        'seconds_between' => (int) env('RESEARCH_SECONDS_BETWEEN', 3),
        // How long a piece of work waits for its turn before it goes on with something else.
        'longest_wait' => 10,
        'pages_a_day' => (int) env('RESEARCH_PAGES_A_DAY', 300),
        'robots_hours' => 24,

        // Errors in a row after which a host is left alone, and for how long at first. It doubles each time.
        'breaker_failures' => 5,
        'breaker_minutes' => 60,

        // What is kept of a page: its words up to a length and for a time, the addresses it leads to, and
        // the words round a fact.
        'max_wording' => 200_000,
        'max_links' => 300,
        'excerpt_length' => 300,
        'keep_days' => (int) env('RESEARCH_KEEP_DAYS', 180),
        'visit_days' => 90,
    ],

    /*
     * The AI Workforce Center. A version of an employee may name less than these and never more, and what is
     * lowered here holds at once for everybody.
     */
    // Reading the sources of the connectivity center.
    'connect' => [
        // So many of the readings under way one company may have while another waits. How many there are at once is the
        // number of workers in `config/horizon.php`.
        'of_a_company' => (int) env('CONNECT_READINGS_OF_A_COMPANY', 2),
        // After so many seconds or pages a reading goes back into the line, and another has its turn.
        'slice_seconds' => 45,
        'slice_pages' => 40,
        // One nobody heard of for so long is taken up by another worker where it was.
        'lease_seconds' => 240,
        // So often a provider that fails is asked again before the reading ends as it is, each time after a longer wait.
        'tries' => 8,
        'pause_seconds' => 60,
        'longest_pause_seconds' => 3_600,
        // One that is only told to wait is left waiting for so long at most.
        'wait_hours' => 36,
        // Of what a provider allows in a day, the reading of the past takes no more than so many hundredths.
        'past_of_a_day' => 60,
        // Every week the last days are read again and compared, to find what is gone at the source.
        'compare_days' => 35,
        'compare_every_days' => 7,
        // What shows that each connector reads what it says: written when its contract is tried, one file for each. Where
        // the invented answers are at hand as well, they are played once more before an account goes over to a version.
        'proof' => resource_path('connect/proof'),
        'answers' => base_path('tests/Fixtures/connect'),
    ],

    // What providers send by themselves, and what is told of everything that happened.
    'hub' => [
        // The largest message, in bytes. A larger one is turned away before it is read.
        'most_bytes' => 1_048_576,
        // So many messages a minute at one door, and from one address of the internet at all doors.
        'of_a_door' => (int) env('HUB_MESSAGES_A_MINUTE', 3_000),
        'of_an_address' => (int) env('HUB_MESSAGES_A_MINUTE_FROM_ONE_ADDRESS', 12_000),
        // The same words under another number are looked at once in so many seconds.
        'same_words_seconds' => 300,
        // For so long the secret before is good beside a new one, unless somebody else may know it.
        'secret_overlap_hours' => 48,
        // One worker takes so much of a company at once, then another company has its turn.
        'slice' => 50,
        'slice_seconds' => 20,
        'at_once_for_a_company' => 2,
        'lease_seconds' => 180,
        // So often something is tried again, each time after a longer wait, before it is set aside for a person.
        'tries' => 7,
        'pause_seconds' => 20,
        'longest_pause_seconds' => 10_800,
        // What was set aside keeps the words of its message for so long, then only that it came and why it failed.
        'keep_words_days' => 14,
        'keep_messages_days' => 120,
        // No message for so long, while readings find what one should have told: somebody hears of it.
        'quiet_hours' => 6,
        // So many events may be played again at once.
        'again_at_once' => 500,
    ],

    'workforce' => [
        // The office as it is seen.
        'picture' => [
            // It is asked for again after so many seconds: while somebody works, and otherwise.
            'poll_busy' => 5,
            'poll_quiet' => 20,
            // Whoever handed in work without having more is shown so for as long.
            'handed_in_minutes' => 10,
            // What a page was given last is remembered for as long, so that only what changed is sent.
            'known_minutes' => 10,
            // After more events than this everything is sent anew.
            'events' => 200,
            // Houses on the table of the group at once.
            'houses' => 12,
        ],
        'ceilings' => [
            'at_once' => 3,
            'depth' => 3,
            'children' => 12,
            'attempts' => 3,
            'seconds' => 900,
            'pages' => 40,
            'tokens' => 200_000,
        ],
        'governance' => [
            // For so many days at most a permission is lent to an employee.
            'grant_days' => 30,
        ],
        // Calls to models and paid sources in one run, whatever they cost.
        'calls_of_a_run' => 40,
        // A result that cost something is given again for as long, while the books behind it are the same.
        'kept_result_hours' => 12,
        // The work of one office, whoever has it.
        'orders' => [
            // Not finished yet.
            'open' => (int) env('WORKFORCE_OPEN_ORDERS', 500),
            // Parts of one piece of work that are worked on at once.
            'children_at_once' => 4,
            // What it is given to work with, in bytes, and how many sources it may name.
            'input_bytes' => 20_000,
            'sources' => 50,
        ],
        'talk' => [
            // One message, in characters, and how many records and people it may name.
            'words' => 4000,
            'references' => 20,
            'mentions' => 10,
            // An employee that goes on writing about one piece of work is stopped here.
            'of_an_employee_about_one_order' => (int) env('WORKFORCE_MESSAGES_OF_AN_EMPLOYEE', 12),
            'people_in_a_meeting' => 20,
            'items_of_a_meeting' => 300,
            // A person takes part who did something in the meeting within these minutes.
            'present_minutes' => 30,
            // A meeting in which nobody did anything for so long is over.
            'quiet_minutes' => (int) env('WORKFORCE_MEETING_QUIET_MINUTES', 120),
        ],
        // What takes several pieces of work, under one plan.
        'projects' => [
            // Not finished yet, in one office.
            'open' => (int) env('WORKFORCE_OPEN_PROJECTS', 60),
            // Versions of the plan of one project.
            'versions' => 30,
            // As long the rest waits for a part it can go without, while that waits for a person.
            'patience_days' => (int) env('WORKFORCE_PROJECT_PATIENCE_DAYS', 3),
        ],
        // How long it is kept that a skill was used, by whom and how it ended.
        'skill_uses_keep_days' => (int) env('WORKFORCE_SKILL_USES_KEEP_DAYS', 400),
        // What runs of all offices share. The supervisor `workforce` has as many processes as `at_once`.
        'runs' => [
            'at_once' => (int) env('WORKFORCE_RUNS_AT_ONCE', 3),
            // Of these, one office may take so many. The rest is free for the next.
            'of_an_office' => (int) env('WORKFORCE_RUNS_OF_AN_OFFICE', 2),
            // A run nobody heard of for so long is taken up by another worker.
            'lease_seconds' => 180,
            // What was made less than so long ago and rests on the same is not made again.
            'keep_minutes' => 240,
            // Before it is tried again: so long, then five times that, and so on.
            'pause_seconds' => 60,
            // How often a result that did not pass is worked over before a person looks.
            'rework' => 1,
            // While more than this waits in one of these queues, the employees keep one place and no more.
            'gives_way_to' => ['sync' => 60, 'notifications' => 200, 'exports' => 20, 'default' => 100],
        ],

        // Work that comes again. A time that was missed is made up while it still makes sense, which is said in hours.
        'schedules' => [
            'of_an_office' => (int) env('WORKFORCE_SCHEDULES_OF_AN_OFFICE', 100),
            // An employee proposes no more while so many of its proposals wait for an answer.
            'proposals_of_an_employee' => 10,
            'usual_at' => '08:00',
            'grace_minutes' => 15,
            'worth_hours' => ['day' => 6, 'workday' => 6, 'week' => 36, 'month' => 72, 'quarter' => 168],
        ],

        // What an employee is woken by. What is like it is joined for the first minutes, and of one kind an office
        // makes work so many times a day. What is critical waits for neither.
        'heard' => [
            'settle_minutes' => 10,
            'a_day' => (int) env('WORKFORCE_HEARD_A_DAY', 6),
            'old_after_days' => 2,
            'days_ahead' => 7,
            'keep_days' => (int) env('WORKFORCE_HEARD_KEEP_DAYS', 90),
        ],

        // What failed so often in so many minutes is left in peace. The alarms are for whoever may stop an office.
        'recovery' => [
            'breaker' => ['failures' => 5, 'minutes' => 20, 'rest_minutes' => 15],
            'alarm' => ['failures' => 3, 'refusals' => 10, 'waits_minutes' => 60, 'cost_times' => 3, 'quality' => 3],
        ],
    ],
];
