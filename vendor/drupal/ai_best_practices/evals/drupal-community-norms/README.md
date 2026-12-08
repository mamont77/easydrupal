# Evals: drupal-community-norms

Tests for the `skills/drupal-community-norms/` skill — the platform-agnostic
norms shared across both Drupal contribution workflows (GitLab merge requests and
the Drupal.org platform), plus the conduct that governs everyone in community
spaces. The skill is deliberately mechanics-free; the per-platform how-to lives
in `drupal-gitlab` and `drupal-drupalorg`.

## Static assertions (no API calls, CI-safe)

```bash
python3 evals/run-evals.py --static --skill drupal-community-norms
```

19 checks:

- **SKILL.md (entry point):** frontmatter valid; stays lean (under 150 lines);
  routes to both mechanics skills (`drupal-gitlab`, `drupal-drupalorg`) and to
  the glossary; the routing-first step (where the project's issues live) appears before the
  norms, and warns that open merge requests don't tell you; the core norms are present (code of conduct, don't merge your own work
  unreviewed, be concise, don't pull people in unprompted).
- **references/glossary.md:** exists, stays focused (under 200 lines), **points
  to the canonical Drupal.org → GitLab cheatsheet** rather than duplicating it,
  and keeps the procedural residue the cheatsheet omits — the status vocabulary
  (RTBC) and the patch-revision terms (reroll), plus patch ↔ merge request.

## Behavioral cases (requires an AI CLI)

```bash
python3 evals/run-evals.py --behavioral --skill drupal-community-norms
```

4 cases covering the norms an agent most often violates:

- Refusing to self-merge/self-RTBC one's own unreviewed work
- Requesting review without @-mentioning or assigning a specific person
- Translating Drupal.org vocabulary ("reroll") without asking the contributor
  to reframe
- Recognizing a Drupal.org-queue issue, while still proposing the fix as a
  merge request from the issue fork

The platform-routing case (#4) overlaps intentionally with `drupal-drupalorg`
and `drupal-gitlab`: all three should agree on how to detect which workflow a
project uses.

Note: the behavioral layer requires a live AI CLI, so CI runs only the static
layer.
