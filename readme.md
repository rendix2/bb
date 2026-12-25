Nette Sandbox
=============

This is a simple pre-packaged and pre-configured application using the [Nette](https://nette.org)
that you can use as the starting point for your new applications.

[Nette](https://nette.org) is a popular tool for PHP web development.
It is designed to be the most usable and friendliest as possible. It focuses
on security and performance and is definitely one of the safest PHP frameworks.


Installation
------------

The best way to install Web Project is using Composer. If you don't have Composer yet,
download it following [the instructions](https://doc.nette.org/composer). Then use command:

	composer create-project nette/sandbox path/to/install
	cd path/to/install


Make directories `temp/` and `log/` writable.


Web Server Setup
----------------

The simplest way to get started is to start the built-in PHP server in the root directory of your project:

	php -S localhost:8000 -t www

Then visit `http://localhost:8000` in your browser to see the welcome page.

For Apache or Nginx, setup a virtual host to point to the `www/` directory of the project and you
should be ready to go.

It is CRITICAL that whole `app/`, `log/` and `temp/` directories are not accessible directly
via a web browser. See [security warning](https://nette.org/security-warning).


Requirements
------------

PHP 5.6 or higher.


License
-------
- Nette: New BSD License or GPL 2.0 or 3.0


Address of the application
--------------------------

The links in the e-mails are built from `env.url` of the configuration, never from the address of the request (its `Host`
header is the sender's to choose). **The application does not start without it.**

- development: `config/env/dev.neon` (`http://localhost:9380`),
- production: `config/env/prod.neon`, e.g. `url: 'https://example.com'` (with the scheme; a path below the domain is allowed).


Production configuration
------------------------

`config/env/prod.neon` is not in git. Copy `config/env/prod.neon.dist` to it and fill in the real values
(`env.url`, database, mail). It is loaded when the debug mode is off (without `NETTE_DEBUG=1`).

A new image starts with an empty `temp/`. A deployment that keeps `temp/` between two versions (a volume, `git pull` on a server)
empties `temp/web/cache` and `temp/console/cache` first: stale Doctrine metadata still names classes that are gone.
