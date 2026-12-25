<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Service\CurrentPasswordCheckService;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;
use Nette\Security\User;

/**
 * A form of the administration that changes the credentials of the signed in administrator asks for their current password
 * (decided by the user 2026-12-25): a session left open must not be enough to take the account over. For another account
 * nothing is added.
 *
 * bb: one form holds the whole account, so the field is not required by itself: confirms() is called only when the password or
 * the e-mail changes.
 */
class OwnPasswordConfirmation
{
    private const string CONTROL = 'currentPassword';

    public function __construct(
        private readonly User $signedInUser,
        private readonly CurrentPasswordCheckService $currentPasswords,
    )
    {
    }

    public function addTo(Form $form, UserEntity $edited) : void
    {
        if (!$this->isOwn($edited)) {
            return;
        }

        $form->addPassword(self::CONTROL, 'admin-user-edit.form.currentPassword.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-unlock-alt')
            // not a value of the change: it is read by confirms()
            ->setOmitted();
    }

    /**
     * Whether the change may go on; when not, the reason is on the control.
     */
    public function confirms(Form $form, UserEntity $edited) : bool
    {
        if (!$this->isOwn($edited)) {
            return true;
        }

        $control = $form->getComponent(self::CONTROL);
        assert($control instanceof TextInput);
        $password = $control->getValue();
        assert(is_string($password));
        $result = $this->currentPasswords->check($edited, $password);

        if ($result === CurrentPasswordResult::Correct) {
            return true;
        }

        $control->addError(
            $result === CurrentPasswordResult::Blocked
                ? 'admin-user-edit.form.currentPassword.blocked'
                : 'admin-user-edit.form.currentPassword.notMatch',
        );

        return false;
    }

    public function isOwn(UserEntity $edited) : bool
    {
        // bb: the id of the identity, there is no SignedInUser service
        $id = $this->signedInUser->getId();

        return $id !== null && (int) $id === $edited->id;
    }
}
