<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Request;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Service\UserPasswordRequestAttemptCheckService;
use Contributte\Mailing\IMailBuilderFactory;
use Doctrine\DBAL\Exception as DbalException;
use Exception;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use stdClass;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

class RequestPresenter extends Presenter
{
    public function __construct(
        private readonly EntityManagerDecorator                 $em,
        private readonly Translator                             $translator,
        private readonly IMailBuilderFactory                    $mailBuilderFactory,
        private readonly UserPasswordRequestAttemptCheckService $attemptCheckService,
        private readonly ClockInterface $clock,
    )
    {
        parent::__construct();
    }

    public function createComponentRequestForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addEmail('email', 'admin-user-edit.form.email.label')
            ->setRequired('admin-user-edit.form.email.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-at');

        $form->addSubmit('request', 'web-user-forgetPassword-request.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-paper-plane');

        $form->onSuccess[] = $this->requestFormSuccess(...);

        return $form;
    }

    /**
     * Odpověď (i časování, nakolik to jde) je ZÁMĚRNĚ stejná bez ohledu na to, jestli daný e-mail
     * v databázi existuje - jinak by šlo formulář zneužít k enumeraci registrovaných e-mailů
     * (zkoušet adresy a podle chybové/úspěšné odpovědi poznat, kdo má účet). Nikdy sem proto
     * nepřidávej `$this->error(...)`/jinou odlišitelnou odpověď pro "e-mail nenalezen".
     */
    public function requestFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreatePasswordRequestValues::class);
        $ip = $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
        $succeeded = true;

        if (!$this->attemptCheckService
            ->isIpBlocked(FormAttemptType::PasswordRequest, $ip) && !$this->attemptCheckService
            ->isEmailBlocked(
                FormAttemptType::PasswordRequest,
                $values->email
            )) {
            $this->attemptCheckService->logAttempt(FormAttemptType::PasswordRequest, $values->email, $ip);

            $userEntity = $this->em
                ->getRepository(UserEntity::class)
                ->findOneByEmail($values->email);

            if ($userEntity !== null) {
                $succeeded = $this->createAndSendPasswordRequest($userEntity);
            }
        }

        // Stejná hláška vždy - ať byl e-mail nalezen, neznámý, nebo je žadatel dočasně
        // zablokovaný kvůli příliš mnoha požadavkům (viz komentář výše) - ALE jen když
        // nepředchází skutečná provozní chyba (ta už svou vlastní hlášku ukázala a další
        // "úspěšná" hláška vedle ní by byla matoucí, ne bezpečnostně nutná - provozní chyba
        // sama o sobě nic o existenci účtu neprozrazuje).
        if ($succeeded) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'info';
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.success');

            $this->flashMessage($flash);
        }

        $this->redrawControl('flashes');
    }

    private function createAndSendPasswordRequest(UserEntity $userEntity) : bool
    {
        $oldRequests = $this->em
            ->getRepository(UserPasswordRequestEntity::class)
            ->findBy(
                [
                    'user' => $userEntity,
                ]
            );

        foreach ($oldRequests as $oldRequest) {
            $this->em->remove($oldRequest);
        }

        $this->em->flush();

        $userPasswordRequestEntity = new UserPasswordRequestEntity($this->clock->now());
        $userPasswordRequestEntity->user = $userEntity;
        $userPasswordRequestEntity->forgetKey = Random::generate(256);

        $userEntity->addUserPasswordRequestEntity($userPasswordRequestEntity);

        try {
            $this->em->persist($userEntity);
            $this->em->flush();
        } catch (DbalException $exception) {
            // Nikdy neposílat e-mail s odkazem na žádost, která se ve skutečnosti neuložila -
            // odkaz by byl po kliknutí vždy "neplatný". Chyba samotná je jen provozní (neprozrazuje
            // nic o existenci účtu), takže se dá klidně přeložená a jasně ukázat.
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return false;
        }

        $mail = $this->mailBuilderFactory->create();

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject((string) $this->translator->translate('web-user-forgetPassword-request.subject'));

        if ($this->translator instanceof LocaleAwareInterface) {
            $mail->setTemplateFile(__DIR__ . '/Mailing/request.' . $this->translator->getLocale() . '.latte');
        } else {
            throw new Exception('Unknown translator without locale');
        }

        $mail->setParameters(
            [
                'userEntity' => $userEntity,
            ]
        );

        try {
            $mail->send();
        } catch (Throwable $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return false;
        }

        $mailEntity = new MailEntity($this->clock->now());
        $mailEntity->emailTo = $userEntity->email;
        // the key of the link is the secret of the request: the log of the mails (a table) must not keep a working one
        $mailEntity->body = str_replace($userPasswordRequestEntity->forgetKey, '[token]', $mail->getMessage()->getHtmlBody());
        // sent above: without the time the queue would send it again
        $mailEntity->sentAt = $this->clock->now();
        $mailEntity->subject = (string) $this->translator->translate('web-user-forgetPassword-request.subject');

        try {
            $this->em->persist($mailEntity);
            $this->em->flush();
        } catch (Throwable $exception) {
            // E-mail se v tuhle chvíli už odeslal - selhalo jen uložení do auditního logu mailů,
            // to uživateli do flash zprávy hlásit nemá smysl (nic z jeho pohledu nezhavarovalo).
            Debugger::log($exception, ILogger::EXCEPTION);
        }

        return true;
    }
}
