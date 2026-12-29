# Issues / work items

Drupal.org is transitioning all projects from its proprietary issue queue to GitLab work items. **Work items is the current, preferred method** and all new projects use it. However, some projects still rely on the legacy Drupal.org issue queue and may not have a GitLab work item for every branch or MR. Do not require a work item to exist — if none is found, continue without one and inform the user.

Issue URLs use `/-/work_items/<id>` (not `/-/issues/<id>`). Use `glab issue create` as normal — it will create a work item automatically.

## Search before you dig in

Before you reproduce a bug, find its cause, or file an issue, search the queue of the project the stack trace points at. A crash that shows up in one module often lives in another. For example, a Canvas Translate save fails inside `canvas/src/...`, so search `project/canvas`.

```bash
glab issue list --all --search "ComponentInputsTranslatablesExtractor" --repo "git.drupalcode.org/project/<repo>"
glab issue list --all --search "must be of type array, string given" --repo "git.drupalcode.org/project/<repo>"
```

- Run one search for each distinctive term: the exception class, the failing class or method, and the error text. `--search` matches titles and descriptions, not comments.
- `--all` includes closed issues. Without it, you miss bugs that are already fixed in a newer release.
- Do not rely on web search. GitLab work items are poorly indexed, so an empty web search proves nothing.
- For projects still on the Drupal.org issue queue, `glab` finds nothing. See `drupal-drupalorg-issues`.
- If you find a match, comment on it with what's new (versions, steps to reproduce, impact) instead of opening a duplicate.

**Look up issue templates:**
```bash
ls .gitlab/issue_templates/
cat ".gitlab/issue_templates/<TemplateName>.md"
```

**Create an issue** (`--label` is optional; check available project labels first with `glab label list`):
```bash
glab issue create \
  --title "Short descriptive title of the issue" \
  --description "$(cat /tmp/issue_body.md)" \
  --label "<label1>,<label2>" \
  --assignee "{username}" \
  --repo "git.drupalcode.org/project/<repo>"
```

**Special title prefixes** (`[meta]`, `[PP-1]`, `[Plan]`, `[ignore]` for a test issue…) mean the same here as on Drupal.org; the list is in `drupal-community-norms` → Special issue titles. On work items, set the matching fields with labels and links, not the Status widget (it has no Postponed):
- `[PP-n]` → `state::postponed`, plus `/do:blocked_by <issue URL>` for each blocker
- `[Plan]` or `[policy, no patch]` → `category::plan`
- `[meta]` → `/do:relate <issue URL>` for each child issue

Check `glab label list` for the project's label names first.

**Common issue operations:**
```bash
glab issue list    --repo "git.drupalcode.org/project/<repo>"
glab issue view <id> --repo "git.drupalcode.org/project/<repo>"
glab issue comment <id> -m "Message" --repo "git.drupalcode.org/project/<repo>"
```

## State labels

Issue workflow state (Needs Work, Needs Review, RTBC, etc.) is tracked via **scoped labels**, not the work item status widget. Projects typically use:

| Label | Meaning |
|---|---|
| `state::needsWork` | Reviewer requested changes |
| `state::needsReview` | Ready for a reviewer; MR is in "Ready" state |
| `state::rtbc` | Reviewed and Tested By the Community — ready to merge |

**Draft vs. Ready on the MR maps to issue state:**
- MR in Draft → Needs Work (contributor is still making changes)
- MR marked Ready → Needs Review (waiting for a reviewer)
- MR approved + CI green + `state::rtbc` label → RTBC

Label names are project-configurable. If a project uses different names, check `glab label list --repo "git.drupalcode.org/project/<repo>"` first.

## Drupal.org comment commands (`/do:`)

Drupal.org's GitLab integration processes `/do:` commands posted as comments on work items. These are **not** standard GitLab quick actions — they are custom and only work on git.drupalcode.org. All authenticated contributors can use them.

| Command | What it does |
|---|---|
| `/do:fork` | Provisions the issue fork + branch from the default branch |
| `/do:access` | Grants current user access to an existing fork |
| `/do:label ~label1 ~label2` | Adds labels (e.g. `~state::rtbc`) |
| `/do:unlabel ~label1` | Removes a label |
| `/do:relabel ~label1 ~label2` | Replaces all labels |
| `/do:assign @username` | Adds an assignee |
| `/do:unassign @username` | Removes an assignee |
| `/do:reassign @username` | Replaces all assignees |
| `/do:relate <issue URL> …` | Marks the work item as related to each issue given |
| `/do:blocks <issue URL> …` | Marks the work item as blocking each issue given |
| `/do:blocked_by <issue URL> …` | Marks the work item as blocked by each issue given |
| `/do:unlink <issue URL> …` | Removes the link to each issue given |

Full reference: `https://new.drupal.org/drupalorg/gitlab-custom-commands`

## Work Item Status (GraphQL)

Issue status ("To do" / "In progress" / "Done") is a work item widget, distinct from the state labels above. Read it via GraphQL:

```bash
# Read current status
glab api graphql --hostname git.drupalcode.org -f query='
{
  project(fullPath: "<namespace>/<repo>") {
    workItems(iid: "<issue-iid>") {
      nodes {
        id
        widgets {
          ... on WorkItemWidgetStatus {
            type
            status { id name iconName }
          }
        }
      }
    }
  }
}'
```

System-defined status GIDs follow the pattern `gid://gitlab/WorkItems::Statuses::SystemDefined::Status/<n>` — query the current status first to confirm available IDs before attempting an update via the `workItemUpdate` mutation. If your permissions are insufficient, inform the user and let them set status manually in the UI.

## Gotchas

- **`glab issue comment` requires `-m`, not `--body`** — `--body` is not supported; always use `-m "Message"` for inline text or `--description "$(cat file)"` for multiline content.
- **Link issues with `/do:relate`, not the issue-links API** — `POST projects/<id>/issues/<iid>/links` answers 403 ("You must be a member of the project or group of both issues") unless you are a project member, even on issues you created. `/do:relate <issue URL>` works for any contributor; drupalbot confirms with "marked as related to #NNN", and the link then shows in `GET …/issues/<iid>/links`.
- **Comments posted back to back can get HTTP 400** — several `POST …/notes` within seconds, or one right after creating an issue, sometimes fail with an empty 400. Wait a little and post once more; don't retry in a loop.
- **Not all projects have GitLab work items** — some still use the legacy Drupal.org issue queue. If `glab issue list` returns nothing, inform the user and continue without a work item.
