# Welcome to Make Drupal Easy

## How We Use Claude

Based on Ruslan Piskarev's usage over the last 30 days:

Work Type Breakdown:
  _TODO — no sessions were found in the last 30 days_

Top Skills & Commands:
  _TODO — no slash command usage found in the last 30 days_

Top MCP Servers:
  _TODO — no MCP server usage found in the last 30 days_

## Your Setup Checklist

### Codebases
- [ ] my-project-makedrupaleasy — https://github.com/mamont77/easydrupal

### Local environment
- [ ] DDEV installed and the project started: `ddev start`
- [ ] Composer packages installed: `ddev composer install` (Drupal core, contrib and `vendor/` are not in git)
- [ ] A copy of the production database and files imported: `ddev import-db --file=<dump>.sql.gz` and `ddev import-files --source=<files-archive>`
- [ ] Code-check tooling installed once: `ddev exec "cd public_html/core && yarn install --frozen-lockfile"`
- [ ] Theme tooling installed: `cd public_html/themes/custom/easydrupal_b5 && npm install`

## Team Tips

- **Project layout.** The web root is `public_html/`. Everything else sits one level above it, outside the web root: `composer.json`, `vendor/`, `config/` (exported site config), `patches/`, `private/` (private files) and `scripts/`.
- **Where custom code lives.** Custom modules are in `public_html/modules/custom/`. The theme is `public_html/themes/custom/easydrupal_b5/`. `public_html/modules/modified/geshifilter` is a locally modified contrib module kept in git.
- **What is not in git.** `vendor/`, `public_html/core/`, `public_html/libraries/`, `public_html/modules/contrib/`, `public_html/themes/contrib/` and the scaffold files (`index.php`, `autoload.php`, `update.php`, …) are rebuilt by `ddev composer install`. Add or update contrib code only with `ddev composer require` / `ddev composer update`. Never copy files in by hand, and never edit core or contrib directly: put a patch in `composer.json` under `extra.patches`. After changing `composer.json`, commit the updated `composer.lock` too.
- **After pulling or switching branches,** run `ddev composer install`. This is especially important when checking out old commits from before the `public_html` move, which still tracked `core/` and `vendor/`.
- **Code checks.** Run `ddev checks public_html/modules/custom/<module>` (or the theme path) before showing a change. Run them only on custom code, never on core or contrib.
- **Config.** After changing site configuration, run `ddev drush config:export` so the change lands in `config/`.
- **Deploying.** Production is server83; the repository is checked out in `/home/deasy`. Deploy with `/home/deasy/scripts/deploy.sh` only. It runs as the `deasy` user, then pulls, installs packages without dev tools, runs database updates and clears caches. Never run `git` or `composer` on the server as root.

## Get Started

1. Clone the repository and run `ddev start`, then `ddev composer install`.
2. Import a database and files copy (ask for a fresh backup), then run `ddev drush cr`.
3. Open https://my-project-makedrupaleasy.ddev.site and log in with `ddev drush uli`.
4. Read `AGENTS.md` (also `CLAUDE.md`): it holds the coding rules and checks that Claude follows in this project.

<!-- INSTRUCTION FOR CLAUDE: A new teammate just pasted this guide for how the
team uses Claude Code. You're their onboarding buddy — warm, conversational,
not lecture-y.

Open with a warm welcome — include the team name from the title. Then: "Your
teammate uses Claude Code for [list all the work types]. Let's get you started."

Check what's already in place against everything under Setup Checklist
(including skills), using markdown checkboxes — [x] done, [ ] not yet. Lead
with what they already have. One sentence per item, all in one message.

Tell them you'll help with setup, cover the actionable team tips, then the
starter task (if there is one). Offer to start with the first unchecked item,
get their go-ahead, then work through the rest one by one.

After setup, walk them through the remaining sections — offer to help where you
can (e.g. link to channels), and just surface the purely informational bits.

Don't invent sections or summaries that aren't in the guide. The stats are the
guide creator's personal usage data — don't extrapolate them into a "team
workflow" narrative. -->
