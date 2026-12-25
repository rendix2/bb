<?php declare(strict_types=1);

namespace App\Model\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\EmailChangeVerdict;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use Contributte\Mailing\IMailBuilderFactory;
use Doctrine\DBAL\LockMode;
use Exception;
use Nette\Localization\Translator;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Changing the e-mail of an account in two steps. request(): nothing is changed, the NEW address gets a link (the token is stored
 * only as its hash, valid 24 hours, one pending request per user) and the OLD address gets a warning. confirm(): the link of the new
 * address saves it, the old address is told. So the password reset of an account can never be redirected to a mailbox its owner does
 * not control, even by somebody who holds his session or his password.
 */
class UserEmailChangeService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IMailBuilderFactory    $mailBuilderFactory,
        private readonly Translator             $translator,
        private readonly ExpiryRule             $expiryRule,
        private readonly RecordIdService $recordIds,
        private readonly EmailChangeRule $emailRule,
        private readonly ClockInterface $clock,
    )
    {
    }

    /**
     * @throws Throwable the mail could not be sent (the request is removed again)
     */
    public function request(UserEntity $user, string $newEmail) : void
    {
        $newEmail = $this->emailRule->normalize($newEmail);

        $token = Random::generate(64, '0-9a-f');

        $request = new UserEmailChangeRequestEntity($this->clock->now());
        $request->user = $user;
        $request->newEmail = $newEmail;
        $request->tokenHash = hash('sha256', $token);

        // saved BEFORE the mails and under the lock of the user (as a change of the password takes it): either the change comes
        // later and ends this request, or it has happened and nothing is saved
        $this->em
            ->wrapInTransaction(
                function () use ($user, $request) : void {
                    $checkedWith = $user->password;
                    $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

                    if ($user->password !== $checkedWith) {
                        throw new EmailChangeException('The password changed while the request was being made.');
                    }

                    $this->em
                        ->createQueryBuilder()
                        ->delete(UserEmailChangeRequestEntity::class, '_request')
                        ->where('_request.user = :user')
                        ->setParameter('user', $user)
                        ->getQuery()
                        ->execute();

                    $this->em->persist($request);
                }
            );

        try {
            $this->send(
                $newEmail,
                $user,
                'confirm',
                [
                    'userEntity' => $user,
                    'token' => $token,
                    'newEmail' => $newEmail,
                ],
            );
            $this->send(
                $user->email,
                $user,
                'requested',
                [
                    'userEntity' => $user,
                    'newEmail' => $newEmail,
                ],
            );
        } catch (Throwable $exception) {
            $this->em->remove($request);
            $this->em->flush();

            throw $exception;
        }
    }

    /**
     * @throws EmailChangeException
     */
    public function confirm(string $userId, #[SensitiveParameter] string $token) : UserEntity
    {
        $id = $this->recordIds->parse($userId);

        /** @var ?UserEmailChangeRequestEntity $request */
        $request = $id !== null && $this->emailRule->tokenHasTheRightShape($token)
            ? $this->em
            ->getRepository(UserEmailChangeRequestEntity::class)
            ->createQueryBuilder('_userEmailChangeRequest')
            ->where('_userEmailChangeRequest.user = :user')
            ->setParameter('user', $id)
            ->andWhere('_userEmailChangeRequest.tokenHash = :tokenHash')
            ->setParameter('tokenHash', hash('sha256', $token))
            ->getQuery()
            ->getOneOrNullResult()
            : null;

        $expired = $request !== null && $this->expiryRule->isExpired($request->validUntil, $this->clock->now());
        $verdict = $this->emailRule
            ->verdict(
                $request !== null,
                $expired,
                function () use ($request) : bool {
                    return $request !== null && $this->isTakenByAnother($request->user, $request->newEmail);
                },
            );

        if ($request === null || $verdict !== EmailChangeVerdict::Confirmed) {
            if ($request !== null) {
                // an expired link and one for an address that is taken now are used up
                $this->em->remove($request);
                $this->em->flush();
            }

            throw new EmailChangeException((string) $verdict->reason());
        }

        $user = $request->user;
        $newEmail = $request->newEmail;

        $oldEmail = $user->email;

        $user->changeEmail($newEmail, $this->clock->now());
        $user->updatedAt = $this->clock->now();

        $this->em->remove($request);
        $this->em->flush();

        try {
            $this->send(
                $oldEmail,
                $user,
                'changed',
                [
                    'userEntity' => $user,
                    'newEmail' => $newEmail,
                ],
            );
        } catch (Throwable $exception) {
            // the e-mail IS changed, only the notice failed
            Debugger::log($exception, ILogger::EXCEPTION);
        }

        return $user;
    }

    private function isTakenByAnother(UserEntity $user, string $email) : bool
    {
        $count = (int) $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('COUNT(_user.id)')
            ->where('LOWER(_user.email) = :email')
            ->setParameter('email', $email)
            ->andWhere('_user.id <> :id')
            ->setParameter('id', $user->id)
            ->getQuery()
            ->getSingleScalarResult();

        $history = (int) $this->em
            ->getRepository(UserEmailEntity::class)
            ->createQueryBuilder('_email')
            ->select('COUNT(_email.id)')
            ->where('LOWER(_email.email) = :email')
            ->setParameter('email', $email)
            ->andWhere('_email.user <> :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();

        return $count + $history > 0;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function send(string $to, UserEntity $user, string $template, array $parameters) : void
    {
        if (!$this->translator instanceof LocaleAwareInterface) {
            throw new Exception('Unknown translator without locale');
        }

        $subject = (string) $this->translator->translate('web-user-changeEmail.mail.' . $template . '.subject');

        $mail = $this->mailBuilderFactory->create();
        $mail->addTo($to, $user->name . ' ' . $user->surname);
        $mail->setSubject($subject);
        $mail->setTemplateFile(__DIR__ . '/../../UI/Web/User/ChangeEmail/Mailing/' . $template . '.' . $this->translator->getLocale() . '.latte');
        $mail->setParameters($parameters);
        $mail->send();

        $body = $mail->getMessage()->getHtmlBody();
        $token = $parameters['token'] ?? null;

        $mailEntity = new MailEntity($this->clock->now());
        $mailEntity->emailTo = $to;
        $mailEntity->subject = $subject;
        // the token of the link is the secret of the request: the log of the mails (a table) must not keep a working one
        $mailEntity->body = is_string($token) ? str_replace($token, '[token]', $body) : $body;
        // sent above: without the time the queue would send it again
        $mailEntity->sentAt = $this->clock->now();

        $this->em->persist($mailEntity);
        $this->em->flush();
    }
}
