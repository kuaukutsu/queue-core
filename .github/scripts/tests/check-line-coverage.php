<?php

declare(strict_types=1);

$root = sys_get_temp_dir() . '/clover-gate-' . bin2hex(random_bytes(8));
mkdir("$root/.github/scripts", recursive: true);
mkdir("$root/src");

$gate = "$root/.github/scripts/check-line-coverage.php";
$reportPath = "$root/coverage.xml";
$sources = [
    "$root/src/Encode.php" => "<?php\nfunction encode(): int {\n    return 1;\n}\n",
    "$root/src/Decode.php" => "<?php\nfunction decode(): int {\n    return 2;\n}\n",
    "$root/src/Codec.php" => "<?php\ninterface Codec {}\n",
    "$root/other.php" => "<?php\nfunction unrelated(): int {\n    return 3;\n}\n",
];

$clover = /**
 * @param array<string, array<int, int>> $files
 */
static function (array $files): SimpleXMLElement {
    $coverage = new SimpleXMLElement('<coverage/>');
    $project = $coverage->addChild('project');
    $statements = 0;
    $covered = 0;
    foreach ($files as $path => $lines) {
        $file = $project->addChild('file');
        $file->addAttribute('name', $path);
        $hits = 0;
        foreach ($lines as $number => $count) {
            $line = $file->addChild('line');
            $line->addAttribute('type', 'stmt');
            $line->addAttribute('num', (string) $number);
            $line->addAttribute('count', (string) $count);
            $hits += (int) ($count > 0);
        }
        $metrics = $file->addChild('metrics');
        $metrics->addAttribute('statements', (string) count($lines));
        $metrics->addAttribute('coveredstatements', (string) $hits);
        $statements += count($lines);
        $covered += $hits;
    }
    $metrics = $project->addChild('metrics');
    $metrics->addAttribute('files', (string) count($files));
    $metrics->addAttribute('statements', (string) $statements);
    $metrics->addAttribute('coveredstatements', (string) $covered);

    return $coverage;
};

$check = static function (
    SimpleXMLElement|string $report,
    int $status,
    string $diagnostic,
) use ($gate, $reportPath): void {
    $xml = $report instanceof SimpleXMLElement ? $report->asXML() : $report;
    if ($xml === false || file_put_contents($reportPath, $xml) === false) {
        throw new RuntimeException('Could not write the Clover test report.');
    }

    $command = implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, $gate, $reportPath]));
    exec($command . ' 2>&1', $output, $exitCode);
    $message = implode(PHP_EOL, $output);
    if ($exitCode !== $status || !str_contains($message, $diagnostic)) {
        throw new RuntimeException("Expected status $status and '$diagnostic', got status $exitCode:\n$message");
    }
};

try {
    copy(dirname(__DIR__) . '/check-line-coverage.php', $gate);
    foreach ($sources as $path => $content) {
        file_put_contents($path, $content);
    }
    $complete = [
        "$root/src/Encode.php" => [3 => 1],
        'src/./Decode.php' => [3 => 1],
        'src/Codec.php' => [],
    ];
    $check($clover($complete), 0, 'Line coverage: 2/2 (100%).');
    $check(
        $clover(['src/Encode.php' => [3 => 1], 'src/Decode.php' => [3 => 0]]),
        1,
        'Uncovered: src/Decode.php:3' . PHP_EOL . 'Line coverage: 1/2. All executable source lines must be hit.',
    );

    $incomplete = $clover($complete);
    $incomplete->project->file[1]->metrics['statements'] = '2';
    $incomplete->project->metrics['statements'] = '3';
    $check($incomplete, 1, "statements is '2', expected 1");

    $wrongProjectTotal = $clover($complete);
    $wrongProjectTotal->project->metrics['files'] = '4';
    $check($wrongProjectTotal, 1, "files is '4', expected 3");

    $check('<coverage><project></coverage>', 1, 'Cannot read Clover report');
    $check('<coverage><project/><project/></coverage>', 1, 'Expected exactly one Clover project');
    $check($clover([]), 1, 'Clover report contains no file coverage');
    $check($clover(['src/Codec.php' => []]), 1, 'contains no executed source lines (0/0)');
    $check($clover(['src/Decode.php' => [3 => 0]]), 1, 'contains no executed source lines (0/1)');
    $check($clover($complete + ['src/Gone.php' => [3 => 1]]), 1, "Cannot resolve Clover source file 'src/Gone.php'");
    $check($clover($complete + ['other.php' => [3 => 1]]), 1, "Unexpected Clover source file 'other.php'");
    $check($clover($complete + ['src/Decode.php' => [3 => 1]]), 1, "Duplicate Clover source file 'src/Decode.php'");
    $check($clover(['src/Encode.php' => [3 => 1], 'src/Decode.php' => [99 => 1]]), 1, 'Invalid Clover statement entry');

    $duplicate = $clover($complete);
    $line = $duplicate->project->file[1]->addChild('line');
    $line->addAttribute('type', 'stmt');
    $line->addAttribute('num', '3');
    $line->addAttribute('count', '1');
    $check($duplicate, 1, 'Duplicate Clover statement for src/Decode.php:3');

    fwrite(STDOUT, "Clover coverage gate regression checks passed.\n");
} finally {
    foreach ([$reportPath, $gate, ...array_keys($sources)] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach (["$root/.github/scripts", "$root/.github", "$root/src", $root] as $directory) {
        rmdir($directory);
    }
}
