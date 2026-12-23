<?php
// undefined.php ROOT: `$this` in a static function, and variables that are read and nowhere set.
$root = rtrim($argv[1], '/');
require $root.'/vendor/autoload.php';
use PhpParser\Node; use PhpParser\NodeTraverser; use PhpParser\NodeVisitorAbstract; use PhpParser\ParserFactory; use PhpParser\Node\Expr;
$parser = (new ParserFactory)->createForNewestSupportedVersion();
/** Every node under this one, functions of its own left out. */
function under(Node $n, bool $first = true): iterable {
    if (! $first && ($n instanceof Node\FunctionLike || $n instanceof Node\Stmt\ClassLike)) { yield $n; return; }
    yield $n;
    foreach ($n->getSubNodeNames() as $name) {
        $sub = $n->$name;
        foreach (is_array($sub) ? $sub : [$sub] as $one) if ($one instanceof Node) yield from under($one, false);
    }
}
function look(Node\FunctionLike $f, bool $static, array $outer, string $file, array &$found): void {
    $isStatic = $static || ($f instanceof Node\Stmt\ClassMethod && $f->isStatic()) || (($f instanceof Expr\Closure || $f instanceof Expr\ArrowFunction) && $f->static);
    $has = [];
    foreach ($f->getParams() as $p) if (is_string($p->var->name)) $has[$p->var->name] = true;
    if ($f instanceof Expr\Closure) foreach ($f->uses as $u) {
        if (! isset($outer[$u->var->name]) && ! $u->byRef && ! isset($outer['*'])) $found[] = "{$file}:{$u->getStartLine()} use (\${$u->var->name}) of nothing";
        $has[$u->var->name] = true;
    }
    if ($f instanceof Expr\ArrowFunction) $has += $outer;
    $body = $f instanceof Expr\ArrowFunction ? [$f->expr] : ($f->getStmts() ?? []);
    $reads = []; $inner = []; $set = $has;
    foreach ($body as $s) foreach (under($s, false) as $n) {
        if ($n instanceof Node\FunctionLike) { $inner[] = $n; if ($n instanceof Expr\Closure) foreach ($n->uses as $u) if ($u->byRef) $set[$u->var->name] = true; continue; }
        if ($n instanceof Expr\FuncCall && $n->name instanceof Node\Name && in_array($n->name->toString(), ['compact', 'extract', 'get_defined_vars'], true)) $set['*'] = true;
        if ($n instanceof Expr\Variable && ! is_string($n->name)) $set['*'] = true;
        $targets = match (true) {
            $n instanceof Expr\Assign, $n instanceof Expr\AssignRef, $n instanceof Expr\AssignOp => [$n->var],
            $n instanceof Node\Stmt\Foreach_ => array_filter([$n->keyVar, $n->valueVar]),
            $n instanceof Node\Stmt\Catch_ => array_filter([$n->var]),
            $n instanceof Node\Stmt\Static_ => array_map(fn ($v) => $v->var, $n->vars),
            $n instanceof Node\Stmt\Global_ => $n->vars,
            // Handed on by reference it may be filled there.
            $n instanceof Expr\FuncCall, $n instanceof Expr\MethodCall, $n instanceof Expr\StaticCall => $n instanceof Expr\FuncCall && $n->name instanceof Node\Name && in_array(strtolower($n->name->getLast()), ['preg_match', 'preg_match_all', 'exec', 'openssl_sign', 'proc_open', 'similar_text', 'getopt', 'str_replace', 'preg_replace_callback', 'openssl_encrypt', 'openssl_public_encrypt', 'openssl_pkey_export', 'openssl_seal', 'stream_select', 'getmxrr', 'sscanf', 'parse_str', 'is_callable', 'curl_multi_exec', 'headers_sent'], true) ? array_map(fn ($a) => $a->value ?? null, $n->args) : [],
            default => [],
        };
        while ($targets) {
            $t = array_pop($targets);
            if ($t instanceof Expr\Variable && is_string($t->name)) $set[$t->name] = true;
            if ($t instanceof Expr\ArrayDimFetch || $t instanceof Expr\PropertyFetch) $targets[] = $t->var;
            if ($t instanceof Expr\List_ || $t instanceof Expr\Array_) foreach ($t->items as $i) if ($i) $targets[] = $i->value;
        }
        if ($n instanceof Expr\Variable && is_string($n->name)) $reads[$n->name] ??= $n->getStartLine();
    }
    foreach ($reads as $name => $line) {
        if ($name === 'this') { if ($isStatic) $found[] = "{$file}:{$line} \$this in a static function"; continue; }
        if (! isset($set[$name]) && ! isset($set['*'])) $found[] = "{$file}:{$line} \${$name} is set nowhere";
    }
    foreach ($inner as $i) look($i, $isStatic, $set, $file, $found);
}
$found = []; $files = 0;
foreach (array_slice($argv, 2) ?: ['app', 'routes', 'database', 'bootstrap', 'config'] as $folder)
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/cache/')) continue;
        $files++; $path = substr($file->getPathname(), strlen($root) + 1);
        $t = new NodeTraverser; $t->addVisitor(new class($path, $found) extends NodeVisitorAbstract {
            public function __construct(private string $path, private array &$found) {}
            public function enterNode(Node $n) {
                if ($n instanceof Node\Stmt\ClassMethod || $n instanceof Node\Stmt\Function_) { look($n, false, [], $this->path, $this->found); return NodeVisitorAbstract::DONT_TRAVERSE_CHILDREN; }
                // At the top of a file, as in the routes.
                if ($n instanceof Expr\Closure || $n instanceof Expr\ArrowFunction) { look($n, false, ['*' => true], $this->path, $this->found); return NodeVisitorAbstract::DONT_TRAVERSE_CHILDREN; }
            }
        });
        $t->traverse($parser->parse(file_get_contents($file->getPathname())));
    }
echo $files, " files\n", implode("\n", array_unique($found)), "\n";
