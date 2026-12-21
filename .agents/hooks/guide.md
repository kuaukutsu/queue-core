# Workflow guide

Run commands from the repository root after installing Composer dependencies.

- Unit tests — run `vendor/bin/testo --suite=Unit --no-coverage`. CI runs Unit and static analysis on PHP 8.3, 8.4 and 8.5.
- Static analysis — run `vendor/bin/phpcs`, `vendor/bin/psalm --stats --output-format=github` and `vendor/bin/phpstan analyse --error-format=github`. `composer check` starts with `php-cs-fixer fix`, which can modify files.
- Mutation tests — after Unit passes, create the log directory with `mkdir -p runtime/logs` and run `vendor/bin/infection --threads=max --no-interaction`. CI uses PHP 8.3 with PCOV.
