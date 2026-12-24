<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\BanEntity;
use App\Model\Entity\BanReasonEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BanProblem;
use App\Model\Enum\BanScope;
use App\Model\Rule\BanInputRule;
use App\Model\Rule\LastAdministratorRule;
use DateTimeImmutable;
use Nette\Utils\Strings;
use Psr\Clock\ClockInterface;

/**
 * The administration of bans and of their predefined reasons (slice 7c1). A ban has a target (a user, an e-mail, an IP
 * address, any of them together), a scope, a reason and an optional end in the future; an admin cannot be banned.
 */
class BanAdminService
{
    public const string ERROR_TARGET = 'admin-ban.error.target';
    public const string ERROR_UNKNOWN_USER = 'admin-ban.error.unknownUser';
    public const string ERROR_ADMIN = 'admin-ban.error.admin';
    public const string ERROR_EMAIL = 'admin-ban.error.email';
    public const string ERROR_IP = 'admin-ban.error.ip';
    public const string ERROR_REASON = 'admin-ban.error.reason';
    public const string ERROR_EXPIRES = 'admin-ban.error.expires';

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly BanService $banService,
        private readonly BanInputRule $banInputRule,
        private readonly ClockInterface $clock,
        private readonly LastAdministratorRule $lastAdministratorRule,
    )
    {
    }

    public function saveBan(
        ?BanEntity $ban,
        ?string $username,
        ?string $email,
        ?string $ipAddress,
        BanScope $scope,
        string $reason,
        ?DateTimeImmutable $expiresAt,
        UserEntity $admin,
    ) : BanEntity
    {
        $username = $this->optional($username);
        $email = $this->optional($email);
        $ipAddress = $this->optional($ipAddress);
        $reason = Strings::trim($reason);

        if (!$this->banInputRule->hasTarget($username, $email, $ipAddress)) {
            throw new AdminException(self::ERROR_TARGET);
        }

        $user = null;

        if ($username !== null) {
            $user = $this->em
                ->getRepository(UserEntity::class)
                ->findOneByUsername($username)
                ?? throw new AdminException(self::ERROR_UNKNOWN_USER, ['username' => $username]);

            if ($this->lastAdministratorRule->isAdministrator($user->roles->map(static fn (RoleEntity $role) : string => $role->name))) {
                throw new AdminException(self::ERROR_ADMIN);
            }
        }

        $problem = $this->banInputRule->problemOf($email, $ipAddress, $reason, $expiresAt, $this->clock->now());

        if ($problem !== null) {
            throw new AdminException(
                match ($problem) {
                    BanProblem::Email => self::ERROR_EMAIL,
                    BanProblem::IpAddress => self::ERROR_IP,
                    BanProblem::Reason => self::ERROR_REASON,
                    BanProblem::Expiry => self::ERROR_EXPIRES,
                }
            );
        }

        if ($ban === null) {
            $ban = new BanEntity($this->clock->now());
            $ban->createdBy = $admin;
            $this->em->persist($ban);
        } else {
            $ban->updatedAt = $this->clock->now();
        }

        $ban->user = $user;
        $ban->email = $email !== null ? Strings::lower($email) : null;
        $ban->ipAddress = $ipAddress;
        $ban->scope = $scope;
        $ban->reason = $reason;
        $ban->expiresAt = $expiresAt;
        $this->em->flush();
        $this->banService->forget();

        return $ban;
    }

    public function deleteBan(BanEntity $ban) : void
    {
        $this->em->remove($ban);
        $this->em->flush();
        $this->banService->forget();
    }

    public function saveReason(?BanReasonEntity $reason, string $text, int $sortOrder) : BanReasonEntity
    {
        $text = Strings::trim($text);

        if ($text === '') {
            throw new AdminException(self::ERROR_REASON);
        }

        if ($reason === null) {
            $reason = new BanReasonEntity($this->clock->now());
            $this->em->persist($reason);
        } else {
            $reason->updatedAt = $this->clock->now();
        }

        $reason->text = $text;
        $reason->sortOrder = $sortOrder;
        $this->em->flush();

        return $reason;
    }

    /**
     * The bans keep their own copy of the text, deleting a reason changes none.
     */
    public function deleteReason(BanReasonEntity $reason) : void
    {
        $this->em->remove($reason);
        $this->em->flush();
    }

    /**
     * @return array<string, string> text => text (the select of the form of a ban fills the reason)
     */
    public function reasonChoices() : array
    {
        $choices = [];

        foreach ($this->em
            ->getRepository(BanReasonEntity::class)
            ->createQueryBuilder('_banReason')
            ->orderBy('_banReason.sortOrder', 'ASC')
            ->addOrderBy('_banReason.id', 'ASC')
            ->getQuery()
            ->getResult() as $reason) {
            $choices[$reason->text] = $reason->text;
        }

        return $choices;
    }

    private function optional(?string $value) : ?string
    {
        $value = $value !== null ? Strings::trim($value) : '';

        return $value !== '' ? $value : null;
    }
}
