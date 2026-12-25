all: dirs-build git php js db

# `docker compose exec` is root and passes by the entrypoint of the development image: every recipe line runs as www-data, the owner of the
# project (.docker/web/dev/as-dev). Outside that image (production, the host) there is no as-dev and nothing changes.
ifneq ($(wildcard /usr/local/bin/as-dev),)
SHELL := /usr/local/bin/as-dev
.SHELLFLAGS := /bin/sh -c
endif

# One output directory per run AND per suite: tests/_output/<date>-<n of the run that day>/<Suite> (web-project, decided by the user
# 2026-12-22): a suite that ran never deletes what an earlier suite or run left, and nothing runs `codecept clean`. RUN is computed
# once per `make`; the link tests/_output/latest points to the newest run (`codecept run -g failed` of the last run:
# `-o "paths: output: tests/_output/latest/<Suite>"`). Old runs are deleted only by `make clean-output KEEP=10`, by hand.
PHP := umask 000 && php
RUN := $(shell d=$$(date +%F); n=$$(ls -d tests/_output/$$d-* 2>/dev/null | sed "s#.*/$$d-##" | sort -n | tail -n 1); echo $$d-$$(( $${n:-0} + 1 )))
export RUN
suite-output = -o "paths: output: tests/_output/$(RUN)/$(1)"

guard-not-production:
	@if [ -f /.docker-production-build ]; then \
		echo "Refusing to run: this is the production image (/.docker-production-build exists)."; \
		echo "Migrations, fixtures, and schema drop/recreate must never run this way in production."; \
		exit 1; \
	fi

git:
	git config --global --add safe.directory /var/www/html

php: composer.json composer.lock
	#php bin/console nette:cache:purge
	composer validate
	composer install

js: package.json package-lock.json
	npm install
	npm run build

db: guard-not-production
	php bin/console database:create
	php bin/console orm:schema-tool:drop --force --full-database
	php bin/console nette:cache:purge
	php bin/console migrations:migrate --no-interaction
	php bin/console doctrine:fixtures:load --no-interaction

dirs-build: create-dirs chmod-dirs data-dirs

# only creates what is missing, deletes nothing (tests/Unit/MakefileDeletesDependenciesOnlyOnReinstallCest)
create-dirs: guard-not-production
	mkdir -p log backup temp

	mkdir -p temp/web
	mkdir -p temp/web/cache
	mkdir -p temp/web/mails

	mkdir -p temp/console
	mkdir -p temp/console/cache

	mkdir -p log/web
	mkdir -p log/console

	mkdir -p www/avatars

# only the own files: chmod of a file of somebody else (left by root from before as-dev) is refused, and it is open already (umask 000)
chmod-dirs:
	find temp log -user "$$(id -u)" -exec chmod 777 {} +

# the ONLY target that deletes vendor, node_modules and temp: a clean install, run it on purpose (no other target depends on it)
reinstall: clean dirs-build git php js db

clean: guard-not-production
	rm -rf temp vendor node_modules

# the uploaded files outside www/ (attachments of posts, images of contributte/imagist): written by the web server (www-data);
# nothing is deleted, safe to run any time
data-dirs:
	mkdir -p data/attachments data/images
	find data -user "$$(id -u)" -exec chmod 777 {} +

migration:
	php bin/console migrations:generate
	chmod 777 /var/www/html/app/Database/Migrations -R

migrate: guard-not-production
	php bin/console migrations:migrate --no-interaction

update:
	git config --global --add safe.directory /var/www/html
	composer update
	npm update
	npm run build

phpstan:
	# the tests are analysed too: the Codeception actors are generated first
	php vendor/bin/codecept build
	php vendor/bin/phpstan analyse -vvv --memory-limit 2048M

# dependencies: used but not in composer.json, dev packages used by production code, packages nobody uses (composer-dependency-analyser.php)
deps:
	php vendor/bin/composer-dependency-analyser

# the layers of app/ (deptrac.yaml): the model (Entity, Facade, Service...) never depends on the UI
deptrac:
	php vendor/bin/deptrac analyse --no-progress

# coding standard: ruleset.xml (contributte/qa adjusted; the same file in alfred, web-project and family-tree)
qa:
	composer qa

# phpcbf fixes what it can, the rest of `make qa` is fixed by hand
cs-fix:
	composer cs-fix

# refactoring (rector.php: the PHP version of composer.json, dead code, type declarations): dry run / change
rector:
	$(PHP) vendor/bin/rector process --dry-run

rector-fix:
	$(PHP) vendor/bin/rector process

# --- tests (Codeception, same setup as web-project; Functional/Acceptance need the running web container, Acceptance also selenium-chrome) ---
# the database of the tests (config/env/testDatabase.neon, its name ends with _test): dropped, created, migrated and filled with
# the fixtures. The tests never touch the dev database.
test-database: guard-not-production
	rm -rf temp/console-test/cache temp/web-test/cache
	umask 000 && APP_TEST_DB=1 php bin/create-test-database.php

test-build:
	umask 000 && mkdir -p tests/_output/$(RUN) && ln -sfn $(RUN) tests/_output/latest
	php vendor/bin/codecept build

# known-bug = failing on purpose until fixed (like alfred), not regressions
# Unit = no container, no database (tests/Unit.suite.yml); Integration = the DI container + the database, no web server
unit: test-build
	php vendor/bin/codecept run --steps -v --skip-group known-bug Unit $(call suite-output,Unit)

integration: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Integration $(call suite-output,Integration)

# Regression = one file per bug that happened (tests/Regression.suite.yml)
regression: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Regression $(call suite-output,Regression)

functional: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Functional $(call suite-output,Functional)

acceptance: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Acceptance $(call suite-output,Acceptance)

# the suites cheapest first; stops at the first failing one
test: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Unit $(call suite-output,Unit)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Integration $(call suite-output,Integration)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Regression $(call suite-output,Regression)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Mutation $(call suite-output,Mutation)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Concurrency $(call suite-output,Concurrency)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Functional $(call suite-output,Functional)
	php vendor/bin/codecept run --steps -v --skip-group known-bug Acceptance $(call suite-output,Acceptance)

# Mutation = tests that exist because Infection found behaviour nothing watched (tests/Mutation.suite.yml)
mutation: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Mutation $(call suite-output,Mutation)

# line coverage of app/ (codeception.yml `coverage:`): pcov is in the dev image only and off by default
coverage: test-build test-database
	php -d pcov.enabled=1 vendor/bin/codecept run --coverage --coverage-html --coverage-text $(call suite-output,Coverage)

# deletes the old runs but the newest KEEP (default 10); the only target that deletes anything of tests/_output
clean-output: guard-not-production
	@ls -1d tests/_output/20*-* 2>/dev/null | sort -V | head -n -$(or $(KEEP),10) | xargs -r rm -rf

# contributte/scheduler (config/scheduler.neon), run inside the container (opt-in, nothing starts it on its own):
# scheduler-run = the due jobs once (what a cron of the host runs every minute), scheduler-loop = every minute until Ctrl+C
scheduler-run:
	mkdir -p temp/console/scheduler
	php bin/console scheduler:run

scheduler-loop:
	mkdir -p temp/console/scheduler
	while true; do php bin/console scheduler:run; sleep 60; done

# Concurrency = two requests at the same moment as two processes (tests/Concurrency): changes shared rows, runs alone
concurrency: test-build test-database
	php vendor/bin/codecept run --steps -v --skip-group known-bug Concurrency $(call suite-output,Concurrency)

# mutation testing (infection.json5): `make infection` = all of app/, slow. One part: `make infection PART=app/Core THREADS=1`
# (PART is a path below app/, a folder or a file); the log of a part is copied to
# temp/infection/parts/infection-<part>.log (the plain log temp/infection/infection.log is overwritten by every run)
# Runs as the owner of the project like every target (as-dev): `docker compose exec bb-web make infection PART=...`
# Taken over from web-project (the template), explained in AGENTS.md "Mutation testing (Infection)":
# - the JIT is off for the whole run (tests/infection-ini/jit-off.ini): pcov + JIT write a warning to stderr and Infection stops the tests on it
# - the coverage is made here, not by Infection, and every test in its junit.xml gets the time of its whole class (bin/infection-junit.php): Infection allows a mutant
#   5 s + 5 x (the time of the FIRST test of each class that covers the line), but the adapter runs WHOLE test files, so a mutant
#   that no test notices ran out of time and was reported as "timed out" instead of "escaped"
INFECTION_COVERAGE := temp/infection/coverage
INFECTION_PHP := PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d:$(CURDIR)/tests/infection-ini php
INFECTION_COVERAGE_RUN = umask 000 && $(INFECTION_PHP) -d pcov.enabled=1 vendor/bin/codecept run Unit,Integration,Mutation,Regression --skip-group=known-bug --skip-group=jit-settings --no-colors --coverage-phpunit coverage-xml --xml junit.xml -o "paths: output: $(CURDIR)/$(INFECTION_COVERAGE)" -o "coverage: enabled: true" -o "coverage: include: [app/*]" --disable-coverage-php > /dev/null
infection: test-build test-database
	$(RM) -r $(INFECTION_COVERAGE)
	$(INFECTION_COVERAGE_RUN)
	php bin/infection-junit.php $(INFECTION_COVERAGE)/junit.xml
	umask 000 && $(INFECTION_PHP) vendor/bin/infection --coverage=$(INFECTION_COVERAGE) --skip-initial-tests --show-mutations --only-covering-test-cases --threads=$(or $(THREADS),1) $(if $(PART),--filter=$(PART),) $(FILTER)
	@if [ -n "$(PART)" ]; then mkdir -p temp/infection/parts && cp temp/infection/infection.log "temp/infection/parts/infection-$$(echo $(PART) | tr / -).log"; fi

# Only the lines changed since BASE (a commit / branch, default origin/master); fails when a mutant of a changed line escapes (--min-msi=100)
BASE ?= origin/master
infection-diff: test-build test-database
	$(RM) -r $(INFECTION_COVERAGE)
	$(INFECTION_COVERAGE_RUN)
	php bin/infection-junit.php $(INFECTION_COVERAGE)/junit.xml
	git config --global --add safe.directory $(CURDIR)
	umask 000 && $(INFECTION_PHP) vendor/bin/infection --coverage=$(INFECTION_COVERAGE) --skip-initial-tests --show-mutations --only-covering-test-cases --git-diff-lines --git-diff-base=$(BASE) --min-msi=100 --min-covered-msi=100

# JavaScript lint (eslint.config.js)
lint:
	npm run lint
