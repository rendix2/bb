<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Model\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToMany;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;
use Ramsey\Uuid\Doctrine\UuidType;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use SensitiveParameter;

/**
 * class UserEntity
 *
 * @package App\Model\Entity
 */
#[Entity(repositoryClass: UserRepository::class)]
#[Table(name: 'users', options: ['comment' => 'Users'])]
class UserEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, unique: true, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: UuidType::NAME, unique: true, options: ['comment' => 'UUID'])]
    public UuidInterface $uuid;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Name'])]
    public string $name;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Surname'])]
    public string $surname;

    /** unique regardless of the case: the index UK__Users__Lower_username on lower(username) (postUp() of the migration) */
    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Username'])]
    public string $username;

    /** unique regardless of the case: the index UK__Users__Lower_email on lower(email) (postUp() of the migration) */
    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Email'])]
    public string $email;

    #[Column(type: Types::STRING, length: 1024, options: ['comment' => 'Password'])]
    public string $password;

    #[Column(type: Types::BOOLEAN, options: ['comment' => 'Is active?'])]
    public bool $isActive;

    #[Column(type: Types::STRING, length: 255, nullable: true, options: ['comment' => 'Avatar: the image id of contributte/imagist (avatars/<name>.webp)'])]
    public ?string $avatar;

    #[Column(type: Types::TEXT, nullable: true, options: ['comment' => 'Signature'])]
    public ?string $signature;

    /** a special rank given by the admin; without it the rank follows the post count (RankEntity::$minPosts) */
    #[ManyToOne(targetEntity: RankEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: true, onDelete: 'SET NULL', options: ['comment' => 'Special rank ID'])]
    public ?RankEntity $rank;

    #[ManyToOne(targetEntity: LanguageEntity::class, cascade: ['persist'])]
    #[JoinColumn(nullable: false, options: ['comment' => 'Language ID'])]
    public LanguageEntity $language;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    /** @var Collection<int, UserPasswordEntity> $passwords */
    #[OneToMany(targetEntity: UserPasswordEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    #[OrderBy(['id' => 'ASC'])]
    public Collection $passwords;

    /** @var Collection<int, UserPasswordRequestEntity> $passwordRequests */
    #[OneToMany(targetEntity: UserPasswordRequestEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $passwordRequests;

    /** @var Collection<int, UserActivationEntity> $activationKeys */
    #[OneToMany(targetEntity: UserActivationEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $activationKeys;

    /** @var Collection<int, UserAutoLoginEntity> $autoLogins */
    #[OneToMany(targetEntity: UserAutoLoginEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $autoLogins;

    /** @var Collection<int, UserEmailEntity> $emails */
    #[OneToMany(targetEntity: UserEmailEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    #[OrderBy(['id' => 'ASC'])]
    public Collection $emails;

    /**
     * no cascade 'remove': it would delete the roles themselves, not the join rows (see RoleEntity::$users)
     *
     * @var Collection<int, RoleEntity> $roles
     */
    #[ManyToMany(targetEntity: RoleEntity::class, mappedBy: 'users', cascade: ['persist'])]
    public Collection $roles;

    /** @var Collection<int, SessionEntity> $sessions */
    #[OneToMany(targetEntity: SessionEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $sessions;

    /** @var Collection<int, TopicEntity> $topics */
    #[OneToMany(targetEntity: TopicEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $topics;

    /** @var Collection<int, PostEntity> $posts */
    #[OneToMany(targetEntity: PostEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $posts;

    /** @var Collection<int, PollEntity> $polls */
    #[OneToMany(targetEntity: PollEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $polls;

    /** @var Collection<int, PollAnswerEntity> $pollAnswers */
    #[OneToMany(targetEntity: PollAnswerEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $pollAnswers;

    /** @var Collection<int, PollVoteEntity> $pollVotes */
    #[OneToMany(targetEntity: PollVoteEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $pollVotes;

    /** @var Collection<int, TopicWatchEntity> $watches */
    #[OneToMany(targetEntity: TopicWatchEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $watches;

    /** @var Collection<int, FileEntity> $files */
    #[OneToMany(targetEntity: FileEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $files;

    /** @var Collection<int, ThankEntity> $thanks */
    #[OneToMany(targetEntity: ThankEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $thanks;

    /** @var Collection<int, UserModeratorEntity> $moderatorUsers */
    #[OneToMany(targetEntity: UserModeratorEntity::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    public Collection $moderatorUsers;

    public function __construct(DateTimeImmutable $now)
    {
        $this->avatar = null;

        $this->uuid = Uuid::uuid4();
        $this->signature = null;
        $this->rank = null;

        $this->passwords = new ArrayCollection();
        $this->roles = new ArrayCollection();
        $this->activationKeys = new ArrayCollection();
        $this->autoLogins = new ArrayCollection();
        $this->emails = new ArrayCollection();
        $this->passwordRequests = new ArrayCollection();
        $this->sessions = new ArrayCollection();
        $this->thanks = new ArrayCollection();
        $this->moderatorUsers = new ArrayCollection();

        $this->topics = new ArrayCollection();
        $this->posts = new ArrayCollection();
        $this->polls = new ArrayCollection();
        $this->pollAnswers = new ArrayCollection();
        $this->pollVotes = new ArrayCollection();
        $this->watches = new ArrayCollection();
        $this->files = new ArrayCollection();

        $this->createdAt = $now;
        $this->updatedAt = null;
    }

    public function addRoleEntity(RoleEntity $roleEntity) : void
    {
        $this->roles->add($roleEntity);
        $roleEntity->users->add($this);
    }

    public function removeRoleEntity(RoleEntity $roleEntity) : void
    {
        $this->roles->removeElement($roleEntity);
        $roleEntity->users->removeElement($this);
    }

    public function addUserPasswordEntity(UserPasswordEntity $userPasswordEntity) : void
    {
        $this->passwords->add($userPasswordEntity);
    }

    public function addUserPasswordRequestEntity(UserPasswordRequestEntity $userPasswordRequestEntity) : void
    {
        $this->passwordRequests->add($userPasswordRequestEntity);
    }

    public function addUserActivationEntity(UserActivationEntity $userActivationEntity) : void
    {
        $this->activationKeys->add($userActivationEntity);
    }

    /**
     * Call after an administrator saved the account: one he activated, or deactivated, has no waiting activation any more
     * (neither the old link nor a new one may activate it again). A registration he left inactive keeps it.
     */
    public function forgetActivationDecidedByAdmin(bool $wasActive) : void
    {
        if ($wasActive || $this->isActive) {
            $this->activationKeys->clear();
        }
    }

    public function addAutoLoginEntity(UserAutoLoginEntity $autoLoginEntity) : void
    {
        $this->autoLogins->add($autoLoginEntity);
    }

    public function addUserEmailEntity(UserEmailEntity $userEmailEntity) : void
    {
        $this->emails->add($userEmailEntity);
    }

    public function changePassword(#[SensitiveParameter] string $password, DateTimeImmutable $now) : void
    {
        $this->password = $password;

        $userPassword = new UserPasswordEntity($now);
        $userPassword->user = $this;
        $userPassword->password = $password;

        $this->addUserPasswordEntity($userPassword);
    }

    public function changeEmail(string $email, DateTimeImmutable $now) : void
    {
        $this->email = $email;

        $userEmail = new UserEmailEntity($now);
        $userEmail->user = $this;
        $userEmail->email = $email;

        $this->addUserEmailEntity($userEmail);
    }
}
