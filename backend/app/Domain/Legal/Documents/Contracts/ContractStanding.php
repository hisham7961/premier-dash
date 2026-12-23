<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Words;
use App\Domain\Support\KeyedDigest;
use App\Models\Approval;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * Where a template or a draft stands, and who may read it.
 *
 * Read from the approvals and never kept beside them: a text that is changed after it was approved is a
 * text nobody has approved, from the moment the change is saved.
 */
final class ContractStanding
{
    /** What has to be loaded to say where a text stands. */
    public const WITH = ['latestVersion.approval', 'approvedVersion.approval', 'approval'];

    public static function of(LegalContractText $text): string
    {
        $latest = $text->latestVersion;
        $asked = $text->approval;

        return match (true) {
            $text->signed_document_id !== null => Words::SIGNED,
            $text->ended_at !== null => Words::PUT_ASIDE,
            $latest?->approval?->isUsable() === true => Words::APPROVED,
            $latest === null || $asked === null || ! self::isAbout($asked, $latest) => Words::IN_WORK,
            $asked->isPending() => Words::AWAITING_APPROVAL,
            $asked->status === Approval::REJECTED => Words::REFUSED,
            default => Words::IN_WORK,
        };
    }

    /** The version of a template drafts are made from. An earlier one goes on being used while a newer is in work. */
    public static function inUse(LegalContractText $template): ?LegalContractTextVersion
    {
        $approved = $template->ended_at === null ? $template->approvedVersion : null;

        return $approved?->approval?->isUsable() === true ? $approved : null;
    }

    /** Whether a request was made about this version and no other. */
    public static function isAbout(Approval $asked, LegalContractTextVersion $version): bool
    {
        return (int) ((array) $asked->payload)['version'] === (int) $version->version;
    }

    /**
     * What an approval of a version is bound to.
     *
     * A keyed digest and not the words. The list of approvals is read by people who may not see a name,
     * so whoever decides reads the text on its own page.
     *
     * @param  array<array-key, mixed>  $asked  what an approval was asked about, to compare this with
     * @return array<string, mixed>
     */
    public static function payloadFor(LegalContractText $text, LegalContractTextVersion $version, array $asked = []): array
    {
        $clauses = (array) $version->clauses;

        return [
            'contract_text_id' => (int) $text->id,
            'kind' => (string) $text->kind,
            'contract_type' => (string) $text->contract_type,
            'language' => (string) $text->language,
            'version' => (int) $version->version,
            'compliance_record_id' => $text->compliance_record_id === null ? null : (int) $text->compliance_record_id,
            'clauses' => count($clauses),
            'first_worded_by_a_model' => count(array_filter($clauses, static fn (array $clause): bool => ($clause['model'] ?? null) !== null)),
            'rule_version_ids' => array_values(array_unique(array_filter(array_map(
                static fn (array $clause): int => (int) ($clause['rests_on']['rule_version_id'] ?? 0), $clauses,
            )))),
            'words' => KeyedDigest::again((string) $version->text_sha256, $asked['words'] ?? null),
        ];
    }

    /**
     * The permission this reader lacks for the words, or null where they may read them.
     *
     * A template names nobody. A draft names the other side, and some draft gives a price out of the
     * register, which costs what the price costs there.
     */
    public static function lackedBy(User $reader, LegalContractText $text, ?LegalContractTextVersion $version = null): ?string
    {
        $version ??= $text->latestVersion;

        return $text->isTemplate() ? null : $reader->firstMissing([
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            ...($version?->gives_an_amount === true ? [Permissions::FINANCE_VIEW] : []),
        ]);
    }

    /** The same for the paper that was made of a draft, which says what the draft says. */
    public static function lackedForPaper(User $reader, LegalDocument $paper): ?string
    {
        $version = $paper->loadMissing('draftedAs.text')->draftedAs;

        return $version?->text === null ? null : self::lackedBy($reader, $version->text, $version);
    }
}
