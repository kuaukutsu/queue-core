# Repository Guidelines

## Project Overview

## Documentation

- Keep feature specs and implementation plans local under `.perplexity/`. Use `.perplexity/superpowers/specs/` and `.perplexity/superpowers/plans/` for Superpowers documents. These are working documents for implementation. After release, the code is the source of truth for feature behavior.
- Record lasting decisions and principles in ADRs, PDRs, or DDRs. Store these records in the tracked `docs/` directory.

## Security & Configuration

Do not commit credentials or populated local environment files. Keep secrets in the documented local env files and provide only placeholder values in examples. Avoid weakening VPN checks or exposing credentials in image build output.

## GitHub CLI

- Use `gh` for GitHub and pull request operations. The container entrypoint exports `GH_TOKEN` from `/run/secrets/agent.env` to the process started by `docker run` and calls `gh auth setup-git` to configure the Git credential helper.
- The Herdr bridge in `.perplexity/herdr.mk` launches through `docker exec`, which starts with the container's configured environment. Use an inherited `GH_TOKEN` when available. Otherwise read only that entry from `/run/secrets/agent.env` and pass it to the command environment. Verify access with `gh repo view` before starting an interactive login.
- Keep the token in the command environment and out of logs, command arguments, and repository files. Use the same environment with `gh auth git-credential` for HTTPS Git authentication. If `origin` uses SSH, set an HTTPS push URL for the Git invocation with `git -c remote.origin.pushurl=https://github.com/OWNER/REPO.git push -u origin HEAD`.

## Communication Guidelines

- write all code and code comments in English
- communicate with the user in Russian

## PHP Subagents

- Delegate PHP implementation to `php_engineer`.
- Delegate PHP code review to `php_reviewer`.
- Before delegating PHP test writing, check which test frameworks are installed in the project. If only PHPUnit is installed, use `test_phpunit_writer`. If only Testo is installed, use the Testo template that matches the workflow below. If both are installed or neither is installed, ask the user which framework to use before delegating.
- When using Testo, prefer TDD for new features. Start with `test_testo_writer_tdd` to write and verify a failing test for the agreed behavior. Delegate implementation to `php_engineer` and rerun the same test afterward. Use `test_testo_writer` when adding tests to existing behavior outside TDD.

## Fleet Orchestrator Pause

- Pause the fleet when the orchestrator or any worker receives a usage notice showing 15% or less remaining in the current five-hour limit. Stop dispatching assignments and starting new checks.
- Ask active workers to save their current changes and report what is complete, verified, or pending before ending their turns. Once they have finished, clean up their Herdr terminals. Preserve their worktrees, branches, local commits, and any uncommitted changes for resumption.
- Save a checkpoint under `.perplexity/status/` with the worktree paths, relevant commit IDs, verification results, open blockers, and the next steps. Report the checkpoint path and outstanding work to the user and the parent terminal, if named.

## Branch and Worktree Cleanup

- After a pull request is merged, verify that its changes are in the target branch. Remove the worktrees and local and remote branches you created for that work. Preserve any unmerged changes and workspaces used for other tasks.
- During task cleanup, use `hc ls --all` and the recorded terminal IDs to identify terminals opened for implementation, testing, and review. Stop live task terminals with `hc kill <id>` and remove any finished task terminals that remain with `hc rm <id>`. Run `hc ls --all` again to verify the task terminals are gone. Preserve terminals used for other work.

## Working with Herdr (`hc`)

You run inside a Linux Docker container. The `hc` CLI in this container talks to a herdr-core that also runs here. The host's Herdr App shows this core as a remote machine, so every terminal you create is visible to the user there.

- Use `hc` to create and manage terminals. Consult `hc --skill` and `hc <command> --help` for the installed CLI.
- Terminals you create already live in this container, with the same network (VPN), filesystem (`/app`), user, and credentials. Do not try to reach the host, and do not use `docker`, `make`, or `ssh` to start sub-agents.
- Record the terminal ID returned by `hc run`. Check `first_message.sent` and inspect `hc get <id>` and `hc read <id>` if delivery failed. Check progress with `hc ls` and `hc wait <id>`.
- Give each sub-agent a narrow, self-contained task and its own working area. Do not let two sub-agents edit the same files at once.
- Stop terminals you no longer need.

# Command output (RTK)

Prefix supported commands with `rtk` to condense stdout/stderr before reading it:
- Git & CI: `rtk git` (status, diff, log, push, pull), `rtk gh` (pr, run, issue)
- Go: `rtk go` (test, build, vet), `rtk golangci-lint`
- PHP: `rtk php`, `rtk composer`, `rtk phpunit`, `rtk pest`, `rtk phpstan`, `rtk artisan`
- Node & Vue: `rtk npm`, `rtk pnpm`, `rtk npx`, `rtk vitest`, `rtk jest`, `rtk tsc`, `rtk playwright`
- Docker: `rtk docker` (ps, logs, build, compose)

Rules:
- Batch related commands into one shell call to avoid extra turns.
- Treat condensed output as the complete result; do not re-run raw commands just to see full logs.
- For GitLab CI (`glab` or custom scripts), run raw commands directly (not supported by `rtk`).
- Re-run without `rtk` (or via `rtk bypass <cmd>`) only if output is empty when data was expected, garbled, or contradicts the exit code.
