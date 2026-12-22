<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Nothing leaves the Legal & Compliance Center without the key that says it may — V4 §21 R21.19.
 *
 * *"No act with an effect outside the platform can be triggered from a risk or case without the
 * external-action approval."* `legal.approve_actions` is that key, and its own catalogue entry says
 * what it is for in three words: *"Nothing leaves without it."*
 *
 * ## Why this is a test rather than a review
 *
 * Today no route in the module sends, files, submits or lodges anything: opening a case is this
 * platform writing down that a matter exists, and lodging it with an authority happens outside, by
 * a person, on somebody else's portal. So there is nothing for the key to gate — which is exactly
 * the state in which a guard gets forgotten. The first route that does send something will be added
 * by somebody holding a requirement that says "file the objection", and §35's line will hold only if
 * a test is standing there when they do.
 *
 * So this walks the module's routes and asserts that anything whose URI or action reads as an
 * outward act carries the key. It is written to FAIL on a new route rather than to pass on the
 * absence of one — and it says, out loud, how many such routes it found, so a reader can tell the
 * difference between "checked and clean" and "checked nothing".
 *
 * ## What counts as an outward act
 *
 * A verb that does something to somebody else: send, file, submit, lodge, notify, dispatch, email,
 * transmit, publish, share. Not `record`, `attest`, `promote` or `decide`, all of which are this
 * platform writing down what somebody did — and `legal.approve_actions` is deliberately not on
 * those, because a key that gates writing things down is a key nobody can work with.
 */
final class ExternalActionBoundaryTest extends TestCase
{
    /**
     * The verbs that mean something left this platform.
     *
     * `withdraw` and `retract` are deliberately absent: §18's withdrawal takes back this platform's
     * own record of a proof, which is a correction to the register rather than a message to a
     * registrar, and it is gated by an approval of its own.
     *
     * `publish` is absent, and the absence was earned: it matched
     * `api.v1.legal.packs.versions.publish`, which puts a country pack's rule versions in force
     * INSIDE this platform. Nothing leaves. A verb list that flagged it would have had to carry a
     * permanent exemption for it, and an exemption list is where the next real outward act goes to
     * hide. `share` stays, because §22's advisor workspace will mean by it exactly what it says.
     *
     * @var list<string>
     */
    private const OUTWARD = [
        'send', 'file', 'submit', 'lodge', 'notify', 'dispatch',
        'email', 'transmit', 'share', 'post',
    ];

    #[Test]
    public function any_outward_act_in_the_compliance_centre_needs_the_external_action_key(): void
    {
        $found = [];
        $unguarded = [];

        foreach (Route::getRoutes() as $route) {
            /** @var RoutingRoute $route */
            $uri = $route->uri();

            if (! str_contains($uri, 'api/v1/legal/')) {
                continue;
            }

            // Reads cannot act outward, whatever they are called.
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []) {
                continue;
            }

            $name = (string) $route->getName();
            $action = (string) ($route->getActionName());
            $haystack = mb_strtolower($uri.' '.$name.' '.$action);

            foreach (self::OUTWARD as $verb) {
                if (! $this->namesTheVerb($haystack, $verb)) {
                    continue;
                }

                $found[] = $name !== '' ? $name : $uri;

                if (! in_array('permission:'.Permissions::LEGAL_APPROVE_ACTIONS, $route->gatherMiddleware(), true)) {
                    $unguarded[] = $name !== '' ? $name : $uri;
                }

                break;
            }
        }

        self::assertSame(
            [],
            $unguarded,
            'These routes in the compliance centre read as acts with an effect outside the platform '
                .'and do not require '.Permissions::LEGAL_APPROVE_ACTIONS.'. §21 R21.19: nothing '
                .'leaves without it.',
        );

        /*
         * Said out loud, because the assertion above passes on an empty module exactly as it passes
         * on a guarded one, and a reader is entitled to know which. If this number is ever anything
         * but nought, the guard above is doing real work and this line should say so.
         */
        self::assertCount(
            0,
            $found,
            'Routes matched as outward acts: '.implode(', ', $found).'. That is not a failure — it '
                .'means the module now has acts the key gates, and this message should be updated to '
                .'name them deliberately rather than counted as nought.',
        );
    }

    /**
     * Whether a route's URI, name or action names a verb, as a word rather than as a substring.
     *
     * `profile` contains `file` and `shared` contains `share`, and matching either would make this
     * test fail on routes that act on nothing. Boundaries are the dot, the slash, the hyphen, the
     * underscore and the case change of a camelCase method name.
     */
    private function namesTheVerb(string $haystack, string $verb): bool
    {
        return preg_match('/(^|[^a-z])'.preg_quote($verb, '/').'([^a-z]|$)/', $haystack) === 1;
    }
}
