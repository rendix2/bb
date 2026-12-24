<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Database\Types\IpAddressType;
use App\Model\Enum\ReportStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Ramsey\Uuid\Doctrine\UuidType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

#[Entity()]
#[Table(name: 'report', options: ['comment' => 'Post reports'])]
// one report per user and post
#[UniqueConstraint(name: 'UK__Report__User_id_post_id', columns: ['user_id', 'post_id'])]
class ReportEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: UuidType::NAME, unique: true, options: ['comment' => 'UUID'])]
    public UuidInterface $uuid;

    #[ManyToOne(targetEntity: TopicEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE', options: ['comment' => 'Topic ID'])]
    public TopicEntity $topic;

    #[ManyToOne(targetEntity: PostEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE', options: ['comment' => 'Post ID'])]
    public PostEntity $post;

    #[ManyToOne(targetEntity: UserEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE', options: ['comment' => 'User ID'])]
    public UserEntity $user;

    #[Column(type: IpAddressType::NAME, options: ['comment' => 'IP Address'])]
    public string $ipAddress;

    #[Column(type: Types::TEXT, nullable: false, options: ['comment' => 'Report text'])]
    public string $reportText;

    #[Column(type: Types::STRING, length: 16, nullable: false, enumType: ReportStatus::class, options: ['comment' => 'Status (ReportStatus)'])]
    public ReportStatus $status;

    /** the moderator who handled the report; the report stays when his account is deleted */
    #[ManyToOne(targetEntity: UserEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: true, onDelete: 'SET NULL', options: ['comment' => 'Handled by (user ID)'])]
    public ?UserEntity $handledBy;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Handled at'])]
    public ?DateTimeImmutable $handledAt;

    #[Column(type: Types::TEXT, nullable: true, options: ['comment' => 'Note of the moderator (only for moderators)'])]
    public ?string $moderatorNote;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->uuid = Uuid::uuid4();
        $this->status = ReportStatus::Open;

        $this->handledBy = null;
        $this->handledAt = null;
        $this->moderatorNote = null;

        $this->createdAt = $now;
        $this->updatedAt = null;
    }
}
