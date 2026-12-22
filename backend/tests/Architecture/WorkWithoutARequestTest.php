<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * What a job is handed, and whose access it runs with.
 *
 * A worker begins with no scope, so a job that forgets to ask reads nothing. The two ways it goes
 * wrong are quieter: it carries a record that was readable when it was queued, or it puts back one
 * half of a person's access and leaves the other half as nobody's.
 */
final class WorkWithoutARequestTest extends TestCase
{
    /**
     * Work that asks what companies a person has and not what legal entities, and why that is enough.
     *
     * @var array<string, string>
     */
    private const COMPANIES_ALONE = [
        'Jobs/SendNoticeByChannel.php' => 'carries one notice that is already written, to the person it was written for, if they may still open it',
        'Jobs/SendPushNotification.php' => 'sends one notice that is already written, to the person it was written for, if they may still open it',
    ];

    #[Test]
    public function a_job_is_handed_numbers_and_never_a_record(): void
    {
        $carried = [];

        foreach ($this->files('Jobs') as $file => $class) {
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();

                if (! $type instanceof ReflectionNamedType || ! $type->isBuiltin()) {
                    $carried[] = "{$file} is handed {$parameter->getName()}";
                }
            }
        }

        self::assertSame([], $carried, 'What waits in the queue was readable when it was put there. Hand the job an id, and look it up again.');
    }

    #[Test]
    public function work_done_for_a_person_is_done_with_both_halves_of_their_access(): void
    {
        $asked = [];

        foreach (['Jobs', 'Console/Commands'] as $folder) {
            foreach ($this->files($folder) as $file => $class) {
                $source = (string) file_get_contents(self::app($file));

                if (self::putsBack(CompanyContext::class, $source)) {
                    $asked[$file] = self::putsBack(LegalEntityContext::class, $source);
                }
            }
        }

        self::assertTrue($asked['Jobs/RunReportExport.php'] ?? false, 'the queued report is no longer found, so this reads nothing');

        $half = array_keys(array_filter($asked, static fn (bool $both): bool => ! $both));
        sort($half);
        self::assertSame(
            array_keys(self::COMPANIES_ALONE),
            $half,
            'These put back the companies of a person and not their legal entities, so a legal record is read as nobody. '
                .'Call LegalEntityContext::resolve() as well, or say in COMPANIES_ALONE why it is not needed.',
        );
    }

    /** Whether a file asks a scope what one person may reach. */
    private static function putsBack(string $scope, string $source): bool
    {
        $name = preg_quote(substr((string) strrchr($scope, '\\'), 1), '/');
        // By the variable it was injected as, or straight out of the container.
        preg_match_all('/\b'.$name.' \$(\w+)/', $source, $held);
        $by = implode('|', ['app\('.$name.'::class\)', ...array_map(static fn (string $variable): string => '\$(?:this->)?'.$variable, array_unique($held[1]))]);

        return preg_match('/(?:'.$by.')->(?:resolve|resolveDefaultFor)\(/', $source) === 1;
    }

    /** @return array<string, class-string> */
    private function files(string $folder): array
    {
        $found = [];

        foreach (glob(self::app($folder.'/*.php')) ?: [] as $path) {
            $found[$folder.'/'.basename($path)] = 'App\\'.str_replace('/', '\\', $folder).'\\'.basename($path, '.php');
        }

        self::assertNotSame([], $found);

        return $found;
    }

    private static function app(string $path): string
    {
        return __DIR__.'/../../app/'.$path;
    }
}
