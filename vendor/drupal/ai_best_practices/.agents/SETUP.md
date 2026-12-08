# Agent setup

These instructions apply to a **consumer Drupal project** after you install **`drupal/ai_best_practices`**: use **`PROJECT_ROOT/AGENTS.md`** (materialised from **`AGENTS.md.template`** in the package; the plugin refreshes only the region between the **`ai-best-practices`** HTML comment markers on update). The same plugin adds **`GEMINI.md`** at the project root **when it is missing**; if you already have that file, align it with **`AGENTS.md`** yourself (see the Composer warning on install/update). It does not write **`CLAUDE.md`**; see [Claude Code](#claude-code).

## Skill discovery

`drupal/ai_best_practices` ships skills in `vendor/drupal/ai_best_practices/skills/` — the
Composer-managed source location. During `composer install` and `composer update` the plugin
copies those skills to `skills.output_directory` from `ai_best_practices.yaml`. That is
`.agents/skills/`, or `.claude/skills/` when the yaml was created from Claude Code, which
loads project skills only from `.claude/skills/`.

AI clients that follow the [Agent Skills specification](https://agentskills.io/specification)
discover and load skills automatically from `.agents/skills/`. You do not need to list skills
in `AGENTS.md` for those clients. For clients that do not yet support automatic discovery,
add explicit skill references to `AGENTS.md` directly (outside the managed markers).

Commit the skills output directory and `AGENTS.md` to version control so all team members and CI environments
share the same skills and AI context. Also commit tool-specific files such as `GEMINI.md`
if your team uses those clients. To keep agent context local to each developer
instead, ignore the generated files as described in the package README under
[What to commit](../README.md#what-to-commit).

---

Most tools automatically pick up context files when you start them from your Drupal project root. A few need a one-line config hint to know where to look.

## Auto-detected (no config needed)

| Tool | File it reads |
|------|--------------|
| Claude Code | `AGENTS.md` (see [Claude Code](#claude-code)) |
| Gemini CLI | `GEMINI.md` |
| OpenAI Codex | `AGENTS.md` |
| GitHub Copilot | `AGENTS.md` |

### Claude Code

Claude Code 2.1.277 and later reads `AGENTS.md` as project instructions, so this package does
not write a `CLAUDE.md`. Earlier releases of the package wrote one containing only
`@AGENTS.md`. The plugin never changes or removes a `CLAUDE.md` that is already in your project.

By default, Claude Code reads `AGENTS.md` only when there is no `CLAUDE.md`,
`.claude/CLAUDE.md` or `CLAUDE.local.md` in the directory you start it from or in a directory
above it (Claude Code is often started from a subdirectory such as `web/modules/custom/...`). What
to do depends on what your project has:

| Your project has | What to do |
|------------------|------------|
| No `CLAUDE.md` | Nothing. Claude Code loads `AGENTS.md`. |
| A `CLAUDE.md` whose entire contents are `@AGENTS.md` | Delete it, unless one of the cases below applies. While it stays, Claude Code keeps loading `AGENTS.md` through the import, and does not read it twice. |
| A `CLAUDE.md` with your own instructions | Keep it, with an `@AGENTS.md` line in it. Without that import, Claude Code reads your `CLAUDE.md` and skips `AGENTS.md`, and Composer warns on install/update. |

Add a `CLAUDE.md` containing the single line `@AGENTS.md` yourself when Claude Code cannot
read `AGENTS.md` directly:

- You run a Claude Code version older than 2.1.277. Before 2.1.281, some sessions also read
  only `CLAUDE.md`, for example on Amazon Bedrock or with telemetry disabled.
- A `CLAUDE.md` or `CLAUDE.local.md` in a directory above the project stops Claude Code from
  reading the project's `AGENTS.md`.
- Your Claude Code project instructions setting is limited to `CLAUDE.md` files.

The [Claude Code memory documentation](https://code.claude.com/docs/en/memory) has the full
rules.

## Requires config

### Aider

Add to `.aider.conf.yml` in your project root:

```yaml
read: AGENTS.md
```

### Cursor

Add to `.cursor/rules/drupal.mdc` in your project root:

```
@AGENTS.md
```

### Windsurf

Add to `.windsurfrules` in your project root:

```
See AGENTS.md for Drupal-specific guidance.
```

### Gemini CLI

Add to `.gemini/settings.json` in your project root:

```json
{ "context": { "fileName": "AGENTS.md" }}
```

---

Using a tool not listed here? Check whether it supports `AGENTS.md` natively — many do. If not, consult its docs for how to point it at a context file, and consider [contributing](../CONTRIBUTING.md) the instructions back here.
