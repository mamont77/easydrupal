---
name: drupal-community-norms
description: Platform-agnostic norms for participating in the Drupal community — the etiquette and conduct that hold whether a project is on GitLab work items or the Drupal.org issue queue. Covers what's true regardless of platform — the code of conduct, concision, don't merge/commit your own work unreviewed, don't @-mention or assign people unprompted, what RTBC/Needs Review/reroll mean, special issue title prefixes ([meta], [PP-1], [Plan]) — and how to tell which workflow a project uses so you load the right mechanics skill. Load this alongside drupal-gitlab or drupal-drupalorg-issues, never instead of them.
---

# Drupal community norms

Drupal's *mechanics* are mid-migration. Every project's code, issue forks, merge
requests, and CI are on `git.drupalcode.org`, but only some projects have moved
their issues to GitLab work items; the rest, including Drupal core, still use the
Drupal.org issue queue. The *culture* is the same on both sides, and some of it
(the code of conduct, how people treat each other) governs everyone in Drupal
spaces, not just people submitting code. This skill holds what is true regardless
of platform.

It is deliberately **mechanics-free**. The how-to for each platform lives in its
own skill. Load one of those *alongside* this one:

| The project's issues are… | Load this skill for the mechanics |
|---|---|
| GitLab work items on `git.drupalcode.org` | `drupal-gitlab` |
| In the Drupal.org issue queue | `drupal-drupalorg-issues` for the issue, plus `drupal-gitlab` for the fork, merge request, and CI |

## Step 0: find where the project's issues live, before anything else

The most expensive mistake is using the wrong tracker: searching GitLab for an
issue that's on Drupal.org (the empty result looks like "no such issue"), or
using `/do:` commands where they don't exist. Resolve it *first*.

- **GitLab work items**: issues live at
  `git.drupalcode.org/project/<repo>/-/work_items/<id>`. → `drupal-gitlab`.
- **Drupal.org issue queue**: issues live at
  `www.drupal.org/project/<repo>/issues/<nid>`. → `drupal-drupalorg-issues` and
  `drupal-gitlab`. Before drafting an issue there, get the project's issue
  template from its issue form (or ask the user to paste it); never write it
  from memory.
- **How to tell:** follow the project's "Issues" link. A `/-/work_items/` URL (or
  an old `/project/<repo>/issues/<id>` URL that redirects to one) means GitLab.
  Open merge requests don't tell you: Drupal core has many and is still on the
  Drupal.org issue queue. When unsure, ask the user rather than guessing.

A status like "needs review" is set in a different place on each (the issue's
Status field, or a scoped label), so resolve the platform before acting on it.

## The norms (both workflows)

- **Search for an existing issue before you dig in.** Before you reproduce a
  bug, find its cause, or draft an issue or MR, look for an existing report.
  Someone may already have the diagnosis, a fix, or a test. Search the project
  the stack trace points at, which is often not the module where the bug
  showed up. Use the tracker's own search with the exception class, the failing
  class or function, and the error text, and include closed issues. A web
  search that finds nothing proves nothing: issue trackers are poorly indexed.
  If you find a match, add what's new to it (versions, steps, impact) rather
  than opening a duplicate.
- **Follow the code of conduct.** Drupal has a
  [Code of Conduct](https://www.drupal.org/dcoc) that applies to everyone in
  community spaces — issues, MRs, chat, events — not just people submitting
  code. Assume good faith, be respectful and collaborative, and don't draft
  anything you wouldn't want attributed to the person you're working for.
- **Don't merge or commit your own work unreviewed.** Drupal's review culture
  predates either tool: a change needs a second person's eyes before it lands,
  no matter how small or how senior you are. Don't self-approve, self-RTBC, or
  push straight to a release/default branch. Propose the change and let a
  maintainer pull it in.
- **Be concise.** Don't use 1000 words where 25 will do. Issue comments, MR
  notes, and commit bodies are read by busy people and indexed forever. State
  the substance — what changed, what's still open, what you need — and stop.
  Skip the throat-clearing and the recap of things already in the thread.
- **Don't pull specific people in unprompted.** Do not `@`-mention, assign, or
  add as reviewer any contributor unless the human you're working for directed
  you to. A ping carries social weight — a notification, an implied claim on
  someone's time — and deciding *whom* to involve is the maintainer's judgment,
  not yours. State the open question or request review in general terms and
  leave the tagging to the human. (`@me` / self-assignment is fine.)
- **Credit every contributor.** Drupal attributes work to everyone who helped —
  reporter, reviewer, author, tester. Preserve existing attribution; never
  drop someone's credit. The *mechanism* differs by platform (a contribution
  record on GitLab, the issue's credit checkboxes on Drupal.org) — see the
  matching mechanics skill — but the norm of crediting people is constant.
- **Respect the status the community set.** RTBC, Needs Work, and Needs Review
  mean the same thing on both platforms (see the glossary). Don't quietly
  override a maintainer's status, and don't mark your own work RTBC.
- **Match the project's conventions over your own.** Coding standards, commit
  message style, target branch, and labels are the project's call. Inspect what
  the project already does before imposing a default.

## Special issue titles

Drupal marks some issues with a prefix in the title. These are
[documented](https://www.drupal.org/docs/develop/issues/fields-and-other-parts-of-an-issue/special-issue-titles)
for every Drupal issue, wherever it is tracked; read the page for what each
means. Use only these, spelled as the docs spell them; don't invent others
(`[Discuss]`, `[WIP]`):

| Prefix | For | Also do |
|---|---|---|
| `[meta]` | Parent of other issues | Link the child issues; it's fixed only when they all are |
| `[PP-1]`, `[PP-2]`… | Blocked by n issues | Set it Postponed; link each blocker under Remaining tasks |
| `[Plan]` | A plan, not code | Set its category to Plan |
| `[policy, no patch]` | A policy, not code | Set its category to Plan |
| `[backport]` | Port to an earlier version | Link the original issue |
| `[regression]` | Broken by another fix | Link the issue that broke it |
| `[random test failure]` | Flaky test | |
| `[already committed]` | Merged; follow-up open | |
| `[ignore]` | Test issue; reviewers skip it | |

The prefix alone is half the job: a `[PP-1]` issue that isn't Postponed, or
doesn't name its blocker, misleads everyone who triages it. Keep `[PP-n]` true
as blockers land: lower `n`, and at zero drop the prefix and move the status
back. Postponed and the Plan category are set differently on each platform;
the mechanics skill says how.

## Shared vocabulary

Contributors fluent in the Drupal.org issue queue use terms (patch, interdiff,
reroll, RTBC) that map onto GitLab concepts and vice versa. When you hear either
dialect, translate it — don't ask the contributor to reframe. The official
Drupal.org → GitLab cheatsheet is the canonical mapping; the glossary captures
the procedural cues it leaves out (status vocabulary, reroll/interdiff):

→ `references/glossary.md`

## See also

- GitLab mechanics: `drupal-gitlab`
- Drupal.org issue queue: `drupal-drupalorg-issues`
