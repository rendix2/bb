<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraintEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20241027230245 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'create role table';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->createTable('public.role');

        $table->addColumn('id', Types::BIGINT)
            ->setAutoincrement(true)
            ->setComment('ID');

        $table->addColumn('name', Types::STRING)
            ->setLength(512)
            ->setComment('Name');

        $table->addColumn('description', Types::TEXT)
            ->setComment('Name');

        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE)
            ->setComment('Created at');

        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE)
            ->setNotnull(false)
            ->setComment('Updated at');

        $primaryKey = new PrimaryKeyConstraintEditor();
        $primaryKey->setIsClustered(false);
        $primaryKey->setColumnNames(new UnqualifiedName(Identifier::unquoted('id')));

        $table->addPrimaryKeyConstraint($primaryKey->create())
            ->setComment('Roles');
    }

    public function postUp(Schema $schema) : void
    {
        // the name of a role is unique regardless of the case (as of a group): a unique expression index, DBAL cannot express it
        $this->connection->executeStatement('CREATE UNIQUE INDEX UK__Role__Lower_name ON public.role (lower(name))');
    }

    public function down(Schema $schema) : void
    {
        $schema->dropTable('public.role');
    }
}
