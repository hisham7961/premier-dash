<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Connect\Build\Approving;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Ports\ReadsDocumentation;
use App\Domain\Enterprise\Connecting\PublicDocumentation;
use Illuminate\Support\ServiceProvider;

/**
 * Connectors written here. Their pages of documentation are read by the reader of the public web; a model that
 * proposes (`Connect\Ports\ProposesFromPages`) is bound by whoever holds its permission and its budget, and by
 * nobody here.
 */
final class BuilderProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(WrittenManifests::class, Manifests::TAG);
        $this->app->bind(ReadsDocumentation::class, PublicDocumentation::class);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE, Approving::class);
        });
    }
}
