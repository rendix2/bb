<?php declare(strict_types=1);

namespace App\Forms;

use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Service\PrivateMessageService;
use Contributte\FormsBootstrap\BootstrapForm;

/**
 * BootstrapForm whose controls can show an icon in front of them (a Bootstrap 5 input group), see IconBootstrapRenderer::ICON.
 *
 * The length of a text is limited by the rule of Nette, `->addRule(Form::MaxLength, 'forms.error.maxLength', 512)`: it sets the `maxlength`
 * attribute for the browser AND checks the length on the server, so a text longer than the column is a message under the field, not a
 * database error (Regression/Form/LongTextIsRefusedByTheFormCest). `setMaxLength()` alone is only the attribute (nette/forms 3.3).
 */
class IconBootstrapForm extends BootstrapForm
{
    /**
     * The longest text of a column of the type `text`: PostgreSQL does not limit it (up to 1 GB), this only keeps a request of a sensible
     * size (the same number as family-tree). Where a setting limits the text further (posts.maxLength), the service checks that.
     */
    public const int LONG_TEXT_MAX_LENGTH = 1000000;

    /**
     * A list of usernames separated by commas: PrivateMessageService::MAX_PARTICIPANTS times a username (512) with ", ".
     */
    public const int USERNAME_LIST_MAX_LENGTH = PrivateMessageService::MAX_PARTICIPANTS * 514;

    public function __construct()
    {
        parent::__construct();

        $this->setRenderer(new IconBootstrapRenderer());
    }
}
