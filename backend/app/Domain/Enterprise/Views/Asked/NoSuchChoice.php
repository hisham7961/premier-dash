<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** A view, a source, a brand or a project that is not there for who asks, whoever else may have it. */
final class NoSuchChoice extends NotFoundHttpException
{
    public function __construct()
    {
        parent::__construct((string) __('enterprise_base.not_found'));
    }
}
