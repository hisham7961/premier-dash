<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Models\LegalRuleVersion;

/**
 * The rule versions a stored scenario's answer rested on, re-read every time it is opened — V4
 * R20.17.
 *
 * *"Every simulation run records the assumptions it used, the baseline source snapshot it read and
 * the legal rule-pack versions it applied, so a run can be replayed and reproduced; a replay under a
 * changed lever vocabulary or a superseded rule pack reports the scenario unrunnable with the reason
 * named instead of silently dropping an assumption."*
 *
 * ## The failure this class exists to prevent
 *
 * A scenario saved in March asked what crossing the registration threshold would cost under the rule
 * in force in March. In June that rule was superseded: the threshold moved, or the measure it is
 * tested against changed, or a reviewer withdrew the version because the source it cited turned out
 * to say something else.
 *
 * The obvious implementation re-runs the scenario against whatever is active now and shows a figure.
 * It is wrong in a way that cannot be seen on the screen: the heading still says what the owner
 * asked, the figure is current and defensible on its own, and nothing says the question was answered
 * under a different rule from the one it was asked about. An owner comparing the June reading to the
 * March one learns that something changed and not what — and the most likely thing they conclude is
 * that their own business moved.
 *
 * So a pinned version that is no longer active makes the scenario **unrunnable with the reason
 * named**. Not degraded, not recomputed with a warning: refused, with the rule key, the version
 * label and what became of it. The successor version is named too, because the next thing the owner
 * will want is to re-ask the question under it — which is a new question and is theirs to ask.
 *
 * ## Why `active` and not `readable`
 *
 * `LegalRuleVersion::READABLE` is `[active, superseded]`, and it is the right set for an obligation
 * filed last year: that obligation names the version it was decided under, and a superseded version
 * still governs the periods it governed. A **simulation** is the opposite case. It makes no claim
 * about a period that has passed; it asks what would happen, which can only be answered under rules
 * that are in force. A superseded version answering a forward-looking question would be stating the
 * old law as though it were the law.
 *
 * ## What this does not pin
 *
 * The measured figures. A §20 scenario reads the baseline through the same engine the finance screen
 * uses, and that engine resolves the companies and the permissions against **whoever is running it**
 * — which is R20.26's rule and the reason a shared scenario shares the supposition and never the
 * money. Pinning a baseline would defeat it: the pinned figures would be the author's, and a second
 * reader would see them.
 */
final class PinnedRuleVersions
{
    /**
     * The ids to store, from the versions a run actually read.
     *
     * De-duplicated and sorted, so two runs that read the same rules store the same list and a
     * reader diffing two scenarios is not shown an ordering difference as though it were a change.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @return list<int>
     */
    public function pin(iterable $versions): array
    {
        $ids = [];

        foreach ($versions as $version) {
            $ids[] = (int) $version->id;
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Everything about these pinned versions that would stop the scenario being computed.
     *
     * An empty list means every pinned version is still active and still speaks on the date the
     * scenario asks about. Anything else is a refusal, and each entry says which rule, which
     * version, and what became of it.
     *
     * @param  mixed  $stored  the raw `pinned_rule_versions` column, trusted no further than read
     * @return list<array{code: string, en: string, ar: string}>
     */
    public function problemsWith(mixed $stored, string $asOf): array
    {
        $ids = $this->readIds($stored);

        if ($ids === []) {
            // Nothing pinned is not a problem: a scenario saved before it was ever run has nothing
            // to re-read, and the first run is what pins. A scenario that HAS run and lost its pins
            // is indistinguishable from one that never ran, which is why `pinned_rule_versions` is
            // written in the same statement that records `last_run_at`.
            return [];
        }

        $problems = [];

        /** @var array<int, LegalRuleVersion> $found */
        $found = LegalRuleVersion::query()
            ->whereIn('id', $ids)
            ->with(['rule:id,key', 'supersededBy:id,version_label'])
            ->get()
            ->keyBy(static fn (LegalRuleVersion $v): int => (int) $v->id)
            ->all();

        foreach ($ids as $id) {
            $version = $found[$id] ?? null;

            if (! $version instanceof LegalRuleVersion) {
                /*
                 * The row is gone. A rule version is not deleted in the ordinary course — nothing in
                 * the registry deletes one — so this is a pack removed wholesale or a database
                 * restored to a point before the version existed. Either way the scenario cannot be
                 * computed under the rules it names.
                 */
                $problems[] = $this->problem(
                    'a_pinned_rule_version_is_gone',
                    'This scenario was answered under rule version #'.$id.', which this platform no '
                        .'longer holds.',
                    'أُجيب هذا السيناريو بموجب نسخة القاعدة رقم '.$id.' ولم تعد المنصّة تحتفظ بها.',
                );

                continue;
            }

            $key = (string) ($version->rule?->key ?? 'unknown');
            $label = (string) $version->version_label;

            if (! $version->isActive()) {
                /*
                 * Superseded, withdrawn, or marked unavailable. Named with its successor where it
                 * has one, because the next thing the owner wants is to re-ask the question under
                 * the current rule — and that is a NEW question, which is theirs to ask rather than
                 * this platform's to answer on their behalf.
                 */
                $successor = $version->supersededBy;

                $problems[] = $this->problem(
                    'a_pinned_rule_version_is_no_longer_in_force',
                    'This scenario was answered under '.$key.' version '.$label.', which is now '
                        .$this->statusInEnglish((string) $version->status)
                        .($successor === null ? '.' : ' by version '.$successor->version_label.'.')
                        .' It is not recomputed under the current version, because that version may '
                        .'say something different from the one the question was asked about.',
                    'أُجيب هذا السيناريو بموجب '.$key.' النسخة '.$label.' وهي الآن '
                        .$this->statusInArabic((string) $version->status)
                        .($successor === null ? '.' : ' بالنسخة '.$successor->version_label.'.')
                        .' ولا يُعاد احتسابه بالنسخة الحالية، لأنها قد تقول غير ما قالته النسخة التي '
                        .'سُئل عنها.',
                );

                continue;
            }

            if (! $version->spokeOn($asOf)) {
                /*
                 * Active, and silent on the date this scenario asks about. A version activated this
                 * morning that takes effect next quarter says nothing about this quarter —
                 * `RulesInForce` makes exactly this distinction for a measured period, and a
                 * supposition is held to it too.
                 */
                $problems[] = $this->problem(
                    'a_pinned_rule_version_does_not_speak_on_this_date',
                    'Rule '.$key.' version '.$label.' is in force, but not on '.$asOf.', which is '
                        .'the date this scenario asks about.',
                    'القاعدة '.$key.' النسخة '.$label.' نافذة، لكن ليس في '.$asOf.' وهو التاريخ '
                        .'الذي يسأل عنه هذا السيناريو.',
                );

                continue;
            }

            if (! $version->digestMatches()) {
                /*
                 * The stored expression no longer hashes to the digest a reviewer approved. §4 makes
                 * a change invalidate an approval and this is where a simulation feels it: a rule
                 * edited under an approval is a rule nobody approved.
                 */
                $problems[] = $this->problem(
                    'a_pinned_rule_version_no_longer_matches_its_approval',
                    'Rule '.$key.' version '.$label.' no longer matches the expression its approval '
                        .'was given for.',
                    'لم تعد القاعدة '.$key.' النسخة '.$label.' تطابق الصيغة التي مُنح الاعتماد عليها.',
                );
            }
        }

        return $problems;
    }

    /**
     * The pinned ids, read defensively.
     *
     * @return list<int>
     */
    public function readIds(mixed $stored): array
    {
        if (! is_array($stored)) {
            return [];
        }

        $ids = [];

        foreach ($stored as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $ids[] = (int) $value;
            }
        }

        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        sort($ids);

        return $ids;
    }

    private function statusInEnglish(string $status): string
    {
        return match ($status) {
            LegalRuleVersion::SUPERSEDED => 'superseded',
            LegalRuleVersion::UNAVAILABLE => 'recorded as unavailable',
            LegalRuleVersion::UNSUPPORTED => 'recorded as unsupported',
            default => 'no longer in force ('.$status.')',
        };
    }

    private function statusInArabic(string $status): string
    {
        return match ($status) {
            LegalRuleVersion::SUPERSEDED => 'مُحلَّة',
            LegalRuleVersion::UNAVAILABLE => 'مسجَّلة كغير متاحة',
            LegalRuleVersion::UNSUPPORTED => 'مسجَّلة كغير مدعومة',
            default => 'لم تعد نافذة ('.$status.')',
        };
    }

    /** @return array{code: string, en: string, ar: string} */
    private function problem(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }
}
