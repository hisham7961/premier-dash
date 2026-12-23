<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

/** A document made from the registers in the code: written again, or held against what they say now. */
trait WritesDownADocument
{
    private function writtenDown(string $where, string $text): int
    {
        $path = (string) ($this->option('output') ?: base_path('../'.$where));

        if ($this->option('check')) {
            if (! is_file($path) || trim((string) file_get_contents($path)) !== trim($text)) {
                $this->error($where.' no longer says what the registers say. Write it again: php artisan '.$this->getName());

                return self::FAILURE;
            }

            $this->info($where.' says what the registers say.');

            return self::SUCCESS;
        }

        file_put_contents($path, $text);
        $this->info('Written: '.$path);

        return self::SUCCESS;
    }
}
