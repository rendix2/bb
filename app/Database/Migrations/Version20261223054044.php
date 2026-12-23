<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Accent-insensitive grid filters: the CONTAINS_TEXT() DQL function (App\Database\Functions\ContainsText) uses unaccent().
 * The extension is "trusted" since PostgreSQL 13, so the database owner can create it.
 *
 * Raw SQL on purpose (the exception to the rule "migrations use the Schema API"): an extension is not a table, column or
 * index, DBAL has no API for it.
 */
final class Version20261223054044 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'enable the PostgreSQL unaccent extension (accent-insensitive grid filters)';
    }

    public function up(Schema $schema) : void
    {
        // an extension: DBAL has no API for it
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
    }

    public function down(Schema $schema) : void
    {
        // an extension: DBAL has no API for it
        $this->addSql('DROP EXTENSION IF EXISTS unaccent');
    }
}
