<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Jobs;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Timer;
use Idei\Usim\Concerns\InteractsWithTrackedJobs;
use PhpParser\Node;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\ParserFactory;

/**
 * Idempotently instruments an existing USIM Screen PHP class and its sibling `.layout.yaml`
 * with `InteractsWithTrackedJobs`, inline status controls, opt-in email switch, `job_subject`,
 * and live `jobs.<subject>` topic refresh configuration.
 */
final class ScreenJobsPatcher
{
    public function patchPhpScreen(
        string $source,
        string $className,
        ?string $jobFqcn = null,
        ?string $subjectOverride = null,
    ): string {
        $info = $this->inspectPhpClass($source, $className);
        if ($info === null) {
            return $source;
        }

        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $importsToAdd = [
            Button::class,
            Checkbox::class,
            NewLabel::class,
            Timer::class,
            InteractsWithTrackedJobs::class,
        ];
        if ($jobFqcn !== null && trim($jobFqcn) !== '') {
            $importsToAdd[] = ltrim(trim($jobFqcn), '\\');
        }

        $missingImports = array_values(array_filter(
            array_unique($importsToAdd),
            static fn (string $fqcn): bool => ! in_array($fqcn, $info['imports'], true),
        ));

        $patched = $source;
        if ($missingImports !== []) {
            $patched = $this->insertImports($patched, $missingImports, $newline);
        }

        if (! in_array('InteractsWithTrackedJobs', $info['traits'], true)
            && ! in_array(InteractsWithTrackedJobs::class, $info['traits'], true)
        ) {
            $patched = $this->insertTraitUse($patched, $className, 'InteractsWithTrackedJobs', $newline);
        }

        $propertiesToAdd = [];
        $expectedProps = [
            'lbl_job_status' => 'protected NewLabel $lbl_job_status;',
            'chk_notify_job_email' => 'protected Checkbox $chk_notify_job_email;',
            'btn_run_job' => 'protected Button $btn_run_job;',
            'tmr_auto_refresh' => 'protected Timer $tmr_auto_refresh;',
        ];
        foreach ($expectedProps as $propName => $declaration) {
            if (! in_array($propName, $info['properties'], true)) {
                $propertiesToAdd[] = $declaration;
            }
        }

        $methodsToAdd = [];
        if ($subjectOverride !== null && trim($subjectOverride) !== '' && ! in_array('trackedJobSubjectType', $info['methods'], true)) {
            $exportedSubject = var_export(trim($subjectOverride), true);
            $methodsToAdd[] = <<<PHP
    protected function trackedJobSubjectType(): string
    {
        return {$exportedSubject};
    }
PHP;
        }

        if (! in_array('onRunTrackedJob', $info['methods'], true)) {
            $methodsToAdd[] = $this->buildRunTrackedJobMethod($jobFqcn);
        }

        $hasMasterDetail = in_array('InteractsWithMasterDetail', $info['traits'], true)
            || in_array('Idei\\Usim\\Concerns\\InteractsWithMasterDetail', $info['traits'], true);

        if (! $hasMasterDetail && ! in_array('onRefresh', $info['methods'], true)) {
            $methodsToAdd[] = <<<'PHP'
    public function onRefresh(): void
    {
        $this->synchronizeTrackedJobsLifecycle(reload: false);
    }
PHP;
        }

        if ($propertiesToAdd !== [] || $methodsToAdd !== []) {
            $patched = $this->insertMembersIntoClass($patched, $propertiesToAdd, $methodsToAdd, $newline);
        }

        return $patched;
    }

    public function patchLayoutYaml(
        string $yaml,
        string $subjectType,
        string $topic,
        ?int $pollSeconds = null,
    ): string {
        $newline = str_contains($yaml, "\r\n") ? "\r\n" : "\n";
        $lines = preg_split("/\r\n|\n|\r/", $yaml) ?: [];

        $lines = $this->ensureMasterCollectionJobSubject($lines, $subjectType);
        $lines = $this->ensureJobControlsBlock($lines);
        $lines = $this->ensureRefreshBlock($lines, $topic, $pollSeconds);

        return rtrim(implode($newline, $lines)).$newline;
    }

    /**
     * @return array{imports: list<string>, traits: list<string>, properties: list<string>, methods: list<string>}|null
     */
    private function inspectPhpClass(string $source, string $className): ?array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $ast = $parser->parse($source);
        if ($ast === null) {
            return null;
        }

        $imports = [];
        $traits = [];
        $properties = [];
        $methods = [];
        $foundClass = false;

        $scanStatements = static function (array $stmts) use (&$imports, &$traits, &$properties, &$methods, &$foundClass, $className): void {
            foreach ($stmts as $stmt) {
                if ($stmt instanceof Use_) {
                    foreach ($stmt->uses as $use) {
                        $imports[] = ltrim($use->name->toString(), '\\');
                    }
                }

                if ($stmt instanceof Class_ && $stmt->name instanceof Identifier && $stmt->name->toString() === $className) {
                    $foundClass = true;
                    foreach ($stmt->stmts as $member) {
                        if ($member instanceof TraitUse) {
                            foreach ($member->traits as $trait) {
                                $traits[] = ltrim($trait->toString(), '\\');
                            }
                        } elseif ($member instanceof Property) {
                            foreach ($member->props as $prop) {
                                $properties[] = $prop->name->toString();
                            }
                        } elseif ($member instanceof ClassMethod) {
                            $methods[] = $member->name->toString();
                        }
                    }
                }
            }
        };

        foreach ($ast as $node) {
            if ($node instanceof Namespace_) {
                $scanStatements($node->stmts);
            }
        }

        if (! $foundClass) {
            $scanStatements($ast);
        }

        return $foundClass
            ? [
                'imports' => $imports,
                'traits' => $traits,
                'properties' => $properties,
                'methods' => $methods,
            ]
            : null;
    }

    /**
     * @param  list<string>  $missingImports
     */
    private function insertImports(string $source, array $missingImports, string $newline): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];
        $lastUseIdx = null;
        $namespaceIdx = null;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^namespace\s+[^;]+;/', $line) === 1) {
                $namespaceIdx = $idx;
            }
            if (preg_match('/^use\s+[^;]+;/', $line) === 1) {
                $lastUseIdx = $idx;
            }
        }

        $importLines = array_map(static fn (string $fqcn): string => "use {$fqcn};", $missingImports);

        if ($lastUseIdx !== null) {
            array_splice($lines, $lastUseIdx + 1, 0, $importLines);
        } elseif ($namespaceIdx !== null) {
            array_splice($lines, $namespaceIdx + 1, 0, ['', ...$importLines]);
        }

        return implode($newline, $lines);
    }

    private function insertTraitUse(string $source, string $className, string $traitShort, string $newline): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];
        $classIdx = null;
        $openBraceIdx = null;
        $lastTraitIdx = null;

        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            if ($classIdx === null && preg_match('/\bclass\s+'.preg_quote($className, '/').'\b/', $lines[$i]) === 1) {
                $classIdx = $i;
                if (str_contains($lines[$i], '{')) {
                    $openBraceIdx = $i;
                }

                continue;
            }

            if ($classIdx !== null && $openBraceIdx === null && str_contains($lines[$i], '{')) {
                $openBraceIdx = $i;

                continue;
            }

            if ($openBraceIdx !== null) {
                if (preg_match('/^\s+use\s+[^;]+;/', $lines[$i]) === 1) {
                    $lastTraitIdx = $i;
                } elseif (preg_match('/^\s+(?:public|protected|private)\s+/', $lines[$i]) === 1) {
                    break;
                }
            }
        }

        $traitLine = "    use {$traitShort};";

        if ($lastTraitIdx !== null) {
            array_splice($lines, $lastTraitIdx + 1, 0, [$traitLine]);
        } elseif ($openBraceIdx !== null) {
            array_splice($lines, $openBraceIdx + 1, 0, [$traitLine, '']);
        }

        return implode($newline, $lines);
    }

    /**
     * @param  list<string>  $propertiesToAdd
     * @param  list<string>  $methodsToAdd
     */
    private function insertMembersIntoClass(string $source, array $propertiesToAdd, array $methodsToAdd, string $newline): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $source) ?: [];

        if ($propertiesToAdd !== []) {
            $insertIdx = null;
            $count = count($lines);
            for ($i = 0; $i < $count; $i++) {
                if (preg_match('/^\s+(?:public|protected|private)\s+(?:static\s+)?(?:\??[A-Za-z_\\\\|]+\s+)?\$[A-Za-z0-9_]+\s*[=;]/', $lines[$i]) === 1) {
                    $insertIdx = $i;
                }
                if (preg_match('/^\s+(?:public|protected|private)\s+function\s+/', $lines[$i]) === 1) {
                    if ($insertIdx === null) {
                        $insertIdx = max(0, $i - 1);
                    }
                    break;
                }
            }

            if ($insertIdx === null) {
                for ($i = count($lines) - 1; $i >= 0; $i--) {
                    if (trim($lines[$i]) === '}') {
                        $insertIdx = max(0, $i - 1);
                        break;
                    }
                }
            }

            $propBlock = [];
            foreach ($propertiesToAdd as $prop) {
                $propBlock[] = '';
                $propBlock[] = '    '.$prop;
            }

            if ($insertIdx !== null) {
                array_splice($lines, $insertIdx + 1, 0, $propBlock);
            }
        }

        if ($methodsToAdd !== []) {
            $closingIdx = null;
            for ($i = count($lines) - 1; $i >= 0; $i--) {
                if (trim($lines[$i]) === '}') {
                    $closingIdx = $i;
                    break;
                }
            }

            if ($closingIdx !== null) {
                $methodBlock = [];
                foreach ($methodsToAdd as $method) {
                    $methodBlock[] = '';
                    foreach (explode("\n", $method) as $mLine) {
                        $methodBlock[] = $mLine;
                    }
                }
                array_splice($lines, $closingIdx, 0, $methodBlock);
            }
        }

        return implode($newline, $lines);
    }

    private function buildRunTrackedJobMethod(?string $jobFqcn): string
    {
        if ($jobFqcn !== null && trim($jobFqcn) !== '') {
            $jobShort = class_basename(ltrim(trim($jobFqcn), '\\'));

            return <<<PHP
    /**
     * @param  array<string, mixed>  \$params
     */
    public function onRunTrackedJob(array \$params = []): void
    {
        \$subjectId = \$this->resolveActiveTrackedSubjectId();
        if (\$subjectId === null) {
            return;
        }

        \$this->dispatchTrackedJob(new {$jobShort}(subjectId: \$subjectId));
        \$this->toast((string) __('usim::jobs.messages.dispatched'), 'info');
    }
PHP;
        }

        return <<<'PHP'
    /**
     * @param  array<string, mixed>  $params
     */
    public function onRunTrackedJob(array $params = []): void
    {
        // Replace with $this->dispatchTrackedJob(new YourTrackedJob(...));
        $this->toast((string) __('usim::jobs.messages.dispatched'), 'info');
    }
PHP;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function ensureMasterCollectionJobSubject(array $lines, string $subjectType): array
    {
        $targets = ['tbl_items', 'grd_items', 'lst_items'];
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $matched = false;
            foreach ($targets as $target) {
                if (preg_match('/^(\s*)-\s+'.preg_quote($target, '/').':\s*$/', $lines[$i], $m) === 1) {
                    $baseIndent = strlen($m[1]);
                    $childIndent = str_repeat(' ', $baseIndent + 8);
                    $hasJobSubject = false;
                    $serviceIdx = null;

                    for ($j = $i + 1; $j < $count; $j++) {
                        if (trim($lines[$j]) === '') {
                            continue;
                        }
                        $indent = strlen($lines[$j]) - strlen(ltrim($lines[$j], ' '));
                        if ($indent <= $baseIndent) {
                            break;
                        }
                        if (preg_match('/^\s+job_subject\s*:/', $lines[$j]) === 1) {
                            $hasJobSubject = true;
                            break;
                        }
                        if (preg_match('/^(\s+)service\s*:/', $lines[$j], $sm) === 1) {
                            $serviceIdx = $j;
                            $childIndent = $sm[1];
                        }
                    }

                    if (! $hasJobSubject && $serviceIdx !== null) {
                        array_splice($lines, $serviceIdx + 1, 0, ["{$childIndent}job_subject: {$subjectType}"]);
                        $count = count($lines);
                    }
                    $matched = true;
                    break;
                }
            }
            if ($matched) {
                continue;
            }
        }

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function ensureJobControlsBlock(array $lines): array
    {
        $joined = implode("\n", $lines);
        if (str_contains($joined, 'btn_run_job:') || str_contains($joined, 'chk_notify_job_email:') || str_contains($joined, 'cnt_job_controls:')) {
            return $lines;
        }

        $count = count($lines);
        // Prefer inserting inside `cnt_detail_form` before `cnt_form_actions` for Master-Detail layouts
        for ($i = 0; $i < $count; $i++) {
            if (preg_match('/^(\s*)-\s+cnt_form_actions:\s*$/', $lines[$i], $m) === 1) {
                $itemIndent = $m[1];
                $block = $this->renderJobControlsYaml($itemIndent, spanTwo: true);
                array_splice($lines, $i, 0, [...$block, '']);

                return $lines;
            }
        }

        // Otherwise insert at the end of root `grid.children:`
        $inRootGrid = false;
        $childrenIndent = null;
        $itemIndent = null;
        $lastRootChildEnd = null;

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];
            if (trim($line) === '') {
                continue;
            }

            $indent = strlen($line) - strlen(ltrim($line, ' '));
            if ($indent === 0) {
                if ($inRootGrid) {
                    $lastRootChildEnd = $i;
                    break;
                }
                if (preg_match('/^grid:\s*$/', $line) === 1) {
                    $inRootGrid = true;
                }

                continue;
            }

            if ($inRootGrid && $childrenIndent === null && preg_match('/^(\s+)children:\s*$/', $line, $m) === 1) {
                $childrenIndent = strlen($m[1]);

                continue;
            }

            if ($inRootGrid && $childrenIndent !== null && $itemIndent === null && preg_match('/^(\s+)-\s+/', $line, $m) === 1) {
                $itemIndent = $m[1];
            }
        }

        if ($inRootGrid && $itemIndent !== null) {
            $insertAt = $lastRootChildEnd ?? $count;
            while ($insertAt > 0 && trim($lines[$insertAt - 1]) === '') {
                $insertAt--;
            }
            $block = $this->renderJobControlsYaml($itemIndent, spanTwo: false);
            array_splice($lines, $insertAt, 0, $block);
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function renderJobControlsYaml(string $indent, bool $spanTwo): array
    {
        $p1 = $indent.'    ';
        $p2 = $indent.'      ';
        $p3 = $indent.'        ';

        $lines = [
            "{$indent}- cnt_job_controls:",
        ];
        if ($spanTwo) {
            $lines[] = "{$p1}span: 2";
        }
        $lines[] = "{$p1}appearance: subtle";
        $lines[] = "{$p1}padding: s";
        $lines[] = "{$p1}grid:";
        $lines[] = "{$p2}cols: [1fr, auto, auto]";
        $lines[] = "{$p2}gap: s";
        $lines[] = "{$p2}align: center";
        $lines[] = "{$p2}children:";
        $lines[] = "{$p3}- lbl_job_status:       { style: secondary, size: small }";
        $lines[] = "{$p3}- chk_notify_job_email: { variant: switch, on_change: toggle_job_email_opt_in }";
        $lines[] = "{$p3}- btn_run_job:          { style: info, size: small, action: run_tracked_job }";

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function ensureRefreshBlock(array $lines, string $topic, ?int $pollSeconds): array
    {
        $count = count($lines);
        $refreshStart = null;
        $refreshEnd = $count;

        for ($i = 0; $i < $count; $i++) {
            if (preg_match('/^refresh:\s*$/', $lines[$i]) === 1) {
                $refreshStart = $i;
                for ($j = $i + 1; $j < $count; $j++) {
                    if (trim($lines[$j]) !== '' && (strlen($lines[$j]) - strlen(ltrim($lines[$j], ' '))) === 0) {
                        $refreshEnd = $j;
                        break;
                    }
                }
                break;
            }
        }

        if ($refreshStart === null) {
            $newBlock = [
                '',
                'refresh:',
                '  action: refresh',
                '  on_focus: true',
            ];
            if ($pollSeconds !== null) {
                $newBlock[] = '  interval: '.($pollSeconds * 1000);
                $newBlock[] = '  pause_when_hidden: true';
            }
            $newBlock[] = '  topics:';
            $newBlock[] = '    - '.$topic;

            return [...$lines, ...$newBlock];
        }

        $section = array_slice($lines, $refreshStart, $refreshEnd - $refreshStart);
        $hasTopic = false;
        $topicsIdx = null;
        $topicsInsertIdx = count($section);

        foreach ($section as $idx => $line) {
            if (preg_match('/^\s+-\s+'.preg_quote($topic, '/').'\s*$/', $line) === 1) {
                $hasTopic = true;
            }
            if (preg_match('/^\s+topics:\s*$/', $line) === 1) {
                $topicsIdx = $idx;
                $topicsInsertIdx = $idx + 1;
                for ($k = $idx + 1; $k < count($section); $k++) {
                    if (trim($section[$k]) === '') {
                        continue;
                    }
                    if (preg_match('/^\s+-\s+/', $section[$k]) === 1) {
                        $topicsInsertIdx = $k + 1;
                    } else {
                        break;
                    }
                }
            }
        }

        if (! $hasTopic) {
            if ($topicsIdx !== null) {
                array_splice($section, $topicsInsertIdx, 0, ['    - '.$topic]);
            } else {
                $section[] = '  topics:';
                $section[] = '    - '.$topic;
            }
        }

        if ($pollSeconds !== null) {
            $intervalMs = $pollSeconds * 1000;
            $updatedInterval = false;
            foreach ($section as $idx => $line) {
                if (preg_match('/^\s+interval\s*:/', $line) === 1) {
                    $section[$idx] = "  interval: {$intervalMs}";
                    $updatedInterval = true;
                    break;
                }
            }
            if (! $updatedInterval) {
                array_splice($section, 1, 0, ["  interval: {$intervalMs}", '  pause_when_hidden: true']);
            }
        }

        array_splice($lines, $refreshStart, $refreshEnd - $refreshStart, $section);

        return $lines;
    }
}
