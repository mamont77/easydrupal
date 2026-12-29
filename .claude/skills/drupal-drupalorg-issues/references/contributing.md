# Proposing a change on a Drupal.org issue

For a project whose issues are in the Drupal.org issue queue, such as Drupal
core. The change itself goes in as a merge request from an issue fork on
`git.drupalcode.org`, exactly as for a project on GitLab work items: the
mechanics are in `drupal-gitlab` (`references/merge-requests.md`). This file is
what's different because the issue is on Drupal.org.

## End to end

1. **Look for an existing issue on Drupal.org.** Search
   `www.drupal.org/project/issues/search/<repo>?text=...`, or the project's
   issue list. GitLab can't see these issues: `glab` searches return `[]`, not an
   error.
2. **File the issue, if there isn't one.** The human posts it (there's no API).
   Draft:
   - the title, with a special prefix if one applies (`[meta]`, `[PP-1]`,
     `[Plan]`, and `[ignore]` for a test issue; see `drupal-community-norms` →
     Special issue titles). Postponed
     is a **Status** value and Plan a **Category** value; ask the human to set
     them to match, and list `[PP-n]` blockers as `[#<nid>]` under Remaining
     tasks;
   - the fields they set in the form: project, version (core: `main`),
     component, category (bug report, task, feature request, support request,
     plan);
   - the summary, **in HTML, not Markdown** (see below).
3. **Get the issue fork.** The human clicks **Create issue fork** on the issue
   page; there are no `/do:` commands on Drupal.org issues. Until then, git over
   HTTPS to `issue/<repo>-<nid>` fails with `HTTP Basic: Access denied`, which
   looks like a credentials problem but means the fork doesn't exist yet.

   If someone else already made the fork, you can't push to it until the human
   clicks **Get push access** on the issue page. Until then, a push fails with
   `You are not allowed to push code to this project`. Push to the branch of the
   issue's open merge request, if it has one, rather than starting a new branch.
4. **Push to the branch that came with the fork.** Creating the fork also
   creates a branch named after the issue, `<nid>-<slug-of-the-title>`, at the
   tip of the default branch. Find it with
   `git ls-remote https://git.drupalcode.org/issue/<repo>-<nid>.git 'refs/heads/<nid>*'`
   and push to it, rather than making a new branch.
5. **Open the merge request** from the fork to `project/<repo>`, targeting the
   project's development branch (core: `main`). Title it like the commit:
   `fix: #<nid> Summary`. See `drupal-gitlab` for the API call.
6. **Set the issue's Status to Needs review** when the merge request is ready.
   That's on the Drupal.org issue, not GitLab labels, so the human does it.

## Issue summaries and comments are HTML

The Drupal.org issue form takes HTML. Markdown shows up as literal `##` and
backticks. Start from the template the project's issue form inserts (see
SKILL.md: don't write it from memory). Drupal core's, as of December 2026:

```html
<!-- <h3 id="ai-disclosure">Generated with the help of an LLM.</h3>-->
<h3 id="summary-problem-motivation">Problem/Motivation</h3>
<h4 id="summary-steps-reproduce">Steps to reproduce</h4>
<h3 id="summary-proposed-resolution">Proposed resolution</h3>
<h3 id="summary-remaining-tasks">Remaining tasks</h3>
<h3 id="summary-ui-changes">User interface changes</h3>
<h3 id="summary-introduced-terminology">Introduced terminology</h3>
<h3 id="summary-api-changes">API changes</h3>
<h3 id="summary-data-model-changes">Data model changes</h3>
<h3 id="summary-release-notes">Release notes snippet</h3>
```

Steps to reproduce is an `<h4>`, under Problem/Motivation. A rarely used
`<h3 id="summary-original-report">Original report</h3>` keeps the first
report when the summary is rewritten.

- **AI disclosure.** If you used AI, remove the comment markers from the first
  line so the heading shows, and keep it first, before Problem/Motivation.
  Optionally follow it with a `<p>` saying what AI was used for:

  ```html
  <h3 id="ai-disclosure">Generated with the help of an LLM.</h3>
  <p>The analysis, the test and this summary were produced with Claude Code.</p>
  ```

  Other projects' templates can differ; use theirs.
- Put code and errors in `<code>` or `<pre>`, and escape `<` and `>` in text as
  `&lt;` and `&gt;`, or they disappear as unknown tags.
- `[#<nid>]` links another Drupal.org issue, with its title and status.

## Status and credit

Status is the issue's **Status** field (Active, Needs work, Needs review,
Reviewed & tested by the community, Fixed, Postponed, Closed). Don't set your own
work to RTBC: someone else reviews it. Credit for an issue is granted on
Drupal.org by the maintainer who commits it.

## Patches

Older issues have `.patch` files attached, named
`[issue-number]-[short-description]-[comment-number].patch`, with interdiffs
between revisions. Nothing tests patches any more (see `references/testing.md`),
so don't propose a change as a patch. To try one locally:

```bash
curl -O https://www.drupal.org/files/issues/<file>.patch
git apply <file>.patch
```

To move a patch forward, apply it on the issue fork's branch, push, and open a
merge request. "Needs a reroll" on a merge request means the branch has fallen
behind the target: rebase it.

## See also

- Forks, branches, merge requests, commit messages, CI: `drupal-gitlab`
- Tests on a Drupal.org issue: `references/testing.md`
