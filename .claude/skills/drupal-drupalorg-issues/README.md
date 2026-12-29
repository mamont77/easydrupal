drupal-drupalorg-issues
=======================

Skill for working with issues in the **Drupal.org issue queue**
(`www.drupal.org/project/<repo>/issues`), which projects whose issues haven't
moved to GitLab work items still use, including Drupal core.

Only the issue tracker differs between projects. The code, issue forks, merge
requests, and CI are on `git.drupalcode.org` for every project, so this skill
covers the issue side and routes the rest to `drupal-gitlab`. Patches are
covered only as the older workflow: patch testing ended on July 1, 2024.

It's named for the issue queue alone, not all of Drupal.org (project pages,
releases, credit), because the issue queue is being retired in favour of GitLab
work items: the name leaves `drupal-drupalorg` free for the parts that stay.

Structure: a lean router (`SKILL.md`) plus references:

- **`references/contributing.md`**: proposing a change on a Drupal.org issue,
  end to end. Finding and filing the issue (HTML summaries), getting the issue
  fork, the branch that comes with it, the merge request, status, credit, and
  where old patches fit.
- **`references/testing.md`**: tests on a Drupal.org issue are the merge
  request's GitLab CI pipeline; DrupalCI and patch testing are gone.

When the last projects move to GitLab work items, delete this skill; nothing
else needs to change.
