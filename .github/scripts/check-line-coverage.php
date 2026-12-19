<?php

declare(strict_types=1);

$coverageError = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if (count($argv) !== 3) {
    $coverageError('Usage: php .github/scripts/check-line-coverage.php <igbinary.xml> <no-igbinary-decoder.xml>');
}

$root = dirname(__DIR__, 2);
$sourcePrefix = $root . '/src/';
$coverage = [];

libxml_use_internal_errors(true);

foreach (array_slice($argv, 1) as $report) {
    if (!is_file($report) || !is_readable($report)) {
        $coverageError("Missing or unreadable Clover report: $report");
    }

    $xml = simplexml_load_file($report, options: LIBXML_NONET);
    if ($xml === false) {
        $error = libxml_get_last_error();
        $reason = $error === false ? 'invalid XML' : trim($error->message);
        $coverageError("Cannot read Clover report $report: $reason");
    }

    $files = $xml->xpath('/coverage/project//file');
    if (!$files) {
        $coverageError("Clover report contains no file coverage: $report");
    }

    $reported = 0;
    $hits = 0;
    foreach ($files as $file) {
        $name = (string) $file['name'];
        if ($name === '') {
            $coverageError("Clover file entry is missing its name: $report");
        }

        $path = realpath(str_starts_with($name, '/') ? $name : $root . '/' . $name);
        if ($path === false || !str_starts_with($path, $sourcePrefix)) {
            continue;
        }

        $relativePath = substr($path, strlen($root) + 1);
        foreach ($file->line as $entry) {
            $line = filter_var((string) $entry['num'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $count = filter_var((string) $entry['count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ((string) $entry['type'] !== 'stmt' || $line === false || $count === false) {
                $coverageError("Invalid Clover statement entry for $relativePath in $report; expected line coverage.");
            }

            $coverage[$relativePath][$line] = ($coverage[$relativePath][$line] ?? false) || $count > 0;
            ++$reported;
            $hits += (int) ($count > 0);
        }
    }

    if ($reported === 0 || $hits === 0) {
        $coverageError("Clover report $report contains no executed source lines ($hits/$reported).");
    }
    printf("%s: %d/%d executable source lines hit.\n", basename($report), $hits, $reported);
}

$total = 0;
$missed = 0;
ksort($coverage);
foreach ($coverage as $path => $lines) {
    $total += count($lines);
    ksort($lines);
    foreach ($lines as $line => $hit) {
        if (!$hit) {
            fwrite(STDERR, "Uncovered: $path:$line\n");
            ++$missed;
        }
    }
}

if ($missed > 0) {
    $coverageError(sprintf(
        'Combined line coverage: %d/%d. All executable source lines must be hit.',
        $total - $missed,
        $total,
    ));
}

printf("Combined line coverage: %d/%d (100%%).\n", $total, $total);
