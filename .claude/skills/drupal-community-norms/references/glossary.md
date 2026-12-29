# Drupal contribution glossary (issue queue ↔ GitLab)

Most of the community grew up on the Drupal.org issue queue, so its vocabulary
shows up everywhere — including on projects that have moved to GitLab. Translate
in whichever direction the conversation needs; don't ask the contributor to
restate things in the other dialect.

## Canonical mapping: the Drupal.org → GitLab cheatsheet

For the declarative concept mapping — **Issues → Work items**, **Patches → Merge
requests**, related/meta issues → linked issues & milestones, the status-field →
**scoped-label** shift (with the `/do:label` permission workaround), and the
issue-URL → `/-/work_items/` change — use the official, maintained cheatsheet
rather than a copy that can drift:

→ https://www.drupal.org/docs/develop/issues/drupalorg-issues-to-gitlab-issues-cheatsheet

This glossary only carries what that page **omits** but an agent still has to act
on: the status *vocabulary*, and the patch-revision terms (reroll, interdiff).

---

## Status vocabulary

The same states exist on both platforms; only the control differs (the issue
**Status** dropdown on Drupal.org, **scoped labels** + the MR Draft/Ready toggle
on GitLab). The cheatsheet covers the field→label *mechanism*; these are the
terms themselves.

```
Active        → someone is working on it (no review asked yet)
Needs work    → changes requested        | d.o: status=Needs work | GitLab: state::needsWork, MR Draft
Needs review  → waiting for a reviewer   | d.o: status=Needs review| GitLab: state::needsReview, MR Ready
RTBC          → reviewed + tested, ready | d.o: status=RTBC        | GitLab: state::rtbc + approved + CI green
Fixed         → landed                   | d.o: status=Fixed       | GitLab: MR merged, issue auto-closed
Postponed     → deferred                 | d.o: status=Postponed   | GitLab: issue open, no active MR
Closed (won't fix) → declined            | both: issue closed
```

**RTBC** = "Reviewed and Tested By the Community." It is a claim that the change
is ready for a maintainer to merge — verify a real review happened and CI is
green; never take RTBC on the author's say-so alone, and never RTBC your own work.

GitLab label names are project-configurable — if `state::rtbc` etc. aren't
present, check the project's label list.

---

## Patch-revision vocabulary (Drupal.org terms the cheatsheet doesn't cover)

| Drupal.org term | What it means on GitLab | Cue |
|---|---|---|
| Interdiff (`.interdiff.txt`) | The "Changes" tab between two revisions, or `git diff <old-sha>..<new-sha>` | "I attached an interdiff" → review what changed since the last revision |
| Reroll | Rebase the branch onto the current target | "Needs a reroll" = conflicts with the target; rebase the branch, or re-create an old patch against the latest target |

The *mechanics* of doing a reroll or producing an interdiff live in the platform
skills (`drupal-gitlab` for MR branches, `drupal-drupalorg-issues` for old patches); the
rows above are only so you understand the term when you hear it.

---

## Common phrases and what they mean

- **"I posted a patch"** → usually they pushed a branch and opened (or still
  need to open) an MR. On an old Drupal.org issue, a `.patch` may be attached,
  but patches haven't been tested since July 2024.
- **"This is RTBC"** → they believe it's ready to merge; verify review + green CI.
- **"The patch needs a reroll"** → it conflicts with the current target; rebase
  the branch, or re-create an old patch against the latest target.
- **"Can you commit this?"** → please land it. That's the maintainer's call: on
  either platform they merge the MR, in the web UI or with `glab mr merge`. An agent doesn't merge on its own initiative.
- **"I'll write a follow-up"** → they'll open a separate issue for remaining work.
- **"It's in the queue"** → there's an open issue but no proposed change yet.

---

## See also

- Etiquette and routing: the parent `SKILL.md`
- GitLab mechanics: the `drupal-gitlab` skill
- Drupal.org platform mechanics: the `drupal-drupalorg-issues` skill
