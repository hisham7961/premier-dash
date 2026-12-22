<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The code of the Legal & Compliance Center wherever it lies, with its comments taken out.
 *
 * The domain, its controllers and what joins it to other modules have folders of their own. Its jobs,
 * its commands and its presenters lie among everybody else's, so a file there counts where it uses the
 * legal domain: one written tomorrow is read the day it is written.
 */
trait ReadsTheLegalCode
{
    /** Folders that hold nothing else. */
    private const ITS_OWN = '#^(?:Domain/Legal/|Http/Controllers/Api/V1/Legal/|Http/Guardrails/|Providers/Legal)#';

    /** Folders it shares. */
    private const SHARED_WITH_OTHERS = '#^(?:Jobs|Console|Http|Providers)/#';

    /** @return array<string, string> the code, by its path under app/ */
    protected static function legalCode(): array
    {
        static $found = null;

        if ($found !== null) {
            return $found;
        }

        // Not app_path(): a guard that boots nothing reads the checkout it lies in.
        $app = dirname(__DIR__, 2).'/app/';
        $found = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($app));

            if ($file->getExtension() !== 'php' || (preg_match(self::ITS_OWN, $path) !== 1 && preg_match(self::SHARED_WITH_OTHERS, $path) !== 1)) {
                continue;
            }

            $code = self::withoutItsComments((string) file_get_contents($file->getPathname()));

            if (preg_match(self::ITS_OWN, $path) === 1 || str_contains($code, 'App\\Domain\\Legal\\')) {
                $found[$path] = $code;
            }
        }

        ksort($found);

        return $found;
    }

    protected static function withoutItsComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        return $code;
    }
}
