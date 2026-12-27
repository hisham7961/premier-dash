<?php
// callcheck.php ROOT [folder…]: calls to methods that do not exist, or with arguments they do not take.
// Reads $this->prop->m(), $typedParam->m(), Class::m(), new Class(...), $this->m(), Model::query()->scope().
$root = rtrim($argv[1], '/');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use PhpParser\Node; use PhpParser\NodeTraverser; use PhpParser\NodeVisitor\NameResolver; use PhpParser\NodeVisitorAbstract; use PhpParser\ParserFactory;
$folders = array_slice($argv, 2) ?: ['app'];
$parser = (new ParserFactory)->createForNewestSupportedVersion();
final class Calls extends NodeVisitorAbstract {
    public array $found = []; public string $file = ''; private array $classes = []; private array $scopes = [[]];
    private function typeName(?Node $t): ?string {
        if ($t instanceof Node\NullableType) $t = $t->type;
        return $t instanceof Node\Name\FullyQualified ? $t->toString() : null;
    }
    public function enterNode(Node $n) {
        if ($n instanceof Node\Stmt\ClassLike) {
            $props = [];
            foreach ($n->getProperties() as $p) foreach ($p->props as $one) $props[$one->name->toString()] = $this->typeName($p->type);
            foreach ($n->getMethods() as $m) if ($m->name->toString() === '__construct') foreach ($m->params as $p) if ($p->flags !== 0 && $p->var instanceof Node\Expr\Variable) $props[(string) $p->var->name] = $this->typeName($p->type);
            $this->classes[] = ['name' => $n->namespacedName?->toString(), 'props' => $props, 'trait' => $n instanceof Node\Stmt\Trait_, 'extends' => $n instanceof Node\Stmt\Class_ && $n->extends ? $n->extends->toString() : null];
        }
        if ($n instanceof Node\FunctionLike) {
            $vars = $n instanceof Node\Expr\ArrowFunction || $n instanceof Node\Expr\Closure ? end($this->scopes) : [];
            foreach ($n->getParams() as $p) if ($p->var instanceof Node\Expr\Variable && is_string($p->var->name)) $vars[$p->var->name] = $p->variadic ? null : $this->typeName($p->type);
            $this->scopes[] = $vars;
        }
        if ($n instanceof Node\Expr\Assign && $n->var instanceof Node\Expr\Variable && is_string($n->var->name)) {
            $k = array_key_last($this->scopes);
            $this->scopes[$k][$n->var->name] = $n->expr instanceof Node\Expr\New_ && $n->expr->class instanceof Node\Name ? $n->expr->class->toString() : null;
        }
        if ($n instanceof Node\Expr\New_ && $n->class instanceof Node\Name) { $c = $this->real($n->class->toString()); if ($c && class_exists($c)) { $r = (new ReflectionClass($c))->getConstructor(); if ($r) $this->args($r, $n->args, "new $c", $n); } }
        if ($n instanceof Node\Expr\StaticCall && $n->class instanceof Node\Name && $n->name instanceof Node\Identifier) $this->call($this->real($n->class->toString()), $n->name->toString(), $n, true);
        if (($n instanceof Node\Expr\MethodCall || $n instanceof Node\Expr\NullsafeMethodCall) && $n->name instanceof Node\Identifier) {
            $on = $n->var; $type = null;
            if ($on instanceof Node\Expr\Variable && $on->name === 'this') $type = end($this->classes)['trait'] ?? true ? null : (end($this->classes)['name'] ?? null);
            elseif ($on instanceof Node\Expr\Variable && is_string($on->name)) $type = end($this->scopes)[$on->name] ?? null;
            elseif ($on instanceof Node\Expr\PropertyFetch && $on->var instanceof Node\Expr\Variable && $on->var->name === 'this' && $on->name instanceof Node\Identifier) $type = end($this->classes)['props'][$on->name->toString()] ?? null;
            elseif ($on instanceof Node\Expr\New_ && $on->class instanceof Node\Name) $type = $this->real($on->class->toString());
            elseif ($on instanceof Node\Expr\FuncCall && $on->name instanceof Node\Name && in_array($on->name->toString(), ['app', 'resolve'], true) && ($on->args[0]->value ?? null) instanceof Node\Expr\ClassConstFetch && $on->args[0]->value->class instanceof Node\Name) $type = $on->args[0]->value->class->toString();
            elseif ($on instanceof Node\Expr\StaticCall && $on->class instanceof Node\Name && $on->name instanceof Node\Identifier && $on->name->toString() === 'query') {
                $model = $this->real($on->class->toString());
                if ($model && is_subclass_of($model, Illuminate\Database\Eloquent\Model::class)) {
                    $m = $n->name->toString();
                    $ok = method_exists(Illuminate\Database\Eloquent\Builder::class, $m) || method_exists(Illuminate\Database\Query\Builder::class, $m) || method_exists($model, 'scope'.ucfirst($m)) || method_exists($model, $m)
                        || Illuminate\Database\Eloquent\Builder::hasGlobalMacro($m) || in_array($m, ['withTrashed', 'onlyTrashed', 'withoutLegalEntityScope', 'withoutCompanyScope'], true) || str_starts_with($m, 'where') || self::macro($model, $m);
                    if (! $ok) $this->say($n, class_basename($model)."::query()->$m() does not exist");
                }
            }
            if ($type) $this->call($type, $n->name->toString(), $n, false);
        }
    }
    private static function macro(string $model, string $m): bool { try { return $model::query()->hasMacro($m); } catch (Throwable) { return false; } }
    public function leaveNode(Node $n) { if ($n instanceof Node\Stmt\ClassLike) array_pop($this->classes); if ($n instanceof Node\FunctionLike) array_pop($this->scopes); }
    private function real(string $name): ?string { $c = end($this->classes); return match ($name) { 'self', 'static' => $c['trait'] ?? true ? null : ($c['name'] ?? null), 'parent' => $c['extends'] ?? null, default => $name }; }
    private function call(?string $class, string $method, Node $n, bool $static): void {
        if ($class === null || (! class_exists($class) && ! interface_exists($class) && ! enum_exists($class) && ! trait_exists($class))) return;
        if (! str_starts_with($class, 'App\\') && ! str_starts_with($class, 'Tests\\')) return;
        if (! method_exists($class, $method)) {
            if (method_exists($class, '__call') || method_exists($class, '__callStatic')) {
                if (is_subclass_of($class, Illuminate\Database\Eloquent\Model::class) && $static && ! method_exists($class, 'scope'.ucfirst($method)) && ! method_exists(Illuminate\Database\Eloquent\Builder::class, $method) && ! method_exists(Illuminate\Database\Query\Builder::class, $method) && ! str_starts_with($method, 'where')) $this->say($n, "$class::$method() does not exist");
                return;
            }
            $this->say($n, "$class::$method() does not exist"); return;
        }
        $r = new ReflectionMethod($class, $method);
        if ($static && ! $r->isStatic() && $n instanceof Node\Expr\StaticCall && ! in_array($n->class->toString(), ['parent', 'self', 'static'], true)) { $me = end($this->classes)['name'] ?? null; if (! $me || ! is_a($me, $class, true)) $this->say($n, "$class::$method() is not static"); }
        if ($r->isPrivate() && ($me = end($this->classes)['name'] ?? null) !== $r->getDeclaringClass()->getName() && ! ($me && in_array($r->getDeclaringClass()->getName(), class_uses_recursive($me), true))) { if (! $r->getDeclaringClass()->isTrait()) $this->say($n, "$class::$method() is private"); }
        $this->args($r, $n->args, "$class::$method()", $n);
    }
    private function args(ReflectionMethod $r, array $args, string $what, Node $n): void {
        $names = []; $count = 0; foreach ($args as $a) { if (! $a instanceof Node\Arg || $a->unpack) return; if ($a->name) $names[] = $a->name->toString(); else $count++; }
        $params = $r->getParameters(); $known = array_map(fn ($p) => $p->getName(), $params);
        $variadic = $params !== [] && end($params)->isVariadic();
        foreach ($names as $x) if (! in_array($x, $known, true) && ! $variadic) $this->say($n, "$what takes no \${$x}");
        if ($count > count($params) && ! $variadic) $this->say($n, "$what takes ".count($params)." and is given $count");
        foreach ($params as $i => $p) if (! $p->isOptional() && $i >= $count && ! in_array($p->getName(), $names, true)) { $this->say($n, "$what is not given \${$p->getName()}"); break; }
    }
    private function say(Node $n, string $what): void { $this->found[] = $this->file.':'.$n->getStartLine().'  '.$what; }
}
$v = new Calls; $t = new NodeTraverser; $t->addVisitor(new NameResolver); $t->addVisitor($v); $files = 0;
foreach ($folders as $folder) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') continue;
    $v->file = str_replace($root.'/', '', $f->getPathname()); $files++;
    try { $t->traverse($parser->parse(file_get_contents($f->getPathname()))); } catch (Throwable $e) { echo $v->file.'  '.$e->getMessage()."\n"; }
}
echo implode("\n", array_unique($v->found)), "\n$files files, ".count(array_unique($v->found))." found\n";
