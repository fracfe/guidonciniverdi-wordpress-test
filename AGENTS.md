# AGENTS.md — Guidoncini Verdi WordPress

## Project purpose

This repository contains the WordPress side of the Guidoncini Verdi development and integration platform.

It contains:

* the Guidoncini Verdi WordPress theme;
* the application-specific WordPress plugin;
* the Gutenberg blocks plugin;
* frontend/build tooling;
* automated WordPress test infrastructure;
* development documentation and supporting configuration.

Development is performed directly on the dedicated GV-TEST virtual machine, normally through VS Code Remote SSH.

GV-TEST is a **development and integration environment**.

Production systems must never be modified or used as a development or automated testing target.

---

# Governance of this file

`AGENTS.md` defines the operating rules and development boundaries for Codex in this repository.

Codex must follow this file but must **not modify `AGENTS.md` autonomously**.

If Codex discovers that an instruction in this file is outdated, incomplete, contradictory or blocks a necessary implementation:

1. do not silently change the rule;
2. continue safely where possible;
3. report the issue in the handoff;
4. leave changes to `AGENTS.md` to the user unless explicitly instructed otherwise.

Changes to this file require an explicit request.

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
* `chore/<short-description>`

Do not create, commit, push, merge, rebase or delete branches unless explicitly requested.

Never push to `upstream` unless explicitly instructed.

---

# Worktrees and repository location

The canonical WordPress checkout on GV-TEST is normally:

`/opt/gv-test/wordpress`

However, Git worktrees may be used for isolated development tasks.

Examples may include paths such as:

`/opt/gv-test/wordpress-test-infra`

Therefore **never assume that `/opt/gv-test/wordpress` is the worktree in which the current task must be performed**.

Do not automatically run:

```bash
cd /opt/gv-test/wordpress
```

at the beginning of a task.

Before any code-changing task, verify the actual workspace:

```bash
pwd
git rev-parse --show-toplevel
git status
git branch --show-current
```

When worktrees are relevant, it is also acceptable to inspect:

```bash
git worktree list
```

Work in the repository/worktree that was provided for the task.

Do not switch to another worktree merely because it is the canonical checkout.

Do not assume that uncommitted changes visible in one worktree are present in another.

If the current working tree already contains unrelated changes:

* do not overwrite them;
* do not discard them;
* do not stash them automatically;
* do not include them in a later commit;
* report them if they may interfere with the requested task.

---

# Operating environment

Codex normally works directly on GV-TEST through VS Code Remote SSH.

There is no assumption that another workstation copy must later be deployed to GV-TEST.

However, repository state and **runtime state are not the same thing**.

A file changed in the current worktree is visible to the running GV-TEST WordPress container only if that exact checkout is the source currently bind-mounted into the runtime stack.

An alternative Git worktree is **not automatically mounted into the GV-TEST WordPress container**.

Always identify which environment is executing the code before using runtime behaviour as proof that a change is active.

---

# GV-TEST runtime topology

The active GV-TEST application stack is shared between the Gestionale and WordPress components.

The runtime Compose configuration is currently located in the Gestionale repository at:

`/opt/gv-test/gestionale/infra/gv-test/compose.yaml`

It currently orchestrates services including:

* `gestionale`
* `gestionale-db`
* `gestionale-daemon`
* `wordpress`
* `wordpress-db`
* `mailpit`

The active Compose project is:

`gv-test`

The WordPress runtime container is normally:

`gv-test-wordpress-1`

The WordPress runtime database container is normally:

`gv-test-wordpress-db-1`

Current known runtime versions are:

* WordPress `7.0.4`
* PHP `8.3.33`
* MariaDB `11.4.12`

These version values describe the current environment, not an eternal compatibility promise.

If a task depends on an exact runtime version, verify it rather than assuming this document is still current.

The runtime Compose bind-mounts the project-specific WordPress theme and plugins from the source checkout configured through `WORDPRESS_SOURCE_DIR`.

It does **not** imply that every Git worktree of this repository is mounted.

---

# Legacy WordPress Docker Compose

The repository also contains a historical/standalone:

`docker-compose.yml`

This Compose file belongs to the WordPress repository's earlier standalone development setup.

It is **not the active GV-TEST runtime stack**.

Do not use it to control, inspect, restart or infer the state of the current GV-TEST WordPress runtime unless the task explicitly concerns that legacy/standalone environment.

Do not modify it merely to make an unrelated WordPress task work.

For the current runtime, use the actual GV-TEST topology described above.

---

# Repository structure

Important components include the following.

## Main Guidoncini Verdi plugin

Path:

`plugins/guidonciniverdi/`

Main plugin file:

`plugins/guidonciniverdi/guidonciniverdi.php`

This plugin contains application-specific WordPress behaviour, including areas such as:

* custom post types;
* user/squadriglia restrictions;
* roles and capabilities;
* REST API integration;
* taxonomies;
* categories used by the Guidoncini workflow;
* Specialità di Squadriglia;
* user and post metadata;
* Query Loop customisation;
* provisioning/integration behaviour;
* application-specific WordPress logic;
* activity-feed/domain logic where applicable.

Application/domain logic should normally live here rather than in the theme when it is not purely presentational.

Before creating a new abstraction or storage mechanism, inspect whether equivalent application logic already exists here.

---

## Gutenberg blocks plugin

Path:

`plugins/guidonciniverdi-blocks/`

This plugin contains custom Gutenberg blocks and their frontend/editor build tooling.

Before changing it inspect:

* source files under `src/`;
* generated files under `build/`;
* `package.json`;
* `package-lock.json`;
* existing build scripts.

Do not manually edit generated build output when corresponding source exists, unless the project explicitly expects that workflow.

When source changes require rebuilt assets:

1. modify source;
2. run the existing build command;
3. inspect generated changes;
4. verify the result;
5. report which generated files changed.

Do not perform dependency upgrades merely because newer versions exist.

---

## Theme

Path:

`themes/guidonciniverdi/`

This is a block/FSE WordPress theme.

Important areas may include:

* `templates/`
* `parts/`
* `patterns/`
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

The project uses standard WordPress content together with application-specific structures.

The custom post type:

`navigazione`

is part of the established model.

Relevant application metadata include concepts such as:

* `squadriglia`
* `gruppo`
* `zona`
* `regione`
* `anno`
* `specialita`
* `rinnovo`

Relevant categories include concepts such as:

* `presentazione`
* `prima_impresa`
* `seconda_impresa`
* `missione`
* `navigazione`
* `pagina_unica`

The taxonomy:

`specialita`

is used for Specialità di Squadriglia.

These names describe established concepts but must not be treated as a complete schema definition.

Do not assume the semantic role of a post, navigation page, category or metadata field solely from its name.

Before changing queries, relationships or data-selection rules, inspect how the current implementation actually associates content with:

* squadriglia;
* gruppo;
* anno;
* specialità;
* author/user;
* workflow phase;
* canonical squad page;
* activity or update state.

Prefer using the existing model consistently rather than introducing duplicate metadata, parallel relationships or competing concepts.

---

# Full Site Editing and database overrides

This project uses WordPress Full Site Editing.

There is an important distinction between:

1. template files stored in Git, for example:

   `themes/guidonciniverdi/templates/front-page.html`

2. template or template-part customisations saved through the WordPress Site Editor and stored in the WordPress database.

A template visible in the Site Editor may therefore differ from the corresponding file in the repository.

## Critical rule

Do not assume that editing a theme template file changes the currently rendered frontend.

Do not assume that a Site Editor modification changed the Git-tracked template file.

Before changing or debugging an FSE template, determine whether WordPress is currently rendering:

* the theme-provided template;
* a database override;
* a template part;
* a pattern referenced by the template;
* another block/template relationship.

When debugging frontend output, explicitly distinguish:

* repository state;
* database-stored Site Editor state;
* browser/cache behaviour.

Do not delete or reset Site Editor customisations unless explicitly requested.

---

# Integration with Gestionale

The WordPress and Gestionale source repositories are separate repositories.

Their **GV-TEST runtime orchestration is shared** and currently lives in the Gestionale repository.

Application integration between Gestionale/daemon and WordPress occurs through the WordPress REST API.

The Gestionale may create or modify WordPress resources including:

* users;
* posts;
* `navigazione` content;
* categories;
* specialità;
* application metadata;
* provisioning relationships.

A WordPress change can therefore affect Gestionale behaviour even when no Gestionale source code is modified.

When changing:

* REST behaviour;
* metadata contracts;
* custom post types;
* taxonomy structure;
* capabilities;
* generated page/content structure;
* authentication;
* user roles;
* provisioning behaviour;

inspect or explicitly consider the Gestionale integration boundary.

Do not modify the Gestionale repository as part of a WordPress task unless a coordinated cross-repository change has been explicitly agreed.

If a cross-repository change appears necessary, report the dependency before modifying the second repository.

Do not assume that because runtime Compose lives in the Gestionale repository, WordPress application changes belong there.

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

If the target environment or credentials are uncertain, stop rather than guessing.

Never commit secrets to Git.

GV-TEST and automated test environments must use test data and test credentials.

---

# Dedicated automated WordPress test environment

The repository contains a dedicated automated test environment for WordPress/PHP tests.

Its purpose is to execute formal WordPress tests without modifying the persistent GV-TEST runtime database.

The main entry point is:

```bash
./tests/bin/test.sh
```

The environment is defined independently from the GV-TEST runtime.

Current components include:

* `compose.test.yml`
* `wp-tests`
* `wp-tests-db`
* Composer
* PHPUnit
* WordPress PHPUnit Test Suite
* Yoast PHPUnit Polyfills
* WP-CLI

The current test environment targets:

* PHP 8.3
* WordPress core/Test Suite 7.0.4
* MariaDB 11.4
* PHPUnit 9.6

Exact versions may evolve deliberately over time.

Do not silently upgrade them as part of an unrelated feature task.

---

# Test environment isolation

The automated test environment must remain isolated from GV-TEST runtime resources.

The test environment must not:

* join the `gv-test` Docker network;
* connect to `wordpress-db`;
* connect to `gestionale-db`;
* mount `wordpress-data`;
* mount `wordpress-db-data`;
* import GV-TEST database credentials;
* import production credentials;
* depend on the Gestionale runtime Compose.

The dedicated test database is:

`wp-tests-db`

Its database credentials are deliberately test-only.

The database storage is disposable and may use `tmpfs`.

Unlike the persistent GV-TEST runtime database, the automated test database exists specifically so tests can freely create, update and remove:

* posts;
* users;
* metadata;
* options;
* taxonomies;
* custom post types;
* temporary application state.

Destructive operations are acceptable **only when they are unquestionably targeting the dedicated automated test database**.

Do not weaken this isolation for convenience.

---

# Running WordPress PHPUnit tests

Tests based on `WP_UnitTestCase` must use the dedicated automated test environment.

Run the complete configured suite with:

```bash
./tests/bin/test.sh
```

Use normal PHPUnit filters when targeting a test class or method, for example:

```bash
./tests/bin/test.sh --filter Guidoncini_Provisioning_REST_Test
```

or:

```bash
./tests/bin/test.sh --filter test_endpoint_richiede_autenticazione_autorizzata
```

The configured test suite is the canonical discovery mechanism.

Some legacy test filenames may not be convenient to execute by passing the file path directly to PHPUnit.

Do not rename established tests merely to work around this unless renaming is part of an intentional cleanup.

When formal `WP_UnitTestCase` coverage exists or can reasonably be added, prefer it over destructive runtime/transational scripts.

Ad hoc PHP runtime or transactional tests are a fallback, not the primary testing method.

---

# WP-CLI in tests

WP-CLI is available in the dedicated test container.

Use it only within the environment appropriate to the task.

Do not configure the test container's WP-CLI to target the persistent GV-TEST WordPress database.

Before using WP-CLI for a potentially destructive operation, verify which WordPress installation and database it will operate against.

A command that is harmless against `wp-tests-db` may be destructive against the persistent GV-TEST runtime.

---

# Testing PHP changes

Choose the testing environment based on what is being verified.

## Syntax and static checks

Run appropriate syntax/static checks on the files from the **current worktree**.

Do not assume the GV-TEST runtime container contains the current worktree's version of the file.

If the current checkout is the one mounted by GV-TEST, runtime syntax checks may be appropriate.

For example:

```bash
docker exec gv-test-wordpress-1 \
  php -l /var/www/html/wp-content/plugins/guidonciniverdi/guidonciniverdi.php
```

But this only validates the file currently mounted into that container.

It does not validate a different worktree.

## Formal WordPress behaviour

When the behaviour can be tested through `WP_UnitTestCase`, use:

```bash
./tests/bin/test.sh
```

Add or update formal tests where appropriate.

## Runtime/integration behaviour

Use the persistent GV-TEST WordPress runtime when the change genuinely requires:

* HTTP behaviour;
* integration with Gestionale;
* Site Editor behaviour;
* frontend rendering;
* real block editor interaction;
* runtime-specific configuration;
* other integration behaviour not represented by the PHPUnit suite.

Do not use the persistent runtime simply because it is already running.

A successful page load alone does not prove that query or business logic is correct.

---

# Frontend development

The theme and Gutenberg blocks use frontend tooling.

Inspect the relevant `package.json` before running npm commands.

Typical scripts may include:

```bash
npm run dev
npm run build
npm run start
npm run start-sync-server
```

Use only commands that actually exist in the component being changed.

Do not:

* run dependency upgrades merely because updates are available;
* regenerate lockfiles without a task-related reason;
* commit `node_modules`;
* install unrelated packages.

When frontend source requires compilation:

1. modify source in the current worktree;
2. run the appropriate existing build;
3. inspect generated changes;
4. verify the resulting behaviour where appropriate;
5. report generated files.

Remember that building assets in an alternative worktree does not automatically make them visible in the persistent GV-TEST runtime.

Do not copy generated files directly into running containers as a substitute for proper repository state.

---

# Browser/E2E testing

Browser/E2E infrastructure is conceptually separate from the PHP `WP_UnitTestCase` environment.

Do not add Chromium, Playwright or other browser automation to the PHP test container merely for convenience.

If browser/E2E testing is introduced, keep it separately scoped and isolated from production and from persistent GV-TEST data.

Do not introduce a new browser-testing stack unless it is part of the requested task or an explicitly agreed architectural change.

---

# Activity feed / homepage development principles

The homepage activity feed is an existing application feature.

When modifying it, distinguish between:

* source content that changed;
* the squadriglia associated with that activity;
* the canonical page representing the squadriglia;
* the activity record or activity state;
* the timestamp used for ranking/consolidation;
* the content selected for the card;
* the final presentation rendered by the Gutenberg block.

Do not equate:

> latest modified WordPress post

with:

> latest active squadriglia

without inspecting the current activity-selection implementation.

Avoid creating duplicate competing representations of the same activity relationship.

Preserve the separation between:

* activity/domain detection;
* selection/ranking/consolidation;
* frontend/block presentation.

When modifying the feed, inspect the existing implementation and tests before introducing a new selection mechanism.

Do not reimplement established feed concepts through unrelated queries solely because they appear simpler locally.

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
* provisioning code;
* activity-feed code;
* integration code;
* existing tests.

Prefer extending an established project mechanism over creating a competing mechanism.

When modifying Query Loops or content selection, explicitly establish:

* which post types are intended;
* what uniquely identifies a squadriglia;
* whether multiple pieces of content can belong to the same squadriglia;
* which page is canonical;
* whether ordering uses publication date, modification date or domain-specific activity;
* where a card/link should lead;
* what happens when metadata is missing.

Do not infer these relationships without inspecting the implementation.

---

# Codex working method

Prefer a deliberate and incremental development cycle.

For any non-trivial task:

1. understand the requested behaviour;
2. verify the current worktree, repository root, Git status and branch;
3. inspect the existing implementation;
4. inspect relevant existing tests;
5. identify the smallest relevant component;
6. understand the WordPress data structures involved;
7. identify the correct execution/test environment;
8. state the proposed approach before broad or architectural changes;
9. implement the smallest coherent change;
10. run the most appropriate automated checks;
11. perform GV-TEST runtime/integration verification when actually relevant;
12. inspect the resulting Git diff;
13. report what was verified and what remains unverified.

Do not perform broad rewrites when a focused change is sufficient.

Do not refactor unrelated code solely for style.

Do not silently fix unrelated bugs.

If an unrelated problem is discovered, report it separately.

Do not modify project governance, architecture or test infrastructure merely to make an unrelated feature easier.

---

# Testing Full Site Editing changes

When a change involves the Site Editor:

1. determine whether the change exists in Git or in the database;
2. determine which template/template-part is actually being rendered;
3. save the Site Editor modification only when the task requires database-side changes;
4. verify the public site independently;
5. force-refresh where appropriate;
6. distinguish browser cache from WordPress data/template behaviour;
7. do not claim a Git change exists unless `git diff` shows it.

When comparing frontend behaviour against repository templates, remember that database overrides may take precedence.

Do not reset a database override merely to make the Git template appear active.

---

# Database safety

There are two fundamentally different database classes.

## Persistent GV-TEST database

The GV-TEST WordPress database contains persistent development/integration content, Site Editor state and test data that may be valuable for ongoing work.

Do not directly manipulate it destructively unless necessary and explicitly approved.

Do not:

* reset the database;
* drop tables;
* bulk-delete posts;
* bulk-delete users;
* delete templates;
* remove Site Editor overrides;
* bulk-rewrite metadata;
* run destructive migration experiments;

without first explaining the consequence and receiving explicit approval.

Prefer normal WordPress APIs/UI where practical for persistent content operations.

## Dedicated automated test database

`wp-tests-db` is deliberately disposable.

Formal tests may create, modify or destroy its contents as required.

No approval is needed for ordinary destructive fixture/test behaviour inside that isolated database.

If there is any doubt about which database a command targets, do not run the destructive command until the target is proven.

---

# Git rules

Before changing files verify:

```bash
git rev-parse --show-toplevel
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
* stash;
* switch worktrees;
* checkout/discard user changes.

These actions require explicit instruction.

After completing a code-changing task, inspect or report:

```bash
git status
git diff --stat
git diff
```

Use:

```bash
git diff --check
```

where appropriate.

Review the diff for accidental or unrelated changes.

Changes must remain limited to the intended task.

Normal pushes go to:

`origin`

Never assume changes in the Gestionale repository are included in a WordPress commit or vice versa.

Never include another worktree's uncommitted work in the current task.

---

# Commit discipline

When explicitly asked to create a commit:

* include only files belonging to the completed logical change;
* inspect `git status`;
* stage only intended paths;
* inspect the staged diff;
* use a commit message describing behaviour rather than merely file names;
* do not include unrelated formatting or generated changes;
* do not include secrets.

Do not push after committing unless the user explicitly requests the push.

Do not create a commit merely because tests pass.

Passing tests and creating a commit are separate actions.

---

# External side effects

Do not trigger external actions merely to test code.

Potential side effects include:

* creating users outside the intended test environment;
* sending email;
* sending Telegram notifications;
* changing remote WordPress content;
* invoking production REST APIs;
* using external credentials;
* provisioning persistent resources.

Verify the target environment first.

Use dedicated test services where available.

Automated tests must not silently escape into GV-TEST persistent services or production services.

---

# Error handling and debugging

When behaviour differs from expectations, do not immediately add another workaround.

First establish the execution path.

For WordPress this may mean checking:

1. Which worktree contains the edited file?
2. Is that exact worktree mounted into the runtime being inspected?
3. Is the expected plugin active?
4. Is the relevant code executed by PHPUnit or by persistent GV-TEST?
5. Is WordPress using an FSE database override?
6. Is the correct template being rendered?
7. Does the expected hook/filter actually execute?
8. Are other Query Loop parameters restricting results?
9. Is the expected content type/status present?
10. Are the required metadata/taxonomy values actually stored?
11. Is the relevant integration calling the endpoint expected?
12. Is the database being inspected the persistent runtime database or the disposable test database?

Prefer proving one layer at a time.

Do not treat assumptions as findings.

Do not use a runtime workaround to hide a failing formal test.

Do not alter test expectations merely to make an unintended behavioural regression pass.

---

# Definition of done

A change is complete when, where applicable:

* the intended behaviour is clearly understood;
* the correct repository/worktree/component was modified;
* changes are focused and understandable;
* no production endpoint or secret was introduced;
* appropriate syntax/static/build checks pass;
* relevant formal automated tests pass;
* runtime/integration behaviour was verified in GV-TEST when that environment is actually required;
* editor and public frontend were checked when relevant;
* integration impact was considered;
* generated artifacts were rebuilt when required;
* `git diff` contains only intended changes;
* remaining risks or unverified aspects are explicitly reported.

Testing must happen in the **appropriate environment**, not automatically in the persistent GV-TEST WordPress container.

Do not describe something as resolved if the relevant behaviour has not actually been verified.

---

# Handoff after every modification

After every task that modifies code, configuration or tests, provide a concise but self-contained handoff containing:

* task objective;
* relevant existing behaviour discovered;
* root cause, when debugging;
* worktree/branch used;
* files modified;
* files created;
* changes made;
* technical decisions;
* tests/checks performed;
* exact test results;
* environment in which each relevant verification was performed;
* GV-TEST runtime verification, when applicable;
* anything not yet verified;
* open issues or risks;
* current `git status`;
* `git diff --stat` summary;
* recommended next step.

If assumptions were necessary, state them explicitly.

The handoff must be understandable by another technician or AI without needing the preceding conversation.

Do not claim a runtime verification when only an isolated PHPUnit test was executed.

Do not claim an isolated test passed when only the persistent GV-TEST runtime was exercised.

---

# Change boundaries

Stop and request confirmation before:

* changing the overall application architecture;
* changing the established test architecture;
* introducing a new persistent data model when existing metadata may suffice;
* modifying both WordPress and Gestionale repositories;
* changing persistent database structure;
* deleting or migrating existing WordPress data;
* resetting FSE templates;
* altering authentication/permissions broadly;
* changing the GV-TEST Docker architecture;
* adding new external services;
* adding browser/E2E infrastructure;
* changing production deployment behaviour;
* modifying `AGENTS.md`.

Small implementation choices inside an already agreed task do not require repeated confirmation.

A task that explicitly authorises one of these changes does not require Codex to ask again for the same already-approved scope.

---

# Core principle

Understand both the **Guidoncini Verdi application model** and the **execution environment** before extending the project.

Prefer:

**inspect → identify the correct worktree/environment → understand → make one focused change → run formal tests → verify runtime/integration where relevant → inspect diff → report**

over:

**assume → modify the wrong checkout or database → add workarounds → discover later that WordPress was executing something else**
