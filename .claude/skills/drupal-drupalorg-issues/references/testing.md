# Tests on a Drupal.org issue

**GitLab CI tests merge requests; nothing tests patches.** DrupalCI, the old
"testbot", and all patch testing were turned off on July 1, 2024. On a Drupal.org
issue, the test results are the merge request's pipeline on `git.drupalcode.org`,
for every project, Drupal core included. Reading and re-running pipelines is in
`drupal-gitlab` (`references/ci-cd.md`).

What an agent most needs to know:

- **A patch on an issue isn't tested.** To get a change tested, put it in a
  merge request.
- **Old DrupalCI results are history.** A green or red result on a patch from
  before July 2024 says nothing about the code today.
- **Green CI is not RTBC.** Passing tests are necessary but not enough: RTBC
  needs a person to review and test the change. Don't set your own work to RTBC.
- **Run the tests you add locally first.** Kernel and Unit tests need no web
  server; `drupal-automated-testing` shows how.

## Canonical docs

- DrupalCI's end: `https://www.drupal.org/about/core/blog/drupalci-and-all-patch-testing-will-be-turned-off-on-july-1-2024`
- GitLab CI on Drupal.org: `https://www.drupal.org/docs/develop/git/using-gitlab-to-contribute-to-drupal/gitlab-ci`
