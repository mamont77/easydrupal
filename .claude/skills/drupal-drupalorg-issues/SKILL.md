---
name: drupal-drupalorg-issues
description: Work with issues in the Drupal.org issue queue — the issue tracker that projects whose issues haven't moved to GitLab work items still use, including Drupal core. Use this when a project's issues live at www.drupal.org/project/<repo>/issues. Covers finding and filing issues, their HTML summaries, issue status and credit, getting an issue fork, and where patches fit now that only merge requests are tested. The code, issue forks, merge requests, and CI are on git.drupalcode.org for every project; use drupal-gitlab for those. This SKILL.md is a lean router; load the matching file in references/ for each subtask.
---

# The Drupal.org issue queue

Every Drupal project keeps its code on `git.drupalcode.org`, and changes go in
as **merge requests from issue forks**, tested by **GitLab CI**. What differs
between projects is only the **issue tracker**:

- **GitLab work items** at `git.drupalcode.org/project/<repo>/-/work_items/<id>`
  for projects that have moved. Everything is in `drupal-gitlab`.
- **The Drupal.org issue queue** at `www.drupal.org/project/<repo>/issues/<nid>`
  for the rest, including Drupal core. This skill covers the issue side; use
  `drupal-gitlab` for the fork, branch, merge request, and CI. The issue queue
  is being retired, and this skill goes with it.

Patches attached to issues are the older workflow. Patch testing was turned off on
July 1, 2024, and GitLab CI only tests merge requests, so propose changes as merge
requests.

This file is a **router**. Read the matching reference for your subtask:

| Your task | Read |
|-----------|------|
| **Propose a change** on a Drupal.org issue, end to end: find or file the issue, get the issue fork, open the merge request, set status | `references/contributing.md` |
| Understand **tests** on a Drupal.org issue (GitLab CI on the merge request; old patch results) | `references/testing.md` |

## Step 0: where do the project's issues live?

Follow the project's "Issues" link, or open an issue URL:

- **`www.drupal.org/project/<repo>/issues`** → this skill, for the issue.
- **`git.drupalcode.org/project/<repo>/-/work_items/`** (or a
  `/project/<repo>/issues/<id>` URL that redirects there) → `drupal-gitlab`
  only.

Don't use "the project has open merge requests" as the test: Drupal core is on
the Drupal.org issue queue and has many open merge requests. And don't trust an
empty result from GitLab: `glab issue list` and
`glab api "projects/project%2F<repo>/issues?search=..."` return nothing for a
Drupal.org-queue project, which looks like "no matching issues". When you can't
tell, ask the user.

## Read the issue template; don't guess

Start an issue summary from the project's own template, as the issue form
inserts it: projects can have their own, and copies drift. The form at
`https://www.drupal.org/node/add/project-issue/<project>` needs a login. If you
can't see it, ask the user to paste the template, or read the summary of a
recent issue in that project's queue, which shows it, for example
`https://www.drupal.org/api-d7/node.json?type=project_issue&field_project=<nid>&sort=nid&direction=DESC`.
Never write it from memory. Core's, with its AI disclosure line, is in
`references/contributing.md`.

## What only the human can do

Drupal.org issues have no API an agent can write to, and no `/do:` comment
commands. Draft the text, and have the human:

- file the issue and post comments (give them the text, in HTML);
- click **Create issue fork** on the issue page, or **Get push access** if
  someone else already made the fork;
- set the issue's Status, and credit people.

## See also

- Issue forks, branches, merge requests, and CI: `drupal-gitlab`
- Canonical docs: `https://www.drupal.org/docs/develop/git/using-gitlab-to-contribute-to-drupal`
