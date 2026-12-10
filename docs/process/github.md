# Working through GitHub

All planned work in this repository lives in GitHub issues. Not in a local
roadmap file, not in `TODO` comments, and not buried in session transcripts.
This document defines the workflow agreement: what each label means, when an
issue is ready to implement, and how contributors and agents work through the
loop.

For exact CLI commands, use the `github` skill (`.agents/skills/github/SKILL.md`).
The `triage-issues` and `work-issue` skills handle the two halves of the loop.

## Where a thing belongs

| Type of item | Where it lives |
| --- | --- |
| Planned work of any size | A GitHub issue |
| A larger theme spanning multiple tasks | An epic issue with native sub-issues |
| Progress on active work | Comments on the issue and the PR |
| A security vulnerability | A private security advisory, never a public issue |

## Labels

`.github/labels.json` is the source of truth. Edit labels there and sync them
with `php scripts/sync-labels.php` (dry run) or `--apply`. Do not create labels
by hand in the GitHub UI, or the next sync will drift out of step.

- **`type:`** (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `spike`):
  exactly one per issue.
- **`area:`** (`bootstrap`, `infrastructure`, `sample`, `tests`, `tooling`,
  `ci`, `docs`): one or more, matching where the work lands.
- **`priority:`** (`p0` drop everything, `p1` next up, `p2` wanted but
  unscheduled, `p3` someday): omit this label until the issue is actually
  triaged. Unsorted is honest; a guessed `p2` is noise.
- **`needs:`** (`decision`, `design`, `repro`, `human`, `use-case`): signals a
  blocker that is not another issue.
- **Meta:** `epic`, `agent-ready`, `blocked`, `breaking`, `security`, plus
  GitHub's standard triage labels (`good first issue`, `help wanted`,
  `question`, `duplicate`, `wontfix`).

### Labels with operational rules

- **`agent-ready`:** a coding agent can implement the issue unattended from the
  body alone. It requires real file and symbol paths, an explicit out-of-scope
  section, and verifiable acceptance criteria. Never apply it to an epic or
  alongside any `needs:` label.
- **`breaking`:** the change alters something generated plugins depend on (an
  interface or base class in `src/Infrastructure/`, a hook or service ID
  convention, or the bootstrap contract). Requires a maintainer ruling before
  writing code. Any PR that changes `tests/php/Architecture/infrastructure-api.txt`
  needs `breaking` unless the diff is purely additive.
- **`needs: design`:** reserved strictly for **visual** design (UI, graphics,
  website), which happens outside the coding-agent loop. Never use it for
  software design.
- **Unsettled software design:** open questions about an API, interface, or
  orchestration are not blockers. Keep `agent-ready` on the issue and state that
  the next deliverable is a **design proposal** comment covering options,
  trade-offs, alignment with the [design principles](../design-principles.md),
  and a recommendation. Once posted, swap `agent-ready` for `needs: decision`
  until the maintainer rules, then fold the ruling into the issue body and
  restore `agent-ready`.
- **`needs: human`:** the next step can only be completed by a human (such as
  granting access or running a maintainer-only verification). Document the
  exact action and completion evidence in the body, and remove `agent-ready` in
  the same edit.
- **`blocked`:** waiting on another issue. Put `Blocked by #42` on its own
  unindented line in the body, and remove `blocked` manually once the blocker
  closes.

## Workflow state

There is no project board and no redundant status labels. State comes directly
from facts GitHub already tracks:

![Horizontal issue workflow pipeline showing Unsorted, Pickable with agent-ready and priority labels, In progress, In review, and Done, with a dashed pause loop for needs and blocked labels](../images/issue-lifecycle.jpg)

| State | How to read it |
| --- | --- |
| Unsorted | Open, no `priority:` label |
| Not ready | Open, any `needs:` label, or missing `agent-ready` |
| **Pickable** | Open, `agent-ready`, one `priority:`, unassigned, no `blocked`, no `needs:`, not an epic, no open PR referencing it |
| In progress | Assigned, usually with a claim comment naming the branch |
| In review | An open PR references it with `Closes #N` |
| Done | Closed |

When picking work, take the highest-priority pickable issue first, breaking ties
by oldest creation date.

## The lifecycle

1. **File:** use an issue template. Without acceptance criteria, an issue is a
   note, not ready work.
2. **Triage:** apply one `type:`, at least one `area:`, an honest `priority:`,
   and any `needs:` labels. Add `agent-ready` only when someone unfamiliar with
   the thread could implement the task from the body alone.
3. **Claim:** assign yourself and comment with the branch name using
   `<type>/<issue-number>-<slug>` (for example, `fix/2-loop-service-header`).
4. **Review:** open the PR with `Closes #N` only when merging satisfies every
   acceptance criterion. Otherwise use `Refs #N` and state what remains under
   "Anything left open". CI must be green on the current head before merge.
5. **Done:** merging closes the issue. An epic closes once its last sub-issue
   closes *and* its definition of done is satisfied.

If an issue turns out to be wrong or unnecessary, close it with a brief
explanation. `wontfix` is a healthy outcome.

Keep the issue body current as facts change: the body is the live specification,
while comments are the audit trail. Fold corrections into the body with a dated
note instead of forcing the next reader to reconstruct the thread.

## Before writing code

1. **Read the full context:** the issue, its parent epic, and every linked
   reference.
2. **Check the [design principles](../design-principles.md):** if a task
   contradicts a principle, do not implement it. Point out the conflict on the
   issue and add `needs: decision`.
3. **Verify every citation:** code moves. Confirm that every cited file path
   and symbol (`ClassName::method()` in `src/...`) still matches reality, and
   fix drifted citations in the issue body before building on them.
4. **Implement the acceptance criteria, not the title:** for bug fixes, prove
   the test fails before the fix and passes after.
5. **Hold the scope line:** if you uncover a real problem outside the issue's
   scope, file a separate issue rather than silently refactoring it in the same
   PR.
6. **Comment on plan changes, not play-by-play diffs:** the diff already shows
   what changed; comments explain why the plan shifted.

## Pull requests from forks

Contributors without write access open PRs from forks, and those PRs remain the
PR of record. CI runs on fork PRs with read-only permissions. GitHub may hold a
first-time contributor's workflow run until a maintainer approves it; a held run
does not count as green CI.

## In plugins generated from this scaffold

Repositories generated from this template inherit `.github/`, `AGENTS.md`, and
the skills. The workflow carries over unchanged, and the skills detect whichever
repository they run in. Only `.github/labels.json` is specific to this
scaffold's areas: rename the `area:` labels to match your plugin's subsystems,
then run `php scripts/sync-labels.php --apply`.
