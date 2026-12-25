<?php declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Types\IpAddressType;
use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraintEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261119120700 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'create user_password_request_attempt table';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->createTable('public.user_password_request_attempt');

        $table->addColumn('id', Types::BIGINT)
            ->setAutoincrement(true)
            ->setComment('ID');

        $table->addColumn('type', Types::STRING)
            ->setLength(32)
            ->setComment('Form');

        $table->addColumn('email', Types::STRING)
            ->setLength(512)
            ->setComment('Email');

        $table->addColumn('ip_address', IpAddressType::NAME)
            ->setComment('IP Address');

        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE)
            ->setComment('Created at');

        $primaryKey = new PrimaryKeyConstraintEditor();
        $primaryKey->setIsClustered(false);
        $primaryKey->setColumnNames(new UnqualifiedName(Identifier::unquoted('id')));

        $table->addPrimaryKeyConstraint($primaryKey->create())
            ->setComment('Requests for a new password or a change of the e-mail')

            ->addIndex(['type', 'email', 'created_at'], 'K__User_password_request_attempt__Type_email_created_at')
            ->addIndex(['type', 'ip_address', 'created_at'], 'K__User_password_request_attempt__Type_ip_address_created_at');
    }

    public function down(Schema $schema) : void
    {
        $schema->dropTable('public.user_password_request_attempt');
    }
}
