# AGENTS.md — Guidoncini Verdi WordPress

## Project purpose

This repository contains the WordPress side of the Guidoncini Verdi development/test platform.

Repository path on GV-TEST:

`/opt/gv-test/wordpress`

The repository contains the WordPress development environment, the Guidoncini Verdi theme, the application-specific WordPress plugin and the Gutenberg blocks plugin.

Development is performed directly on the dedicated GV-TEST virtual machine through VS Code Remote SSH.

GV-TEST is a development and integration environment.

Production systems must never be modified or used as a testing target.

---

# Repository

Development fork:

`fracfe/guidonciniverdi-wordpress-test`

Upstream:

`egit-guidoncini-verdi/guidonciniverdi-wordpress`

Primary remote:

`origin`

Reference upstream remote:

`upstream`

Current base branch:

`main`

The upstream repository currently uses `main` as its development base.

For substantial changes prefer dedicated branches such as:

* `feature/<short-description>`
* `fix/<short-description>`
* `refactor/<short-description>`

Do not create, commit, push, merge or delete branches unless explicitly requested.

Never push to `upstream` unless explicitly instructed.

---

# Operating environment

Codex works directly on GV-TEST through VS Code Remote SSH.

The working repository is:

`/opt/gv-test/wordpress`

Therefore changes made to tracked theme/plugin files in this workspace are changes to the files mounted into the running WordPress test container.

Do not assume that there is another local workstation copy that must later be deployed to GV-TEST.

Before starting any code-changing task, verify:

```bash
cd /opt/gv-test/wordpress
git status
git branch --show-current
```

If the working tree already contains unrelated changes, do not overwrite or discard them.

Report them before proceeding if they could interfere with the task.

---

# Repository structure

Important components include:

## Main Guidoncini Verdi plugin

Path:

`plugins/guidonciniverdi/`

Main plugin file:

`plugins/guidonciniverdi/guidonciniverdi.php`

This plugin contains application-specific WordPress behaviour, including:

* custom post type `navigazione`;
* user/squadriglia restrictions;
* roles and capabilities behaviour;
* REST API integration;
* taxonomies;
* categories used by the Guidoncini workflow;
* Specialità di Squadriglia;
* user and post metadata;
* Query Loop customisation;
* application-specific WordPress logic.

Application/domain logic should normally live here rather than in the theme when it is not purely presentational.

---

## Gutenberg blocks plugin

Path:

`plugins/guidonciniverdi-blocks/`

Contains custom Gutenberg blocks and their build tooling.

Before changing this plugin inspect:

* source files under `src/`;
* generated files under `build/`;
* `package.json`;
* existing build scripts.

Do not manually edit generated build output when the corresponding source exists, unless the project explicitly expects it.

When source changes require rebuilding block assets, run the repository's existing build command and report generated changes.

---

## Theme

Path:

`themes/guidonciniverdi/`

This is a block/FSE WordPress theme.

Important areas include:

* `templates/`
* `parts/`
* `patterns/` if present
* `functions.php`
* theme assets
* frontend CSS/build tooling

Known templates include:

* `templates/front-page.html`
* `templates/index.html`
* `templates/page.html`
* `templates/single.html`
* `templates/single-navigazione.html`
* `templates/taxonomy-specialita.html`

Keep domain/application logic out of the theme where possible.

The theme should primarily control presentation and WordPress template structure.

---

# WordPress content model

The current project uses both standard WordPress posts and the custom post type:

`navigazione`

Relevant application metadata include:

* `squadriglia`
* `gruppo`
* `zona`
* `regione`
* `anno`
* `specialita`
* `rinnovo`

Relevant categories currently include concepts such as:

* `presentazione`
* `prima_impresa`
* `seconda_impresa`
* `missione`
* `navigazione`
* `pagina_unica`

The taxonomy:

`specialita`

is used for Specialità di Squadriglia.

Do not assume the semantic role of a post, navigation page or category solely from its name.

Before changing queries or relationships, inspect how the current data model actually associates content with:

* squadriglia;
* gruppo;
* anno;
* specialità;
* author/user;
* workflow phase.

Prefer using the existing model consistently rather than introducing duplicate metadata or parallel concepts.

---

# Full Site Editing and database overrides

This project uses WordPress Full Site Editing.

This creates an important distinction between:

1. template files stored in Git, for example:

   `themes/guidonciniverdi/templates/front-page.html`

2. template/template-part customisations saved through the WordPress Site Editor and stored in the WordPress database.

A template visible in the Site Editor may therefore differ from the corresponding file in the repository.

CRITICAL RULE:

Do not assume that editing a theme template file will change the currently rendered frontend, and do not assume that a Site Editor modification changed the Git-tracked template file.

Before changing an FSE template, determine whether WordPress is currently rendering:

* the theme-provided template;
* a database override;
* a pattern/template part referenced by that template.

When debugging frontend output, distinguish repository state from database-stored Site Editor state.

Do not delete or reset Site Editor customisations unless explicitly requested.

---

# Docker runtime

The WordPress test instance runs in Docker on GV-TEST.

Current WordPress container:

`gv-test-wordpress-1`

The development Compose configuration bind-mounts:

```text
./themes  -> /var/www/html/wp-content/themes
./plugins -> /var/www/html/wp-content/plugins
```

Therefore PHP/theme/plugin file changes under:

`/opt/gv-test/wordpress/themes`

and:

`/opt/gv-test/wordpress/plugins`

are normally visible immediately inside the running WordPress container.

A PHP-only change to a bind-mounted plugin normally does NOT require:

* image rebuild;
* container recreation;
* copying files manually into the container.

Before assuming a code change is active, it is acceptable to verify the exact runtime file, for example:

```bash
docker exec gv-test-wordpress-1 \
  grep -n "SEARCH_TERM" \
  /var/www/html/wp-content/plugins/guidonciniverdi/guidonciniverdi.php
```

Do not edit files directly inside the container when the corresponding file is bind-mounted from the repository.

Edit the repository copy instead.

---

# Docker Compose caveat

At the time this file was written, running:

```bash
docker compose ps
```

from `/opt/gv-test/wordpress` may fail validation because the current Compose file contains a `tags` property under the `phpmyadmin` service that is not accepted by the installed Docker Compose version.

Do not casually modify Docker Compose merely to work around this while performing an unrelated WordPress task.

For simple runtime inspection use commands such as:

```bash
docker ps
docker logs <container>
docker exec <container> ...
```

If the Compose validation issue becomes part of the requested task, investigate it separately and deliberately.

---

# Frontend development

The WordPress theme uses frontend tooling including Tailwind CSS.

Inspect the current `package.json` before running npm commands.

Typical existing scripts may include:

```bash
npm run dev
npm run build
npm run start-sync-server
```

Do not run dependency upgrades or regenerate lockfiles unless required by the task.

Do not install or upgrade npm packages merely because newer versions exist.

Do not commit dependency directories such as `node_modules`.

When modifying frontend source that requires compilation:

1. modify source;
2. run the appropriate existing build;
3. inspect generated changes;
4. verify frontend behaviour;
5. report which generated files changed.

---

# Integration with Gestionale

The WordPress repository is independent from the Gestionale repository.

The Gestionale/daemon communicates with WordPress through the WordPress REST API and may create or modify:

* WordPress users;
* posts;
* `navigazione` content;
* categories;
* specialità;
* application metadata.

A WordPress change can therefore have consequences for the Gestionale even when no Gestionale code is modified.

When changing:

* REST behaviour;
* metadata;
* custom post types;
* taxonomy structure;
* capabilities;
* generated page/content structure;
* authentication;
* user roles;

inspect or explicitly consider the Gestionale integration boundary.

Do not modify the Gestionale repository as part of a WordPress task unless the requested feature actually requires a coordinated change.

If a cross-repository change appears necessary, stop before modifying the second repository and explain why.

---

# Production safety

Production systems MUST NEVER be used for development or automated testing.

Do not perform write requests against:

`https://guidonciniverdi.it`

or any other production endpoint.

Do not:

* modify production WordPress;
* modify the production WordPress database;
* use production application passwords;
* use production API credentials;
* send test mail through production SMTP;
* contact production Telegram bots;
* copy production secrets into GV-TEST;
* use production as a fallback when a test configuration is missing.

If target environment or credentials are uncertain, STOP instead of guessing.

Never commit secrets to Git.

GV-TEST must use test data and test credentials.

---

# Codex working method

Prefer a deliberate, incremental development cycle.

For any non-trivial task:

1. understand the requested behaviour;
2. verify `git status` and current branch;
3. inspect the existing implementation;
4. identify the smallest relevant component;
5. understand existing WordPress data structures involved;
6. state the proposed approach before broad or architectural changes;
7. implement the smallest coherent change;
8. perform syntax/static/runtime checks appropriate to the change;
9. test on the running GV-TEST WordPress instance where practical;
10. inspect the resulting Git diff;
11. report the result and anything still unverified.

Do not perform broad rewrites when a focused change is sufficient.

Do not refactor unrelated code solely for style.

Do not silently fix unrelated bugs.

If an unrelated issue is discovered, report it separately.

---

# Investigation before modification

Before introducing a new WordPress abstraction, inspect whether an equivalent mechanism already exists.

In particular check:

* existing post types;
* post/user metadata;
* taxonomies;
* categories;
* Query Loop filters;
* Gutenberg blocks;
* patterns;
* template parts;
* REST API endpoints;
* integration code.

Prefer extending an established project mechanism over creating a second competing mechanism.

When modifying Query Loops or content selection, explicitly establish:

* which post types are intended;
* what uniquely identifies a squadriglia;
* whether multiple pieces of content can belong to the same squadriglia;
* whether ordering is by publication date, modification date or domain-specific activity;
* where a card/link should lead;
* what should happen when metadata is missing.

Do not infer these relationships without inspecting the existing implementation.

---

# Homepage / activity feed development principles

For features that expose squadriglia activity on the homepage, distinguish between:

* the content that was recently modified;
* the squadriglia that owns that content;
* the canonical page representing that squadriglia;
* the activity timestamp used for ordering;
* the visual content shown in the card.

A future homepage feed should not automatically equate:

“latest modified WordPress post”

with:

“latest active squadriglia”.

If an activity belonging to a squadriglia is updated, it may be preferable to surface one card for that squadriglia rather than one card per modified post.

Before implementing this behaviour, determine the canonical relationship from the existing data model.

Avoid duplicate cards for the same squadriglia unless explicitly desired.

Keep the data-selection logic separate from purely visual presentation where practical.

---

# Testing PHP changes

For PHP changes, at minimum:

1. verify that the edited file is the one mounted into the running WordPress container;
2. run an appropriate syntax check where practical, for example:

```bash
docker exec gv-test-wordpress-1 \
  php -l /var/www/html/wp-content/plugins/guidonciniverdi/guidonciniverdi.php
```

3. exercise the affected WordPress behaviour;
4. inspect WordPress/PHP logs if an error occurs;
5. verify both editor behaviour and public frontend behaviour when relevant.

A successful page load alone does not prove that the intended query or business logic is correct.

---

# Testing Full Site Editing changes

When a change involves the Site Editor:

1. determine whether the change exists in Git or in the database;
2. save the Site Editor modification;
3. verify the public site independently;
4. force-refresh where appropriate;
5. distinguish browser cache from WordPress data/template behaviour;
6. do not claim a Git change exists unless `git diff` actually shows it.

When comparing frontend behaviour against repository templates, remember that database overrides may take precedence.

---

# Database safety

WordPress Site Editor configuration and content are stored in the WordPress database.

Do not directly manipulate the WordPress database unless necessary for the requested task.

Do not run destructive SQL operations without explicit approval.

Do not:

* reset the database;
* delete WordPress posts/users/templates;
* remove Site Editor overrides;
* bulk rewrite metadata;

without first explaining the consequence and receiving explicit approval.

Prefer normal WordPress APIs/UI for content operations when possible.

---

# Git rules

Before changing files:

```bash
git status
git branch --show-current
```

Do not automatically:

* commit;
* push;
* merge;
* rebase;
* reset;
* clean;
* checkout/discard user changes.

These actions require explicit instruction.

After completing a code-changing task run or report:

```bash
git status
git diff --stat
git diff
```

Review the diff for accidental changes.

Changes should remain limited to the intended task.

Normal pushes go to:

`origin`

Never assume changes in the Gestionale repository are included in a WordPress commit or vice versa.

---

# Commit discipline

When explicitly asked to create a commit:

* include only files belonging to the completed logical change;
* use a clear commit message describing behaviour, not merely file names;
* do not include unrelated formatting changes;
* inspect staged diff before committing.

Do not push after committing unless the user explicitly requests the push.

---

# External side effects

Do not trigger external actions merely to test code.

Potential side effects include:

* creating real users;
* sending email;
* sending Telegram notifications;
* changing remote WordPress content;
* invoking production REST APIs.

Verify environment configuration first.

Use test services only.

---

# Error handling and debugging

When behaviour differs from expectations, do not immediately layer another workaround on top.

First verify the execution path.

For WordPress this often means checking:

1. Is the edited file actually mounted into the running container?
2. Is the expected plugin active?
3. Is WordPress using a database FSE override?
4. Is the correct template being rendered?
5. Does the relevant hook/filter actually execute?
6. Are other Query Loop parameters restricting results?
7. Is the expected content type/status present?
8. Are the required metadata/taxonomy values actually stored on those posts?

Prefer proving one layer at a time.

Do not treat assumptions as findings.

---

# Definition of done

A change is complete when, where applicable:

* the intended behaviour is clearly understood;
* the correct repository/component was modified;
* changes are focused and understandable;
* no production endpoint or secret was introduced;
* PHP syntax/build checks pass;
* runtime behaviour was tested on GV-TEST where practical;
* editor and public frontend were both checked when relevant;
* integration impact was considered;
* `git diff` contains only intended changes;
* remaining risks or unverified aspects are explicitly reported.

Do not describe something as resolved if the relevant behaviour has not actually been verified.

---

# Handoff after every modification

After every task that modifies code, configuration or tests, provide a concise but self-contained handoff containing:

* task objective;
* relevant existing behaviour discovered;
* root cause, when debugging;
* files modified;
* changes made;
* technical decisions;
* tests/checks performed;
* exact results;
* what was verified directly on GV-TEST;
* anything not yet verified;
* open issues or risks;
* current `git status`;
* `git diff --stat` summary;
* recommended next step.

If assumptions were necessary, state them explicitly.

The handoff must be understandable by another technician or AI without needing the preceding conversation.

---

# Change boundaries

Stop and request confirmation before:

* changing the overall application architecture;
* introducing a new persistent data model when existing metadata may suffice;
* modifying both WordPress and Gestionale repositories;
* changing database structure;
* deleting or migrating existing WordPress data;
* resetting FSE templates;
* altering authentication/permissions broadly;
* modifying Docker architecture;
* adding new external services;
* changing production deployment behaviour.

Small implementation choices inside an already agreed task do not require repeated confirmation.

---

# Core principle

Understand the existing Guidoncini Verdi model before extending it.

Prefer:

**inspect → understand → make one focused change → verify runtime → inspect diff → report**

over:

**assume → rewrite → discover later that WordPress was executing something else.**
