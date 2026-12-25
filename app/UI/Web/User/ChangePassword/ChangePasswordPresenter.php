<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangePassword;

use App\Core\AutoLoginService;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Rule\PasswordHashRule;
use App\Model\Service\CurrentPasswordCheckService;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\LockMode;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;
use stdClass;
use Tracy\Debugger;
use Tracy\ILogger;

class ChangePasswordPresenter extends Presenter
{
    public function __construct(
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly Passwords                  $passwords,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly PasswordHashRule $passwordHashRule,
        private readonly AutoLoginService $autoLoginService,
        private readonly ClockInterface $clock,
    )
    {
        parent::__construct();
    }

    public function actionDefault() : void
    {
        if (!$this->getUser()->isLoggedIn()) {
            $this->error('user not logged in', IResponse::S403_Forbidden);
        }
    }

    public function renderDefault() : void
    {
        $this->getTemplate()->userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getUser()->getId(),
                ]
            );
    }

    public function createComponentChangePasswordForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        // the current password is only compared: the rules of a NEW password (length, characters, breaches) do not apply to it
        $form->addPassword('currentPassword', 'web-user-changePassword.form.currentPassword.label')
            ->setRequired('admin-user-edit.form.password.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $passwordControl = $this->passwordFormControlFactory->create((string) $this->translator->translate('web-user-changePassword.form.newPassword.label'));
        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(
                Form::MinLength,
                (string) $this->translator
                    ->translate('admin-user-edit.form.password2.ruleMinLength', ['minChars' => 8]),
                8,
            )

            ->addConditionOn($passwordControl, Form::Filled, true)
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        $form->addSubmit('send', 'web-user-changePassword.form.submit.name')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-key');

        $form->onValidate[] = $this->changePasswordFormOnValidate(...);
        $form->onSuccess[] = $this->changePasswordFormSuccess(...);

        return $form;
    }

    public function changePasswordFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangePasswordValues::class);

        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getUser()->getId(),
                ]
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current === CurrentPasswordResult::Correct) {
            $hashes = $userEntity->passwords->map(static fn (UserPasswordEntity $item) : string => $item->password);

            if ($this->passwordHashRule->matchesAny($values->password, $hashes)) {
                $form->addError(
                    $this->translator->translate('admin-user-edit.form.password.alreadyUsed')
                );
                $this->redrawControl('changePasswordFormWrapper');
                $this->redrawControl('changePasswordForm');
                $this->redrawControl('flashes');
            }
        } else {
            $form->addError(
                $this->translator
                    ->translate(
                        $current === CurrentPasswordResult::Blocked
                            ? 'web-user-changePassword.form.currentPassword.blocked'
                            : 'web-user-changePassword.form.currentPassword.notMatch'
                    ),
            );
        }
    }

    public function changePasswordFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangePasswordValues::class);

        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getUser()->getId(),
                ]
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

        // before the change deletes the tokens
        $remembered = $this->autoLoginService->remembered($this);

        $password = $this->passwords->hash($values->password);

        $userEntity->password = $password;
        $userEntity->updatedAt = $this->clock->now();

        $userPasswordEntity = new UserPasswordEntity($this->clock->now());
        $userPasswordEntity->user = $userEntity;
        $userPasswordEntity->password = $password;

        $userEntity->addUserPasswordEntity($userPasswordEntity);

        try {
            $this->em
                ->wrapInTransaction(
                    function () use ($userEntity) : void {
                        // the same lock as of AutoLoginService::remember(): a sign in either has its token made before this and it
                        // is deleted here, or it waits and finds the new password
                        $this->em->lock($userEntity, LockMode::PESSIMISTIC_WRITE);

                        foreach ($this->em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $userEntity]) as $autoLogin) {
                            $this->em->remove($autoLogin);
                        }

                        $this->em->persist($userEntity);
                    }
                );
            // this device stays signed in, every other session ends at its next request
            $this->autoLoginService->keepSignedIn($this, $userEntity, $remembered);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'success';
            $flash->message = $this->translator->translate('web-user-changePassword.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('changePasswordFormWrapper');
            $this->redrawControl('changePasswordForm');
        } catch (DbalException $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = 'danger';
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }
}
