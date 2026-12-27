<?php
// Keys written twice in one array, over every PHP file of a backend. Usage: php dupkeys.php BACKEND [folder…]
$root = rtrim($argv[1], '/');
require $root.'/vendor/autoload.php';
use PhpParser\{Node, NodeTraverser, NodeVisitorAbstract, ParserFactory};
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$folders = array_slice($argv, 2) ?: ['app', 'config', 'lang', 'routes', 'database', 'tests'];
$found = 0;
foreach ($folders as $folder) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') continue;
        $name = substr($file->getPathname(), strlen($root) + 1);
        $walk = new NodeTraverser;
        $walk->addVisitor(new class($name, $found) extends NodeVisitorAbstract {
            public function __construct(private string $name, private int &$found) {}
            public function enterNode(Node $node) {
                if (! $node instanceof Node\Expr\Array_) return null;
                $seen = [];
                foreach ($node->items as $item) {
                    if ($item === null || $item->key === null) continue;
                    $key = match (true) {
                        $item->key instanceof Node\Scalar\String_ => 's:'.$item->key->value,
                        $item->key instanceof Node\Scalar\Int_ => 'i:'.$item->key->value,
                        $item->key instanceof Node\Expr\ClassConstFetch && $item->key->name instanceof Node\Identifier && $item->key->class instanceof Node\Name => 'c:'.$item->key->class->toString().'::'.$item->key->name->toString(),
                        default => null,
                    };
                    if ($key === null) continue;
                    if (isset($seen[$key])) { echo "{$this->name}:{$item->getStartLine()} {$key} (first on line {$seen[$key]})\n"; $this->found++; }
                    $seen[$key] ??= $item->getStartLine();
                }
                return null;
            }
        });
        $walk->traverse($parser->parse(file_get_contents($file->getPathname())));
    }
}
echo $found === 0 ? "no key stands twice\n" : "$found twice\n";
