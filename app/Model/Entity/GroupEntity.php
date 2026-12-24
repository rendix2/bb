<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Model\Repository\GroupRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use Ramsey\Uuid\Doctrine\UuidType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

#[Entity(repositoryClass: GroupRepository::class)]
// plural like users: `group` is an SQL keyword (INSERT INTO group ... was a syntax error)
#[Table(name: 'groups', options: ['comment' => 'Groups'])]
class GroupEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: UuidType::NAME, unique: true, options: ['comment' => 'UUID'])]
    public UuidInterface $uuid;

    /** unique regardless of the case: the index UK__Groups__Lower_name on lower(name) (postUp() of the migration) */
    #[Column(type: Types::STRING, length: 512, nullable: false, options: ['comment' => 'Name'])]
    public string $name;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->uuid = Uuid::uuid4();

        $this->createdAt = $now;
        $this->updatedAt = null;
    }
}
