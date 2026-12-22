<?php declare(strict_types=1);

namespace App\UI\Admin\Accessory;

use App\Forms\IconBootstrapForm;
use App\Model\Entity\GroupEntity;
use App\Model\Service\AdminException;
use App\Model\Service\ForumAccessAdminService;
use Contributte\FormsBootstrap\BootstrapForm;
use Nette\Application\UI\Form;
use Nette\Localization\Translator;

/**
 * The form of the name of a group for Admin:Group:Create and Admin:Group:Edit.
 */
class GroupFormFactory
{
    public function __construct(
        private readonly ForumAccessAdminService $access,
        private readonly Translator $translator,
    )
    {
    }

    /**
     * @param callable(GroupEntity) : void $onSaved
     */
    public function create(?GroupEntity $group, callable $onSaved) : BootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addText('name', 'admin-access.groupName')
            ->setRequired('admin-access.error.groupName')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 255)
            ->setDefaultValue($group?->name);
        $form->addSubmit('send', 'admin-forum.save');

        $form->onSuccess[] = function (Form $form) use ($group, $onSaved) : void {
            try {
                $saved = $this->access->saveGroup($group, (string) $form->getValues('array')['name']);
            } catch (AdminException $exception) {
                $form->addError($this->translator->translate($exception->getMessage(), $exception->parameters), false);

                return;
            }

            $onSaved($saved);
        };

        return $form;
    }
}
