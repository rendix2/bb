# AGENTS.md – bb (fórum v Nette)

Paměť pro AI agenty (Claude Code). Podrobná dokumentace je v Obsidianu:
`/mnt/c/obsidian/homelab/Homelab/Projekty/BB/` (index `_BB.md`).

## Co to je
Diskusní fórum (styl phpBB: kategorie → fóra → témata → příspěvky, PM, ankety, poděkování,
hlášení, ranky, avatary, moderace, admin). Historie od 2018 (dibi + MySQL); **přepis na Doctrine (nettrine) + PostgreSQL + novou
UI strukturu je hotový** (starý kód smazán 2026-11-25). PHP >= 8.5.

## Prostředí
- Docker: `docker compose up -d`, služba **`bb-web`** (PHP 8.5 Apache, http://localhost:9380), adminer 9382, `bb-postgres` 5732,
  `bb-redis` 6479 (MySQL zrušena v řezu 8a, 2026-11-25). Porty jsou zvolené tak, aby běžel zároveň s alfred/web-project/family-tree.
  Příkazy: `docker compose exec -T bb-web …`.
- Větev `master`, `composer.lock` je verzovaný, `package-lock.json` je v repu taky.
- Žádný cíl Makefile nemaže nainstalované věci: `make dirs-build` (i `make` / `make all`) jen vytvoří chybějící adresáře a otevře práva. Čistou instalaci dělá jen
  `make reinstall` (= `clean` + instalace: smaže `temp`, `vendor`, `node_modules` a **dropne DB**); hlídá `tests/Unit/MakefileDeletesDependenciesOnlyOnReinstallCest` (jako web-project).
- `make db` = drop celé DB + migrace + fixtures (destruktivní).
- `make phpstan` (level 2 + strict rules + doctrine, **0 nálezů od 8d** 2026-11-25; vlastní DBAL typ `ip_address` má deskriptor `app/PHPStan/IpAddressTypeDescriptor`), `make rector`.
- **Testy: Codeception jako web-project** (od 2026-11-19): `make unit|integration|functional|acceptance|test|coverage` (nic nemaže).
  Sady Unit (bez DB), Integration (DI kontejner + testovací DB), Mutation (`tests/Mutation`, jako Integration: chování, které nic nehlídalo a našel ho Infection; `make mutation`), Functional (PhpBrowser na `bb-web-test`), Acceptance (`selenium-chrome`, porty 4744/5903/7903).
  Převzaté konvenční testy: `tests/Unit/MigrationConventionsCest`, `tests/Integration/Schema/*`, `MigrationsDownUpCest`, `BigIntIdentifiersCest`,
  `ForeignKeyOnDeleteCest` (= cíl kroku 0: srovnat entity a migrace). Skupina `known-bug` (Make ji přeskakuje) = záměrně padající do opravy:
  zatím prázdná; `FlashMessageIsAnObjectCest` hlídá naostro od 8c, `NoStaticMethodsOrTraitsCest` od 8b (2026-11-25). `QueriesUseTheQueryBuilderCest` hlídá naostro od 7f (2026-11-24).
- **Limity pokusů nejdou obejít souběhem** (z web-project 6e985a2): spočítání a zápis pokusu je jeden krok (`claim()`) pod advisory
  zámkem `App\Database\AttemptLock`, jediné místo s ručním SQL. Sada **`tests/Concurrency`** (`make concurrency`, i v `make test`):
  dva procesy (`tests/Support/Concurrency/worker.php`) nad testovací DB, zastavené zámkem tabulky; pouštět samostatně.
- **Testy nikdy nepracují nad dev databází** (2026-12-22, ze šablony): `make test-database` (závislost všech testových cílů) zahodí,
  vytvoří a naplní `bb_test` (`config/env/testDatabase.neon`, `bin/create-test-database.php` odmítne jméno bez `_test`). Testovací DB
  volí jen proměnná `APP_TEST_DB=1` (šablona se ptá i na hlavičku `Host`; tady záměrně ne): má ji služba **`bb-web-test`** (bez
  zveřejněného portu, na ni míří Functional a Acceptance) a konzole skriptu. K tomu vlastní `temp/<ctx>-test`, Redis 2 a 3, obrázky a
  přílohy v temp. Po změně schématu stačí pustit testy; před přímým `codecept run` pustit `make test-database`. Po `git pull` poprvé
  `docker compose up -d`. Hlídá `Unit/TestsUseTheirOwnDatabaseCest`.
- **Regresní sada `tests/Regression` (jako web-project, `make regression`):** jeden soubor na chybu, která se STALA (`tests/Regression/<Oblast>/<Příznak>Cest.php`), docblock
  `Symptom` / `Cause` / `Fix` / `Found` (datum) / `Fails without the fix` (hlídá `Unit/RegressionTestsAreDocumentedCest`); test musí bez opravy padat. Kontejner a DB jako
  Integration (`tests/Regression.suite.yml`, actor `RegressionTester`); sdílené kroky (`createUser`, `login`, `em`, `seePageIsRefused`) jsou v modulu `Helper\AppSteps`.
- **Formuláře nemají CSRF token** (jako web-project, od upgradu na `nette/forms` 3.3, kde je `addProtection()` deprecated): formulář z cizího webu odmítne `nette/application` 3.3
  (`Sec-Fetch-Site`); `allowCrossOrigin()` nepoužívat. V testech `$I->comeFromAnotherSite()` / `comeFromThisSite()`, přes HTTP `Functional/CrossSiteFormsAreRefusedCest`.
- **Žádné proxy třídy Doctrine** (jako web-project): `lazyNativeObjects: true` v `config/ext/nettrine.neon`, líné entity jsou nativní lazy objekty PHP; `symfony/cache` `^8`,
  `symfony/var-exporter` se přímo nepožaduje.
- Codestyle: `ruleset.xml` = `contributte/qa` + sniffy `tools/phpcs/Rendix2` (stejný soubor jako web-project, neměnit bez uživatele; hlídá `Unit/CodingStandardSniffsCest`). `make qa` (`composer qa`) musí mít **0 nálezů**, `make cs-fix` opraví, co umí.
- Konzole: `php bin/console` (contributte/console; migrations, fixtures, `database:create`, `mail:send-queue`, `app:cleanup`, scheduler).
  Cron = `contributte/scheduler` (`config/scheduler.neon`, `make scheduler-run` / `scheduler-loop`; sám se nespouští).
  `app:cleanup` (každou hodinu) maže prošlé záznamy (`RetentionRule`) a účty, které nikdo neaktivoval (30 dní po vypršení aktivace);
  účet deaktivovaný správcem nebo s jakoukoli známkou použití (`AccountUseService`) zůstává.
- Další cíle: `make deps` (composer-dependency-analyser), `make deptrac` (vrstvy `app/` podle `deptrac.yaml`: model nezná UI, `Rule` smí jen
  na `Entity` a `Enum`), `make lint` (ESLint).
- **Vývojové kontejnery zapisují jako vlastník projektu** (web-project 9c59592; jen dev image, `.docker/web/dev/`): `dev-entrypoint` dá
  při startu `www-data` UID/GID vlastníka `/var/www/html`, `make` běží jako `www-data` (`as-dev`). `docker compose exec` je dál root:
  přímý příkaz, který zapisuje, jde přes `as-dev` (`docker compose exec bb-web as-dev composer …` / `as-dev php …`). Po změně v `.docker/`
  `docker compose up -d --build`. Checkout z doby před touto změnou se předá jednou (nic se nemaže):
  `docker compose exec bb-web sh -c 'find temp log data backup vendor node_modules tests/_output tests/Support/_generated www composer.lock package-lock.json .deptrac.cache \( -user 0 -o -user 33 \) -exec chown -h www-data:www-data {} +'`.
  **Spolehlivé jen na Linuxu a ve WSL** (rozhodnutí uživatele 2026-12-24). Hlídá `Unit/DevContainersWriteAsTheOwnerCest`.
- Latte `^3.1.11` a `ublaboo/datagrid ^7.3` (jako web-project, 2026-12-24); dřívější `conflict` na `latte/latte >= 3.1.8` je pryč. Po zvednutí
  Latte proklikat gridy administrace za běhu (dřív byl každý grid 500 kvůli deprecation v `datagrid.latte` pod `tracy.strictMode`).

## Architektura
- `app/Bootstrap.php` – kontext `web`/`console` (oddělené `temp/<ctx>`, `log/<ctx>`); načítá
  `config/common.neon`, `config/services.neon`, `config/env/{dev,prod}.neon`.
  Debug režim (Tracy) zapíná jen proměnná `NETTE_DEBUG=1` (nastavuje ji `docker-compose.yml`); bez ní je vypnutý (`Regression/Security/DebugModeIsOffWithoutTheVariableCest`).
- Mapování presenterů: `App\UI\*\**Presenter` → **stránky jsou jen v `app/UI/`**. Router: `App\Core\RouterFactory`
  (`<presenter>/<action>/<uuid|id>`, výchozí `Web:Home`).
- Stránka: `app/UI/<Modul>/<Entita>/<Akce>/` (presenter + `*Values` + DataGrid + `default.latte` + `Translations/*.cs|en.json`).
- Model: `app/Model/Entity` (Doctrine atributy, `id` BIGINT + `uuid` Ramsey), `Repository`, `Facade`, `Service`, `Security` (práva a
  viditelnost fór), `Rule` (rozhodování bez spolupracovníků), `Enum` (mj. výsledky pravidel).
- Dál: `app/Database/{Migrations,Fixtures,Types}`, `app/Core` (authenticatory, router, automatické přihlášení), `app/Settings` (hodnoty z neonu),
  `app/DI/ServicesExtension` (registrace příkazů, pravidel a hodin), `app/ConsoleModule` (příkazy a scheduler), `app/PHPStan` (vlastní pravidla),
  `app/Forms` (kopie z web-project: `*FormControl*`, `IconBootstrapForm`, `Renderer`, `Mapper`).
- Repozitářovou třídu má jen entita, jejíž repozitář má vlastní metody (dnes `User`, `Topic`, `Post`, `UserFavouriteUser`); ostatní
  mají holé `#[Entity]` a berou se přes `$em->getRepository()`. Injektovaný repozitář se registruje v `config/services.neon` přes
  `entityManagerDecorator::getRepository(...)`.

## Model/Rule (priorita uživatele, 2026-12-24)
- Rozhodovací logika se vytahuje z presenterů a služeb do `app/Model/Rule`: třída bez spolupracovníků (data přijdou parametrem), problém
  vrací jako enum z `Model/Enum`, hlášku a výjimku volí volající. Registruje se v `ServicesExtension::registerRules()`, Unit test v
  `tests/Unit/Model/Rule`.
- **Nejdřív test dnešního chování (i na hranicích), pak přesun**; samotný přesun chování nemění. Nalezená chyba = samostatný commit
  s regresním testem. Jedno pravidlo = jeden commit. Triviální pravidlo (jedna podmínka bez duplicity) se nevyrábí; nejdřív se podívat,
  jestli už pravidlo neexistuje (`LastAdministratorRule::isAdministrator()` tři místa opisovala).
- Testy, které služby skládají ručně (`ClockDrivenServicesCest`, `ClockDrivenAdminCest`, `TopicMovePagesCest`, v `tests/Mutation`
  `AttachmentServiceCest`, `LanguageAdminServiceCest` a `UserEmailChangeServiceCest`), je po přidání parametru konstruktoru potřeba doplnit.

## Čas
- „Teď“ jde jen z `Psr\Clock\ClockInterface` (`App\Model\Service\SystemClock`); entity berou okamžik v konstruktoru (`DateTimeImmutable $now`).
  Hlídá `NoSystemTimeRule` (PHPStan) a `Unit/NoDirectClockReadCest`; uložený text se parsuje přes `Nette\Utils\DateTime::from()`.
  V testech `Tests\Support\Clock\FixedClock`.

## Tajemství v logech a v image
- Tracy skrývá jména z `Bootstrap::HIDDEN_KEYS` (ne z neonu: platí i pro chybu před vytvořením kontejneru); nový parametr nebo hlavička se
  secretem tam patří, hlavička i jako `http_…` (`Regression/Mail/SecretOf{Url,Header}StaysOutOfTheLogCest`).
- Mimo debug `zend.exception_ignore_args=1` (nastavuje `Bootstrap` po `enableTracy()`), Apache loguje požadavky s tokenem bez query stringu,
  mailový log má tokeny nahrazené `[token]`.
- **Cache metadat Doctrine po změně tříd** (smazaný nebo přejmenovaný repozitář či entita): starý checkout ji má v `temp/<ctx>/cache/nettrine`
  a PHPStan hlásí `unknown class`. Po pullu `docker compose exec bb-web as-dev php bin/console orm:clear-cache:metadata` a
  `as-dev php vendor/bin/phpstan clear-result-cache`. Prod image ji čistit nemusí (`temp` je v `.dockerignore`, image začíná s prázdnou);
  nasazení, které si `temp` mezi verzemi nechává (svazek, `git pull` na serveru), musí smazat `temp/web/cache` a `temp/console/cache`.
- Prod image: `docker build -f .docker/web/prod.Dockerfile .` (bez CI, `config/env/prod.neon` musí v kontextu být a v image zůstane).
  Co ignoruje git, ignoruje i `.dockerignore` (`Unit/NothingLocalGoesIntoTheImageCest`).

## Přepis (rozhodnutí 2026-11-19, hotovo)
- bb se psal znovu, funkčně zhruba jak to bylo: nový kód nad Doctrine modelem podle konvencí web-project, starý se mazal, až ho nová stránka
  nahradila. Dibi, MySQL (vč. `pdo_mysql` a `dev/sql/`) i starý kód jsou pryč (jsou v historii gitu).

## Cíle modernizace (2026-11-19, detail v Obsidianu „2026-11-19 BB – cíle a analýza modernizace“)
- bb nikde neběží, žádná produkční data.
- bb **sleduje web-project** (šablona, stejně jako alfred a family-tree), změny z ní se portují; společné mechanismy 1:1, rozdíly jen doménové
  s komentářem `bb:`.
- Hotovo: bez dibi, MySQL, traitů a vlastních statických volání; codestyle contributte/qa; tests/, Makefile a konvenční testy jako web-project.
  Zbývá: PHPStan level 10 (dnes 2 + strict rules; úroveň nezvedat bez uživatele), pravidla z `phpstan.entities.neon` a `phpstan.query-builder.neon`.
- Dotazy: hybrid jako ve web-project. Jednoduché `find`/`findOneBy` přímo přes `$em->getRepository()`, repozitářová metoda jen pro QB s joiny/agregací, opakovaný dotaz nebo doménové pravidlo (s přesným `@return`). Žádné prázdné repozitáře ani wrappery `findByXId`/`findByX`.

## Účet a přihlášení (ze šablony, 2026-12-25)
- Klíč z odkazu v mailu (aktivace, obnova hesla, změna e-mailu) se ukládá jen jako SHA-256 (`LinkTokenService`); klíč zná jen mail.
- „Zůstat přihlášen“: cookie `série:token`, token se mění při každém použití (starý platí 30 s, později ruší záznam), strop 90 dní.
- Správce, který mění VLASTNÍ heslo nebo e-mail v administraci, zadává současné heslo (`OwnPasswordConfirmation`); rychlá úprava v
  seznamu uživatelů vlastní e-mail nemění.
- bb nemá stránku přihlášených zařízení ani „Odhlásit ostatní“ (šablona a875475 se proto nepřenesla).

- První správce nové instalace: `php bin/console app:create-admin <username> <email> <name> <surname>` (heslo se zeptá; do prázdné DB
  založí i roli Admin a jazyky). Fixtures (účty se známým heslem) jsou jen vývojový nástroj: `require-dev`, rozšíření v `env/dev.neon`.
- Maily bez SMTP (`mail: smtp: false`) jdou přes `mail()` PHP; produkce nastaví `mail:` v `prod.neon`. Odesílatel (From) se zatím neřeší.

- Uniklá hesla (cilician) mají vlastního Guzzle klienta s `base_uri` (`pwnedPasswords.url`, `config/ext/pwned.neon`); v testech je to
  služba `bb-wiremock` (`.docker/wiremock/mappings`), nikdy skutečná služba. Po pullu `docker compose up -d`. Selhání služby heslo
  pustí a zaloguje.

## Viditelnost fór
- Vypnuté fórum nebo kategorie vypíná i všechna podfóra (rozhodnutí uživatele 2026-12-24): rozhoduje `ForumReadableRule` (celá cesta
  k nejvyššímu fóru), ptají se ho stránky, `ForumVisibilityService` (hledání, profily, seznamy) i přesun témat (cíle a hlášky „přesunuto do“).
  Nové místo, které fóra nebo témata vypisuje, se ho musí zeptat taky.
- Nadřazená **kategorie** (`category.parent`) se na podkategorie nepřenáší; o tom se nerozhodovalo.

## Pravidla (navíc ke globálnímu ~/.claude/CLAUDE.md)
- **Nette first, our own code second** (decided by the user 2026-12-22): before writing a helper, a service or a rule of our own, look for the solution in the Nette packages that are installed (`nette/utils`: `Random`, `Strings`, `Arrays`, `Validators`, `Json`, `Finder`, `FileSystem`, `DateTime`, `Html`, `Image`, `Type`; `nette/http`, `nette/security`, `nette/caching`, `nette/mail`, `nette/forms`, `nette/application`, `nette/di`, `nette/schema`, `latte`, `tracy`) and in their documentation (https://doc.nette.org), then in the Contributte packages we use, and only then our own solution (order: 1. Nette and its documentation, 2. Contributte, 3. our own). **Our own solution is never written on one's own** (clarified by the user 2026-12-22): when neither Nette nor Contributte has it, tell the user what was looked at and why it is not enough, discuss it, and write it only after that (and say in its docblock what was looked at and why it was not enough). A PHP function that Nette wraps is not called directly: a random token is `Nette\Utils\Random::generate(64, '0-9a-f')`, never `bin2hex(random_bytes(32))` (`random_bytes()`, `rand()`, `mt_rand()`, `uniqid()` are refused by `phpstan.disallowed.neon`). The static API of a Nette class is fine (see "No static calls"); the skill `nette:nette-utils` and the others list what exists.
- **Schéma (krok 0 hotový 2026-11-19):** entity popisují DB úplně (komentáře, id `BIGINT` → `int`, `#[JoinColumn]` s `nullable`/`onDelete`,
  `#[ManyToOne]` s `cascade: ['persist']`), hlídá `tests/Integration/Schema/*`. `onDelete`: CASCADE pro vše, co patří uživateli / obsahu;
  bez `onDelete` (NO ACTION) jen `users.language`, `category.parent`, `forum.parent`, `forum.category`.
  Skupiny nemají moderátora (`groups.moderator` zrušen 2026-11-24, fóra moderují `moderator_user`/`group_moderator`). Tabulky v množném čísle, kde je název klíčové slovo SQL (`users`, `groups`) - žádné uvozovky v `#[Table]`.
  Bez cyklů cizích klíčů (proto `topic` nemá `first_post_id`/`last_post_id`/`poll_id`). Soukromé zprávy = vlákna `private_message_*`.
  `cascade: 'remove'` na `ManyToMany` NIKDY (maže entity na druhé straně, ne vazební řádky).
- **Konce řádků LF** (`.gitattributes`: `* text=auto eol=lf`, repo převedeno 2026-11-19). Nové soubory piš s LF.
- **Migrace: 1 tabulka = 1 migrace** (Schema API, `public.` prefix, komentáře sloupců, indexy `K__Tabulka__sloupec`, FK `FK__Tabulka__sloupec`). Migrace se smí **upravovat zpětně** (nic neběží v produkci) – změnu tabulky dej do její zakládací migrace, ne do nové ALTER migrace; DB pak znovu `make db`.
- Nový kód jen do nové struktury (`app/UI`, `app/Model`), DB přes Doctrine/QueryBuilder, ne dibi.
- Tajemství: `config/env/*.neon` obsahují přístupy – nevypisovat.
- **Produkční konfigurace** (jako web-project): v gitu je jen `config/env/prod.neon.dist` (tvar bez skutečných hodnot); skutečný `config/env/prod.neon` je v `.gitignore`, vytvoří se zkopírováním `.dist` a doplněním hodnot. Načítá se, když není zapnutý debug (`NETTE_DEBUG`).
- **Odkazy v mailech** se skládají z `env.url`, nikdy z hlavičky `Host` požadavku (jako web-project): `ServicesExtension::registerMailLinkGenerator`,
  `config/ext/mailing.neon`. Bez adresy se schématem aplikace nenastartuje. Hlídá `Regression/Mail/LinksOfMailsDoNotFollowTheHostHeaderCest` a
  `Unit/TheApplicationNeedsItsAddressCest`.

- **`findOneBy()` / `findBy()` only by ONE column** (decided by the user 2026-12-23, every project): several columns, an order or a limit go through the QueryBuilder (`setMaxResults(1)` and an order where one row is taken from several). Guarded by `Unit/FindByOneColumnCest`. `count([...])` is not decided yet.

- **A selector in a test is an attribute of `Locator::find()`** (decided by the user 2026-12-23): `Locator::find('*', ['class' => 'post-author'])`, `Locator::find('form', ['id' => 'frm-loginForm'])` (`find()` matches the whole value of the attribute: a class only where the element has no other one, else a `dontSee` passes by mistake); the presence of an attribute is `Locator::find('*', ['data-x'])`, a position `Locator::elementAt(Locator::find(...), n)`; hand-written CSS is not allowed even inside `Locator::contains()` / `firstElement()` (the places `find()` cannot express yet - descendants, several classes, bare elements - are still being converted; `Unit/AcceptancePathsUseLocatorCest` counts them per file in `NOT_YET`, a list that only shrinks).

## Output of the test runs (decided by the user 2026-12-22, from web-project)

Every `make` run writes to `tests/_output/<date>-<n of the run that day>/<Suite>` (`RUN` of the Makefile, computed once per `make`, so `make test` is ONE run; the coverage is `Coverage`); `tests/_output/latest` is a link to the newest run (`codecept run -g failed -o "paths: output: tests/_output/latest/<Suite>"`). No target runs `codecept clean` (`Unit/SuitesKeepTheirOwnOutputCest`). Old runs go only by `make clean-output KEEP=10` (by hand). The reports of Infection are in `temp/infection/`, those of the parts of `make infection PART=` in `temp/infection/parts/`. A direct `codecept run` without `-o` still writes to the root of `tests/_output`.

## Test containers

- **A test's DI container must be freed (one per test, one process):** `config/codeception/common.neon` switches off the Tracy panels that hold their container (`translation: debugger`, `di: debugger`, `security: debugger`: `initialize()` adds panels to the one static Tracy bar), the Integration suite runs NetteDIModule with `debugMode: false` (debug mode declares a new container class for every test) so `%debugMode%` is `false` there too (the configurator wins over a `parameters:` entry): an option that needs it is set explicitly, and `application.application` keeps `$catchExceptions = false` (a 403 / 404 reaches the test). A new extension with a panel is checked too. Guarded by `Integration/ContainerIsReleasedCest` (same in alfred, web-project, family-tree and bb).

## Doctrine: QueryBuilder style and entity mapping (PHPStan rules, user 2026-12-09 / 2026-12-10)

Ported from family-tree (details and the history: Obsidian `2026-12-09 Family-tree – PHPStan pravidla pro QueryBuilder a entity, N+1, pokrytí testy`). Both rules live in `app/PHPStan/Rules/`, are pinned by `tests/Unit/QueryBuilderStyleRuleCest` / `EntityMappingRuleCest` on the fixtures in `tests/Support/Data/query-builder-style` and `entity-mapping` (excluded from the analysis; a line `// expect: <identifier>` must be reported with exactly that identifier). The baseline stays empty, so a check is switched on only when it has no violation left.

- **QueryBuilder style (`QueryBuilderStyleRule`, NOT enabled yet):** `$em->getRepository(X::class)->createQueryBuilder('_x')->select('_x')->addSelect('_y')->leftJoin('_x.y', '_y')->addSelect('_z')->leftJoin(...)->where('...')->setParameter('a', $a)->andWhere('...')->setParameter('b', $b)`. A query starts at the repository with an alias (not `$em->createQueryBuilder()->from()`), `select()` / `addSelect()` takes one alias, every join has its `addSelect()` DIRECTLY in front of it (N+1: an unselected join leaves a lazy proxy; scalar / aggregate queries are exempt), a parameter is set directly after its condition, a compound condition (AND / OR outside a subquery) is built with `$qb->expr()->andX()` / `orX()` / `in()`, no variable is concatenated or interpolated into DQL. Violations on 2026-12-24: 49 joins without `addSelect`, 34 parameters not after their condition, 29 `select()` with several aliases, 16 `noRepository`, 4 compound conditions, 1 variable in DQL. List them: `php vendor/bin/phpstan analyse -c phpstan.query-builder.neon --no-progress --error-format=raw`; when the last one is rewritten, move the rule into `rules:` of `phpstan.neon` and delete `phpstan.query-builder.neon`.
- **Entity mapping (`EntityMappingRule`, eleven checks, each switched on in `checks` of the service in `phpstan.neon`):** `entity.dateTimeWithoutZone` (a time is `Types::DATETIMETZ_IMMUTABLE`), `entity.propertyNotPublic`, `entity.columnWithoutComment` (`options: ['comment' => '...']` on every `#[Column]` and `#[JoinColumn]`; an owning `#[ManyToOne]` / `#[OneToOne]` needs a `#[JoinColumn]`), `entity.tableWithoutComment` (`#[Table(name: '...', options: ['comment' => '...'])]`; Doctrine's `Table` has no `comment:` parameter), `entity.withoutPrimaryKey`, `entity.indexName` (`#[Index]` = `K__<Table>__<Columns>`, `#[UniqueConstraint]` = `UK__...`, no `unique: true`, no `#[Table(indexes:, uniqueConstraints:)]`), `entity.eagerFetch`, `entity.collectionNotInitialised` (`new ArrayCollection()` in the constructor), `entity.nullableNotInitialised` (a nullable property is assigned in the constructor), `entity.stringWithoutLength`, `entity.nameNotExplicit` (`name:` on `#[Table]`, `#[Column]`, `#[JoinColumn]`). Switched OFF today (violations: on 2026-12-24: 318 without an explicit `name:`, 40 index names, 10 nullable properties not assigned in the constructor, 1 string without length) - list them with `php vendor/bin/phpstan analyse -c phpstan.entities.neon --no-progress --error-format=raw`. A new / changed entity follows all eleven at once; a comment of a column goes into the migration too.
- Run the tests as the owner of the project (`docker compose exec bb-web make …` or `… as-dev php vendor/bin/codecept run Unit …`), not as root.

## Code rules (PHPStan + tests, ported from family-tree 2026-12-10)

Rules in `app/PHPStan/Rules/`, pinned by `tests/Unit/CodeRulesCest` on `tests/Support/Data/code-rules` (a line `// expect: <identifier>` must be reported with exactly that identifier; the directory is excluded from the analysis). The baseline stays empty.
- **No nested ternary** (`NoNestedTernaryRule`, ON): `$a ? $b : ($c ? $d : $e)` is an if / elseif chain or a helper method; phpcs does not check it, `?:` is refused by strict-rules.
- **Properties are initialised in the constructor** (`NoPropertyDefaultRule`, ON, every class; a test: in `_before()`), never at the declaration. Exceptions the rule knows: static, promoted parameters, a property redeclared from a parent class, `#[Persistent]` / `#[Parameter]`, a NOT mapped property of a Doctrine entity (Doctrine does not call the constructor of a loaded object).
- **No `switch`** (`NoSwitchRule`, ON): use `match` (strict, no fall through) or `if` / `elseif`.
- **No `match (true)`** (`NoMatchTrueRule`, ON): a `match` compares ONE value with constants; a chain of conditions is `if` / `elseif` (a variable set to its default first, then overridden) or a helper method with early returns.
- **Forbidden calls are in `phpstan.disallowed.neon`** (`spaze/phpstan-disallowed-calls`, ported from web-project 2026-12-22, included from `phpstan.neon`): the presets `insecure` and `loose`, `dump()` / `bdump()` / `Debugger::barDump()` (log with `Debugger::log($e, ILogger::EXCEPTION)`), hand-written SQL / DQL (`createQuery()`, `createNativeQuery()`, `Connection::executeQuery()` / `executeStatement()` / `fetch*()`; migrations and tests exempt), the result cache of a Doctrine query, `Container::getByType()` / `getService()`, the dangerous / process functions (tests exempt), `random_bytes()` / `rand()` / `mt_rand()` / `uniqid()` (a token is `Nette\Utils\Random::generate(64, '0-9a-f')`), and `mb_strtolower()` / `mb_substr()`, `preg_*`, `json_*` (use `Nette\Utils\Strings` and `Json`; `app/PHPStan` and the tests keep `preg_*`). `Strings::trim($s, $charlist)` takes LETTERS, not a pattern. A new exemption is an `allowIn` of the entry (paths relative to the neon file), never an `ignoreErrors`. `composer require` here needs `--ignore-platform-req=php` only if `roave/security-advisories` conflicts with the PHP of the image.
- **No static calls of our own code** (`NoOwnStaticCallRule` ON in `phpstan.neon` (a call `Class::method()` of our own namespace; `self` / `static` / `parent`, enums, constants and vendor libraries are fine; `allowedClasses` lists legacy helpers, the list only shrinks).)
- **Migrations use the Schema API** (`tests/Unit/MigrationsUseTheSchemaApiCest`): no hand-written `CREATE` / `DROP TABLE`, `ALTER TABLE ... ADD / DROP / RENAME`, `CREATE INDEX` on plain columns in `addSql()`; `addSql()` is for data and what DBAL cannot express (extension, expression index, `USING`, `DO $$`). Every migration is checked (a founding one is edited when its table changes); `ADD CONSTRAINT ... CHECK` is allowed, DBAL has no CHECK.
- **`declare(strict_types=1)` in every PHP file** (decided by the user 2026-12-22, all projects): the guard is phpcs, not a unit test. `composer qa` runs a second pass of the sniff `SlevomatCodingStandard.TypeHints.DeclareStrictTypes` over `app tests bin www config` with `--extensions=php,phtml` (the templates `*.phtml` and the folders the first pass does not read). The script without an extension (`bin/console`) is NOT seen by phpcs (a file without an extension is skipped even when named); it carries the declaration today, keep it.
- **The length of a text** is `addRule(Form::MaxLength, 'forms.error.maxLength', N)`, never `setMaxLength()` alone (only the attribute of the browser). `TextControlNeedsMaxLengthRule` is ON (test `Unit/PHPStan/TextControlNeedsMaxLengthRuleTest`): N is the length of the column, a `text` column takes `IconBootstrapForm::LONG_TEXT_MAX_LENGTH`.
- Line endings are LF (`.gitattributes`: `* text=auto eol=lf`).
- **JavaScript lint:** `docker compose exec bb-web npm run lint` (ESLint, `eslint.config.js`: `@nette/eslint-plugin`, 4 spaces as in web-project; no CI in this project).

## Mutation testing (Infection, 2026-12-22, taken over from web-project, the template)
`make infection [PART=app/Core] [THREADS=1]` mutates `app/` (`infection.json5`, without migrations / fixtures / PHPStan rules) and runs `Unit,Integration,Mutation,Regression`. The Makefile makes the coverage itself (pcov, the JIT off through `PHP_INI_SCAN_DIR` + `tests/infection-ini/jit-off.ini`: pcov + JIT print a warning to stderr and Infection stops the tests on the first line there) and `bin/infection-junit.php` repairs what Codeception writes (Infection reads the time of a test class from its FIRST test and looks for `Class::method` while Codeception writes `Class:method`; without it a mutant nobody noticed looked like a timeout). `make infection-diff BASE=<commit>` mutates only the changed lines and fails below 100 % MSI. A test of the JIT settings gets `#[Group('jit-settings')]` (skipped there). Spouští se jako ostatní cíle: `docker compose exec -T bb-web make infection PART=app/Model/Service/AttachmentService.php`. An escaped mutant: equivalent -> `infection.json5` with a comment; a defect -> fix the code; a weak assert -> tighten the test in place; nothing watches it -> a new test. `composer.lock` changed when `infection/*` was added (a few packages were raised by composer).

- **Vždy jedno vlákno** (`threads: 1`; `THREADS=2` a víc nepoužívat): sady sdílejí jednu databázi, souběžní mutanti se můžou „zabít“ navzájem
  a WSL už jednou spadl na paměť.
- **Smyčka přesměrování shodí test, nezavěsí běh** (web-project 632bd15): prohlížeč testovacího procesu (`NetteApplicationModule`) jinak
  přesměrování sleduje bez limitu, `Helper\AppSteps::_before()` nastaví `MAX_REDIRECTS`; sada s `NetteApplicationModule` proto zapíná
  `AppSteps` (`Integration/RedirectLoopFailsTheTestCest`).
- **Po částech** (složka nebo soubor v `PART`): jeden běh napřed měří pokrytí všemi čtyřmi sadami (kolem 7 minut). Během běhu neměnit
  soubory a nepouštět jiné sady.
- Příklad `#[DataProvider]` se zapíše do názvu testu v `junit.xml`: surové bajty (obrázek, `\x00`) předávat v base64, jinak běh skončí
  chybou `is not valid XML` (`Unit/InfectionJunitReportCest`).
- Ekvivalentní mutant: přednostně výjimka na konkrétní řádek (`ignoreSourceCodeByRegex`) nebo metodu, vždy s důvodem v komentáři. Výjimka
  `setSubject()` platí jen, dokud se `<title>` šablony mailu rovná překladu předmětu.
