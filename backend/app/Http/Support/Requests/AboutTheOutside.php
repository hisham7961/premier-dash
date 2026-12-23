<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Workspace\Acts\ActsWanted;
use App\Domain\Legal\Workspace\Acts\ActWords;
use App\Models\Approval;
use App\Models\LegalAuthority;

/** What is asked where something goes out, is paid, signed or done for the company, and what the assistant proposed. */
final class AboutTheOutside implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::CORRESPONDENCE_SEND => $this->letter($asked, $said),
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => isset($asked['room']) ? $this->room($request, $asked, $said) : $this->shared($asked, $said),
            ApprovalOperation::PAYMENT_AUTHORISE => $this->payment($asked, $said),
            ApprovalOperation::CONTRACT_SIGN => $this->contract($asked, $said),
            ApprovalOperation::PROCEDURE_PERFORM => $this->procedure($asked, $said),
            ApprovalOperation::AI_PROPOSAL_ACCEPT => $this->proposal($asked, $said),
            // Nothing asks for this one yet. Whoever is asked still reads what it would allow.
            ApprovalOperation::CONSOLIDATION_ENABLE => $said->words('what_is_done', Said::both('consolidation')),
        };
    }

    /** @param array<string, mixed> $asked */
    private function letter(array $asked, Said $said): void
    {
        $subject = (string) ($asked['subject'] ?? '');

        $said->words('subject', ['en' => $subject, 'ar' => (string) ($asked['subject_ar'] ?? $subject)])
            ->words('authority', AboutTheLaw::named(LegalAuthority::query()->find($asked['authority_id'] ?? null)))
            ->typed('their_reference', $asked['authority_reference'] ?? null)
            ->typed('version', $asked['text']['version'] ?? null)
            ->count('not_shown_to_be_true', $asked['text']['unsupported'] ?? null)
            ->items('attached', $said->papers(array_map(
                static fn (mixed $one): array => ['id' => ((array) $one)['document_id'] ?? null, 'version' => ((array) $one)['version'] ?? null],
                (array) ($asked['attachments'] ?? []),
            )));
    }

    /** @param array<string, mixed> $asked */
    private function shared(array $asked, Said $said): void
    {
        $said->items('paper', $said->papers([['id' => $asked['document_id'] ?? null, 'version' => $asked['document_version'] ?? null]]))
            ->typed('goes_to', $asked['recipient'] ?? null)
            ->typed('purpose', $asked['purpose'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->words('privilege', ($asked['as_privileged'] ?? false) === true ? Said::both('as_privileged') : null);
    }

    /**
     * All that a room would let out, each with what may be done with it there.
     *
     * A paper this reader is not told of is still counted: a yes lets it out with the others.
     *
     * @param  array<string, mixed>  $asked
     */
    private function room(Approval $request, array $asked, Said $said): void
    {
        $told = array_values((array) ($asked['documents'] ?? []));
        $named = $said->papers(array_map(static fn (array $kept): array => ['id' => $kept['document_id'] ?? null, 'version' => $kept['version'] ?? null], $told));

        $papers = array_map(static function (array $paper, array $kept): array {
            $copies = $kept['download_limit'] ?? null;
            $words = ['what' => $paper, 'allows' => Said::listed('legal_data_rooms.allows', (string) ($kept['allows'] ?? ''))];

            return ['href' => $paper['href']] + ($copies === null
                ? Said::both('paper_allows', $words)
                : Said::both('paper_allows_copies', $words, (int) $copies));
        }, $named, $told);

        $untold = count((array) ($request->payload['documents'] ?? [])) - count($told);

        $said->typed('data_room', $asked['room'])
            ->items('lets_out', $untold > 0 ? [...$papers, Said::both('papers_not_open', [], $untold)] : $papers)
            ->typed('goes_to', $asked['recipient'] ?? null)
            ->typed('purpose', $asked['purpose'] ?? null)
            ->days('period', $asked['from'] ?? null, $asked['until'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function payment(array $asked, Said $said): void
    {
        $said->money('amount', $asked['amount'] ?? null, $asked['currency'] ?? null)
            ->typed('pay_to', $asked['pay_to'] ?? null)
            ->typed('reference', $asked['reference'] ?? null)
            ->day('due_on', $asked['due_on'] ?? null);
        $this->about($asked, $said);
    }

    /** @param array<string, mixed> $asked */
    private function contract(array $asked, Said $said): void
    {
        $this->about($asked, $said);
        $said->items('paper', $said->papers([['id' => $asked['document_id'] ?? null, 'version' => $asked['document_version'] ?? null]]));
    }

    /** @param array<string, mixed> $asked */
    private function procedure(array $asked, Said $said): void
    {
        $said->typed('what_is_done', $asked['what'] ?? null)
            ->typed('with', $asked['with_whom'] ?? null)
            ->day('due_on', $asked['due_on'] ?? null);
        $this->about($asked, $said);
    }

    /** The record it was asked from, unless that is the entity itself, which has a line of its own. */
    private function about(array $asked, Said $said): void
    {
        $kind = (string) ($asked['subject_kind'] ?? '');

        if ($kind !== '' && $kind !== 'entity') {
            $said->record('about', $kind, $asked['subject_id'] ?? null);
        }
    }

    /** @param array<string, mixed> $asked */
    private function proposal(array $asked, Said $said): void
    {
        $act = (string) ($asked['act'] ?? '');
        $record = ActsWanted::record((string) ($asked['about']['kind'] ?? ''), (int) ($asked['about']['id'] ?? 0));

        $said->words('act', $act === '' ? null : ['en' => OfficerWords::plain('operation.'.$act, 'en'), 'ar' => OfficerWords::plain('operation.'.$act, 'ar')])
            ->words('about', $record === null ? null : ActWords::about($record), Said::pageOf($record))
            ->day('due_on', $asked['due_on'] ?? null)
            ->items('rule', AboutTheLaw::rules([$asked['rule_version_id'] ?? null]))
            ->words('amount_comes_from', ($asked['amount_is'] ?? null) === null ? null : Said::both('amount_on_record'));
    }
}
