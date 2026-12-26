<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\FederatedToken;
use App\Domain\Ai\Attachments\Recognition\BoundedProgram;
use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Ai\Control\GatewayProbe;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiTranscribe;
use App\Domain\Connect\Way\Line;
use App\Domain\Notifications\Channels\EmailChannel;
use App\Domain\Notifications\Push\FcmPushTransport;
use App\Domain\Notifications\Push\GoogleServiceAccount;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Platform\SentryForwarder;
use App\Domain\Platform\SentryVerifier;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\Way\Door;
use App\Domain\Workforce\Academy\Judging\AskedForReal;
use App\Domain\Workforce\Academy\Judging\Doing;
use App\Domain\Workforce\Academy\Judging\PreparedModel;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Providers\OdooServiceProvider;

/**
 * Every class through which something leaves the application, and every place that may change a row copied
 * from Odoo. `NothingOfTheCenterLeavesTest` finds them in the code and holds them to this list; each test
 * that runs is held to it by what it does (`NothingLeavesUnseen`).
 */
final class WhatMayLeave
{
    /** @var array<class-string, string> class => to whom, and what */
    public const DOORS = [
        AiChat::class => 'the gateway of the models: a question',
        AiTranscribe::class => 'the gateway of the models: what somebody said',
        GatewayProbe::class => 'the gateway of the models: whether it answers',
        Line::class => 'a provider of the company: a question its connector names, and never a change',
        SearchService::class => 'a search service: words the public may read',
        Door::class => 'the public web: the address of a page',
        BrowserService::class => 'the browser of the house: the address of a page',
        OdooClient::class => 'Odoo: a question, and never a change',
        ProviderFactory::class => 'Odoo: it makes the class above for one account',
        OdooServiceProvider::class => 'Odoo: it hands on what the class above is made with',
        EmailChannel::class => 'a person of the house: a notice',
        FcmPushTransport::class => 'the phone of a person of the house: a notice',
        GoogleServiceAccount::class => 'the service that carries notices to phones: a sign-in',
        FederatedToken::class => 'a sign-in service: for its public keys',
        SentryForwarder::class => 'the monitoring of errors: an error without its data',
        SentryVerifier::class => 'the monitoring of errors: whether it answers',
        ClamAvScanner::class => 'the scanner of the house: a file that came in',
        BoundedProgram::class => 'a program on this machine: a file to be read',
        PreparedModel::class => 'nobody: it answers with words a person prepared, and every other address is refused',
        AskedForReal::class => 'the gateway of the models, through AiChat alone: the invented companies of a case, out of a budget the owner gave by name',
        Doing::class => 'nobody: it reads what the two above were sent',
        TakenBack::class => 'nobody: it puts the way out aside while something of invention is done',
        ReportWriter::class => 'a program on this machine: a page to be printed',
    ];

    /** Those that ask with something else than "give me this page". Nobody else does. */
    public const ASKS_WITH_A_BODY = [
        AiChat::class, AiTranscribe::class, GatewayProbe::class, SearchService::class, BrowserService::class, OdooClient::class,
        FcmPushTransport::class, GoogleServiceAccount::class, SentryForwarder::class, SentryVerifier::class,
    ];

    /** @var array<string, string> place under app/ => what it changes in a copied row */
    public const CHANGES_THE_COPY = [
        'Domain/Sync/' => 'it makes the copy',
        'Domain/Odoo/ConnectionRetention.php' => 'it takes the copy of one account away, with the account',
        'Domain/Business/Profiles/BusinessProfile.php' => 'what kind of business a company is, in a column of ours',
        'Domain/Business/AccountsThatCarryTax.php' => 'whether an account carries tax, in a column of ours',
        'Domain/Business/ExpenseKinds/KindsApplied.php' => 'the kind of an expense, in a column of ours',
        'Http/Controllers/Api/V1/Admin/CompanyAdminController.php' => 'whether a company is counted here and how it is shown, in columns of ours',
        'Http/Controllers/Api/V1/Admin/BrandController.php' => 'the brand somebody gave a product, in a column of ours',
    ];
}
