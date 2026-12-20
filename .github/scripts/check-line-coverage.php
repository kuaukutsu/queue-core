<?php

declare(strict_types=1);

$coverageError = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

$checkMetrics = /**
 * @param array{statements: int, coveredstatements: int, files?: int} $counts
 */
static function (SimpleXMLElement $element, array $counts, string $context) use ($coverageError): void {
    $metrics = $element->metrics;
    if (count($metrics) !== 1) {
        $coverageError("Expected exactly one Clover metrics entry for $context.");
    }

    $optionalCounts = [
        'conditionals' => 0,
        'coveredconditionals' => 0,
        'elements' => $counts['statements'],
        'coveredelements' => $counts['coveredstatements'],
    ];
    foreach ($optionalCounts as $attribute => $actual) {
        if (isset($metrics[$attribute])) {
            $counts[$attribute] = $actual;
        }
    }
    foreach ($counts as $attribute => $actual) {
        $value = (string) $metrics[$attribute];
        $reported = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($reported !== $actual) {
            $coverageError("Invalid Clover metrics for $context: $attribute is '$value', expected $actual.");
        }
    }
};

if (count($argv) !== 2) {
    $coverageError('Usage: php .github/scripts/check-line-coverage.php <report.xml>');
}

$report = $argv[1];
if (!is_file($report) || !is_readable($report)) {
    $coverageError("Missing or unreadable Clover report: $report");
}

libxml_use_internal_errors(true);
$xml = simplexml_load_file($report, options: LIBXML_NONET);
if ($xml === false) {
    $error = libxml_get_last_error();
    $reason = $error === false ? 'invalid XML' : trim($error->message);
    $coverageError("Cannot read Clover report $report: $reason");
}

$projects = $xml->xpath('/coverage/project');
if (!is_array($projects) || count($projects) !== 1) {
    $coverageError("Expected exactly one Clover project in $report.");
}
$project = $projects[0];
$files = $project->xpath('file | package/file');
if (!$files) {
    $coverageError("Clover report contains no file coverage: $report");
}
if ($project->xpath('.//file[not(parent::project or parent::package[parent::project])]')) {
    $coverageError("Unexpected nested Clover file entry in $report.");
}

$root = dirname(__DIR__, 2);
$sourcePrefix = $root . '/src/';
$reportStatements = 0;
$reportHits = 0;
$seenFiles = [];
$uncovered = [];
foreach ($files as $file) {
    $name = (string) $file['name'];
    if ($name === '') {
        $coverageError("Clover file entry is missing its name: $report");
    }

    $path = realpath(str_starts_with($name, '/') ? $name : $root . '/' . $name);
    if ($path === false || !is_file($path)) {
        $coverageError("Cannot resolve Clover source file '$name' in $report.");
    }
    if (!str_starts_with($path, $sourcePrefix) || !str_ends_with($path, '.php')) {
        $coverageError("Unexpected Clover source file '$name' in $report; expected a PHP file under src/.");
    }

    $relativePath = substr($path, strlen($root) + 1);
    if (isset($seenFiles[$relativePath])) {
        $coverageError("Duplicate Clover source file '$relativePath' in $report.");
    }
    $seenFiles[$relativePath] = true;

    $source = file($path);
    if ($source === false) {
        $coverageError("Cannot read Clover source file '$relativePath' in $report.");
    }
    $sourceLines = count($source);
    $fileLines = [];
    $fileHits = 0;
    foreach ($file->line as $entry) {
        $line = filter_var((string) $entry['num'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $sourceLines],
        ]);
        $count = filter_var((string) $entry['count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ((string) $entry['type'] !== 'stmt' || $line === false || $count === false) {
            $coverageError("Invalid Clover statement entry for $relativePath in $report; expected line coverage.");
        }
        if (isset($fileLines[$line])) {
            $coverageError("Duplicate Clover statement for $relativePath:$line in $report.");
        }

        $fileLines[$line] = true;
        $fileHits += (int) ($count > 0);
        if ($count === 0) {
            $uncovered[$relativePath][] = $line;
        }
    }

    $fileStatements = count($fileLines);
    $checkMetrics($file, [
        'statements' => $fileStatements,
        'coveredstatements' => $fileHits,
    ], "$relativePath in $report");
    $reportStatements += $fileStatements;
    $reportHits += $fileHits;
}

$checkMetrics($project, [
    'files' => count($seenFiles),
    'statements' => $reportStatements,
    'coveredstatements' => $reportHits,
], "project in $report");
if ($reportStatements === 0 || $reportHits === 0) {
    $coverageError("Clover report $report contains no executed source lines ($reportHits/$reportStatements).");
}

ksort($uncovered);
foreach ($uncovered as $path => $lines) {
    sort($lines);
    foreach ($lines as $line) {
        fwrite(STDERR, "Uncovered: $path:$line\n");
    }
}

if ($uncovered !== []) {
    $coverageError(sprintf(
        'Line coverage: %d/%d. All executable source lines must be hit.',
        $reportHits,
        $reportStatements,
    ));
}

printf("Line coverage: %d/%d (100%%).\n", $reportHits, $reportStatements);
