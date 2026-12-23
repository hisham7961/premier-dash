<?php

declare(strict_types=1);

/*
 * Every sentence the server can say, with the file it is written in: what stands between quotes in
 * `app/` and `lang/`, three words and more, with U+E000 wherever something is put into it. Beside
 * them, what the makers of the demonstrations write, however short, which stands for what people type.
 *
 * `words.mjs` tells by it whether a sentence in the wrong language is the platform's own.
 */

const PLACE = "\u{E000}";

$root = dirname(__DIR__, 3);
$found = ['server' => [], 'typed' => [], 'labels' => []];

$files = [];
foreach (['backend/app', 'backend/lang', 'backend/database/seeders', 'tools/screens/demo'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $files[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
}

foreach ($files as $file) {
    $whose = str_starts_with($file, 'tools/') || preg_match('/(Demo|Mock|Fixture)[^\/]*$/', $file) === 1 ? 'typed' : 'server';

    foreach (token_get_all((string) file_get_contents($root.'/'.$file)) as $token) {
        if (! is_array($token) || ! in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            continue;
        }

        $isPart = $token[0] === T_ENCAPSED_AND_WHITESPACE;
        $text = $isPart ? PLACE.$token[1].PLACE : stripslashes(substr($token[1], 1, -1));

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            // A sentence that begins or ends with a space is put together with what stands beside it.
            $line = (string) preg_replace(['/^\s+|\s+$/u', '/:[a-zA-Z_]+|%\d*\$?[sd]|\{\$?\w+\}/', '/\s+/u'], [PLACE, PLACE, ' '], $line);
            $where = $file.':'.$token[2];

            if (preg_match('/\p{L}{2,}[^\s\x{E000}]*\s+\S*\p{L}{2,}[^\s\x{E000}]*\s+\S*\p{L}{2,}/u', $line) === 1 || ($whose === 'typed' && preg_match('/^\p{Lu}|\p{Arabic}/u', $line) === 1)) {
                $found[$whose][$line] ??= $where;
            } elseif (str_starts_with($file, 'backend/lang/') && preg_match('/^\P{Lu}*\p{Lu}|\p{Arabic}/u', $line) === 1) {
                $found['labels'][$line] ??= $where;
            }
        }
    }
}

echo json_encode($found, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
