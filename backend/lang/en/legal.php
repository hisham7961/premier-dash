<?php

declare(strict_types=1);

/**
 * Messages from the Legal & Compliance Center.
 *
 * `entity_not_found` is the answer to an entity that does not exist **and** to one the caller may
 * not reach. The two are deliberately indistinguishable: V4 §29 asks to "Prevent cross-company
 * disclosure via ... error messages", and a refusal that said "you may not see entity 41" would
 * confirm that entity 41 is real and belongs to somebody — which is the fact worth protecting.
 */
return [
    'entity_not_found' => 'That legal entity was not found.',
    'entity_rejected' => 'That legal entity could not be saved.',
    'link_rejected' => 'That link could not be changed.',
    'fact_rejected' => 'That fact could not be recorded.',

    // §8's source registry. A source that does not exist and one that has simply not been
    // registered yet are the same answer here, because neither is a fact about anybody's business:
    // these two tables hold public legal knowledge, and there is nothing to disclose by saying so.
    'source_not_found' => 'That legal source was not found.',
    'source_rejected' => 'That legal source could not be saved.',
    'source_version_not_found' => 'That version of the source was not found.',
    'source_version_rejected' => 'That version could not be saved.',
    'source_registry_is_not_coverage' => 'A source listed here is a place the law is published, not '
        .'a country this platform supports. Coverage is decided per jurisdiction, and a source with '
        .'no accepted version supports nothing.',
    'source_fetch_withdrawn_with_host' => 'Permission to read this source over the network was '
        .'withdrawn because its address changed. The allowlist is a permission for a host, so the '
        .'new one has to be authorised in its own right.',
    'source_fetch_is_read_only' => 'This permits reading only. Nothing is ever written to a source, '
        .'and the fetch obeys the allowlist, size limits and redirect controls in its own right.',
    'source_version_awaits_approval' => 'Nothing is in force yet. This is the request; a person '
        .'holding the authority to activate reviewed rules decides it, and the approval is bound to '
        .'this exact text — if the words change, the approval stops matching.',
    'source_version_is_now_frozen' => 'This version is in force and its content can no longer be '
        .'changed. To correct it, record a new version that supersedes it; the history stays '
        .'readable either way.',
    'source_version_withdrawal_is_recorded_not_erased' => 'The version was withdrawn, not deleted. '
        .'Anything already filed under it still cites it; what changes is that nothing new may.',
    'source_normalisation_is_syntactic' => 'This flattens typography — spacing, letter case, digit '
        .'sets, Arabic diacritics and quotation marks — and nothing else. Two texts that say the '
        .'same thing in different words are still reported as different, because deciding they are '
        .'equivalent is a reading and a reading needs a person.',
    'jurisdiction_registry_is_not_coverage' => 'A jurisdiction in this registry is a place this '
        .'platform knows the name of, not a place whose law it holds. Coverage is tracked per '
        .'jurisdiction and starts at unknown; only a sourced, reviewed and approved compliance pack '
        .'moves it, and until one does there is no legal content behind this row at all.',
    'jurisdiction_not_found' => 'That jurisdiction does not exist.',
    'jurisdiction_rejected' => 'The jurisdiction was not saved.',
    'jurisdiction_is_in_use' => 'This jurisdiction cannot be removed while other records name it. '
        .'Removing it would quietly detach every one of them: child jurisdictions would become '
        .'top-level, authorities and their registrations would lose the body that issued them, and '
        .'any approval granted for this jurisdiction would stop saying which jurisdiction it was '
        .'granted for. Reassign or remove those records first.',
    'jurisdiction_coverage_is_not_set_by_hand' => 'Coverage cannot be typed in. It says how much of '
        .'this jurisdiction\'s law is actually held, sourced and reviewed, so only a published '
        .'compliance pack moves it.',
    'authority_not_found' => 'That authority does not exist in this jurisdiction.',
    'authority_rejected' => 'The authority was not saved.',
    'authority_is_in_use' => 'This authority cannot be removed while registrations or legal sources '
        .'name it. Each of them would be left with no issuing body at all. Reassign them first.',
];
