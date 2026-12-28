<?php
// Every class named by a `use` statement, and every fully named class in code, has to exist.
[$self, $root] = $argv;
require $root.'/vendor/autoload.php';
$bad = [];
foreach (array_slice($argv, 2) ?: ['app', 'tests', 'database', 'routes', 'config', 'bootstrap'] as $folder) {
    if (! is_dir("$root/$folder")) { continue; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') { continue; }
        $source = file_get_contents($file->getPathname());
        $names = [];
        if (preg_match_all('/^use ((?:App|Tests|Database)\\\\[\w\\\\]+)(?: as \w+)?;/m', $source, $m)) { $names = $m[1]; }
        $code = preg_replace('#/\*.*?\*/|^\s*//[^\n]*#ms', '', $source);
        if (preg_match_all('/(?<![\w\'"])\\\\((?:App|Tests|Database)\\\\[\w\\\\]+)/', $code, $m)) { $names = [...$names, ...$m[1]]; }
        foreach (array_unique($names) as $name) {
            if (str_ends_with($name, '\\')) { continue; }
            $path = match (true) {
                str_starts_with($name, 'App\\') => $root.'/app/'.str_replace('\\', '/', substr($name, 4)).'.php',
                str_starts_with($name, 'Tests\\') => $root.'/tests/'.str_replace('\\', '/', substr($name, 6)).'.php',
                str_starts_with($name, 'Database\\Factories\\') => $root.'/database/factories/'.str_replace('\\', '/', substr($name, 19)).'.php',
                str_starts_with($name, 'Database\\Seeders\\') => $root.'/database/seeders/'.str_replace('\\', '/', substr($name, 17)).'.php',
                default => null,
            };
            if ($path !== null && ! is_file($path) && ! is_dir(substr($path, 0, -4))) {
                $bad[] = substr($file->getPathname(), strlen($root) + 1).': '.$name;
            }
        }
    }
}
sort($bad);
echo $bad === [] ? "every named class exists\n" : implode("\n", array_unique($bad))."\n";
