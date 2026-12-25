<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\AutoLoginTokenService;
use App\Core\DefaultLanguageService;
use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserFormMapper;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\ActivationResult;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\ResendActivationRule;
use App\Model\Service\AccountUseService;
use App\Model\Service\CurrentPasswordCheckService;
use App\Model\Service\LastAdministratorService;
use App\Model\Service\LinkTokenService;
use App\Model\Service\RecordIdService;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Web\User\Registration\RegistrationValues;
use Contributte\Mailing\IMailBuilderFactory;
use Doctrine\DBAL\LockMode;
use Exception;
use Nette\Localization\Translator;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * class UserFacade
 *
 * @package App\Model\Facade
 */
class UserFacade
{
    public function __construct(
        private readonly AutoLoginTokenService $tokens,
        private readonly EntityManagerDecorator $em,
        private readonly UserFormMapper         $userFormMapper,
        private readonly Passwords              $passwords,
        private readonly IMailBuilderFactory    $mailBuilderFactory,
        private readonly Translator             $translator,
        private readonly DefaultLanguageService $defaultLanguageService,
        private readonly LastAdministratorService $administrators,
        private readonly ExpiryRule             $expiryRule,
        private readonly RecordIdService $recordIds,
        private readonly ClockInterface $clock,
        private readonly ResendActivationRule $resendActivationRule,
        private readonly AccountUseService $accountUse,
        private readonly LinkTokenService $linkTokens,
        private readonly CurrentPasswordCheckService $currentPasswords,
    )
    {
    }

    public function register(RegistrationValues $values) : void
    {
        $registerFunction = function () use ($values) : void {
            $activationKey = $this->linkTokens->generate();
            $userEntity = $this->registerInternal($values, $activationKey);

            $this->sendRegistrationMail($userEntity, $activationKey);
        };

        $this->em->wrapInTransaction($registerFunction);
    }

    /**
     * Nothing is changed when the account is the last active administrator and is to be deactivated: asked BEFORE the entity is touched,
     * here and not in each caller. (template: AdminUserUpdateFacade; to be split when `app/` converges)
     */
    public function update(string $uuid, EditUserValues $values) : AdminUserUpdateResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($uuid, $values) : AdminUserUpdateResult {
                    $userRepository = $this->em->getRepository(UserEntity::class);

                /**
                 * @var ?UserEntity $userEntity
                 */
                    $userEntity = $userRepository
                    ->findOneByUuid($uuid);

                    if ($userEntity === null) {
                        throw new Exception('User not found');
                    }

                // known BEFORE the mapper overwrites the e-mail: a changed e-mail is remembered in the e-mail history
                    if (!$values->isActive && $this->administrators->isLast($userEntity)) {
                        return AdminUserUpdateResult::LastAdministrator;
                    }

                    // read again under its lock: another request may have changed the account since it was loaded, and a value equal
                    // to the old snapshot would not be written. AFTER the lock of the role Admin (isLast()), the one order of the two.
                    // It is the lock of AutoLoginService::remember() too
                    $this->em->refresh($userEntity, LockMode::PESSIMISTIC_WRITE);

                    $emailChanged = $userEntity->email !== $values->email;

                    $wasActive = $userEntity->isActive;
                    $this->userFormMapper->apply($values, $userEntity);
                    $userEntity->forgetActivationDecidedByAdmin($wasActive);

                    if ($emailChanged) {
                        $userEmailEntity = new UserEmailEntity($this->clock->now());
                        $userEmailEntity->email = $values->email;
                        $userEmailEntity->user = $userEntity;

                        $userEntity->addUserEmailEntity($userEmailEntity);
                    }

                    if ($values->password !== '') {
                        // Reuse is already rejected earlier, by PasswordFormControl's own validation rule
                        // (setHistoryUser() + its 'admin-user-edit.form.password.alreadyUsed' rule) - the
                        // form would not have reached onSuccess otherwise.
                        $password = $this->passwords->hash($values->password);

                        $userPasswordEntity = new UserPasswordEntity($this->clock->now());
                        $userPasswordEntity->user = $userEntity;
                        $userPasswordEntity->password = $password;

                        $userEntity->password = $password;
                        $userEntity->addUserPasswordEntity($userPasswordEntity);

                        $this->tokens->revokeAll($userEntity);
                    }

                    if (!$values->isActive) {
                        // a deactivated user keeps nothing that logs him in (his session ends at the next request, AutoLoginService)
                        $this->tokens->revokeAll($userEntity);
                    }

                    $userEntity->updatedAt = $this->clock->now();

                    $this->em->persist($userEntity);
                    $this->em->flush();

                    return AdminUserUpdateResult::Saved;
                }
            );
    }

    /**
     * A new activation link for an account that still waits for its activation: a new key, valid for another day, the old one
     * stops working. Nothing happens for an unknown e-mail, an active account, or one without a waiting activation (an
     * administrator deactivated it - he must not be able to activate himself again).
     */
    public function resendActivation(string $email) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($email) : void {
                    $userEntity = $this->em->getRepository(UserEntity::class)->findOneByEmail($email);

                    // a used account is not waiting for its activation, whatever row is left with it
                    if ($userEntity === null || $this->accountUse->isUsed($userEntity)) {
                        return;
                    }

                    $activation = $this->resendActivationRule
                        ->activationToRenew(
                            $userEntity->isActive,
                            function () use ($userEntity) : ?UserActivationEntity {
                                return $this->em->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userEntity]);
                            },
                        );

                    if ($activation === null) {
                        return;
                    }

                    $activationKey = $this->linkTokens->generate();
                    $activation->activationKeyHash = $this->linkTokens->hash($activationKey);
                    $activation->validUntil = $this->clock->now()->modify('+1 day');
                    $activation->updatedAt = $this->clock->now();

                    // saved when the transaction ends (wrapInTransaction flushes); a mail that cannot be sent rolls it back
                    $this->sendRegistrationMail($userEntity, $activationKey);
                }
            );
    }

    public function activate(
        string $userId,
        #[SensitiveParameter] string $key,
        #[SensitiveParameter] string $password,
    ) : ActivationResult
    {
        // an id that no record can have is no link of ours (RecordIdService)
        $id = $this->recordIds->parse($userId);

        if ($id === null) {
            return ActivationResult::InvalidLink;
        }

        /** @var ?UserActivationEntity $activation */
        $activation = $this->em
            ->getRepository(UserActivationEntity::class)
            ->createQueryBuilder('_userActivation')
            ->where('_userActivation.activationKeyHash = :hash')
            ->setParameter(
                'hash',
                $this->linkTokens
                    ->hash($key),
            )
            ->andWhere('_userActivation.user = :user')
            ->setParameter('user', $id)
            ->getQuery()
            ->getOneOrNullResult();

        if ($activation === null || $this->expiryRule->isExpired($activation->validUntil, $this->clock->now())) {
            return ActivationResult::InvalidLink;
        }

        // the password of the registration: who only registered the address of somebody else does not get the account by their click
        $checked = $this->currentPasswords->check($activation->user, $password);

        if ($checked !== CurrentPasswordResult::Correct) {
            return $checked === CurrentPasswordResult::Blocked ? ActivationResult::Blocked : ActivationResult::WrongPassword;
        }

        $user = $activation->user;
        $user->isActive = true;
        $user->updatedAt = $this->clock->now();

        $this->em->remove($activation);
        $this->em->flush();

        return ActivationResult::Activated;
    }

    private function registerInternal(RegistrationValues $values, #[SensitiveParameter] string $activationKey) : UserEntity
    {
        $userEntity = new UserEntity($this->clock->now());
        $password = $this->passwords->hash($values->password);

        $userEntity->name = $values->name;
        $userEntity->surname = $values->surname;
        $userEntity->username = $values->username;
        $userEntity->email = $values->email;
        $userEntity->password = $password;
        $userEntity->isActive = false;
        // bb: users.language_id is NOT NULL, a new user gets the language of the parameter defaultLanguage
        $userEntity->language = $this->defaultLanguageService->get();

        $userPasswordEntity = new UserPasswordEntity($this->clock->now());
        $userPasswordEntity->user = $userEntity;
        $userPasswordEntity->password = $password;

        $userEntity->addUserPasswordEntity($userPasswordEntity);

        $userEmailEntity = new UserEmailEntity($this->clock->now());
        $userEmailEntity->email = $values->email;
        $userEmailEntity->user = $userEntity;

        $userEntity->addUserEmailEntity($userEmailEntity);

        $userActivationEntity = new UserActivationEntity($this->clock->now());
        $userActivationEntity->user = $userEntity;
        $userActivationEntity->activationKeyHash = $this->linkTokens->hash($activationKey);

        $userEntity->addUserActivationEntity($userActivationEntity);

        $this->em->persist($userEntity);
        $this->em->flush();

        return $userEntity;
    }

    private function sendRegistrationMail(UserEntity $userEntity, #[SensitiveParameter] string $activationKey) : void
    {
        $mail = $this->mailBuilderFactory->create();

        $subject = (string) $this->translator->translate('web-user-registration.mail.subject');

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject($subject);

        if ($this->translator instanceof LocaleAwareInterface) {
            $mail->setTemplateFile(__DIR__ . '/../../UI/Web/User/Registration/Mailing/registration.' . $this->translator->getLocale() . '.latte');
        } else {
            throw new Exception('Unknown translator without locale');
        }

        $mail->setParameters(
            [
                'userEntity' => $userEntity,
                'activationKey' => $activationKey,
            ]
        );

        $mail->send();

        $mailEntity = new MailEntity($this->clock->now());
        $mailEntity->emailTo = $userEntity->email;
        $mailEntity->subject = $subject;
        // the key of the link is the secret of the activation: the log of the mails (a table) must not keep a working one
        $mailEntity->body = str_replace($activationKey, '[token]', $mail->getMessage()->getHtmlBody());
        // sent above: without the time the queue would send it again
        $mailEntity->sentAt = $this->clock->now();

        $this->em->persist($mailEntity);
    }
}
