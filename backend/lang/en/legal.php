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
];
