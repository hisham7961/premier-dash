<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalRegistrationKind;
use App\Models\LegalEntityRegistration;
use App\Models\User;

/**
 * What one reader may be told of a company's registrations with tax authorities.
 *
 * That there is one is told to whoever reads the company's file, because duties hang from it and a list
 * without it would look complete. Which tax it is, its number, its state and its days take the
 * permission to see tax registrations at the legal entity they are of, and in a file the one to take tax
 * away as well. A licence, a chamber's membership and an employer's number are nobody's tax and take
 * nothing more.
 */
final class RegistrationDisclosure
{
    /** @var array<int, string|null> the first permission that is missing, by legal entity */
    private array $lacks = [];

    private function __construct(private readonly ?User $reader) {}

    public static function visibleTo(?User $reader): self
    {
        return new self($reader);
    }

    /** Whether a registration of this kind may be read as it is. */
    public function opens(?int $legalEntityId, ?string $kind): bool
    {
        return ! LegalRegistrationKind::isTax((string) $kind) || $this->opensAt((int) $legalEntityId);
    }

    /** Whether the tax numbers of this legal entity may be read, whichever others are on the page. */
    public function opensAt(int $legalEntityId): bool
    {
        return $this->lacksAt($legalEntityId) === null;
    }

    private function lacksAt(int $legalEntityId): ?string
    {
        if (! array_key_exists($legalEntityId, $this->lacks)) {
            $authority = app(AuthorityInView::class);
            $lacks = collect(Permissions::figuresNeed(Permissions::TAX_VIEW_REGISTRATIONS, $authority->isForAFile()))
                ->first(fn (string $needed): bool => ! $this->holds($needed, $legalEntityId));

            if ($lacks === Permissions::TAX_EXPORT) {
                $authority->leaveOut($lacks, 'tax_numbers_left_out');
            }

            $this->lacks[$legalEntityId] = $lacks;
        }

        return $this->lacks[$legalEntityId];
    }

    private function holds(string $permission, int $legalEntityId): bool
    {
        return match (true) {
            $this->reader === null => false,
            (bool) $this->reader->is_owner => true,
            $this->reader->isFromOutside() => CompanyAuthority::holdsForEntity($this->reader, $permission, $legalEntityId),
            // The page has found the entity within this reader's scope already.
            in_array($permission, $this->reader->grantedPermissionKeys(), true) => true,
            default => CompanyAuthority::coversEntity($this->reader, $permission, $legalEntityId),
        };
    }

    /** @return array{en: string, ar: string}|null why one is kept back, and nothing where it is not */
    public function why(int $legalEntityId): ?array
    {
        return MissingPermission::field($this->lacksAt($legalEntityId), $this->reader);
    }

    /**
     * What a list says of one: its kind and its number, or neither and that it is a tax registration.
     *
     * @return array{kind: ?string, number: ?string, withheld_because: array{en: string, ar: string}|null}
     */
    public function shown(LegalEntityRegistration $row): array
    {
        $opens = $this->opens((int) $row->legal_entity_id, (string) $row->kind);

        return [
            'kind' => $opens ? (string) $row->kind : null,
            'number' => $opens ? $row->number : null,
            'withheld_because' => $opens ? null : $this->why((int) $row->legal_entity_id),
        ];
    }

    /** @return array{0: string, 1: string} what one is called where which tax it is for is kept back: English, then Arabic */
    public static function called(): array
    {
        return [
            (string) __('legal_entities.a_tax_registration', [], 'en'),
            (string) __('legal_entities.a_tax_registration', [], 'ar'),
        ];
    }
}
