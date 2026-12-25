<?php declare(strict_types=1);

namespace App\DI;

use App\ConsoleModule\Commands\CleanupCommand;
use App\ConsoleModule\Commands\CreateAdminCommand;
use App\ConsoleModule\Commands\CreateDatabaseCommand;
use App\ConsoleModule\Commands\InfoCommand;
use App\Core\IdentityFactory;
use App\Core\SessionIdentityService;
use App\Database\AttemptLock;
use App\Model\Rule\AccountDeletionRule;
use App\Model\Rule\AttachmentRule;
use App\Model\Rule\AttemptLimitRule;
use App\Model\Rule\AutoLoginRule;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\BanInputRule;
use App\Model\Rule\CurrentPasswordRule;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\FloodRule;
use App\Model\Rule\ForumGrantRule;
use App\Model\Rule\ForumReadableRule;
use App\Model\Rule\ForumRoleRule;
use App\Model\Rule\ForumStructureRule;
use App\Model\Rule\ForumTreeRule;
use App\Model\Rule\GeoIpRule;
use App\Model\Rule\GridRowAccessRule;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\LanguageRemovalRule;
use App\Model\Rule\LastAdministratorRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\LoginAttemptRule;
use App\Model\Rule\LoginRule;
use App\Model\Rule\MessageTextRule;
use App\Model\Rule\NameRule;
use App\Model\Rule\OwnAccountRule;
use App\Model\Rule\PasswordHashRule;
use App\Model\Rule\PollInputRule;
use App\Model\Rule\PollRule;
use App\Model\Rule\PrivateMessageRule;
use App\Model\Rule\ProtectedRoleRule;
use App\Model\Rule\ReportHandlingRule;
use App\Model\Rule\ResendActivationRule;
use App\Model\Rule\RetentionRule;
use App\Model\Rule\RowIdRule;
use App\Model\Rule\SessionRule;
use App\Model\Rule\UploadedImageRule;
use App\Model\Rule\UserRankRule;
use App\Model\Service\SystemClock;
use App\UI\Admin\User\Edit\OwnPasswordConfirmation;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\FormsBootstrap\Enums\BootstrapVersion;
use Nette\Application\LinkGenerator;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Form;
use Nette\Forms\Validator;
use Nette\Http\Url;
use Nette\InvalidStateException;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Literal;
use Psr\Clock\ClockInterface;

class ServicesExtension extends CompilerExtension
{
    public function afterCompile(ClassType $class) : void
    {
        // Forms are Bootstrap 5 since the start of the container: no presenter switches the version
        $class->getMethod('initialize')
            ->addBody('?::switchBootstrapVersion(?);', [new Literal('\\' . BootstrapForm::class), BootstrapVersion::V5])
            // the built-in English messages a field has without a message of its own: of a required field (the quick edit of the grids) and of
            // a select that got a value it does not offer (a forged request): keys, translated like every other text
            ->addBody(
                '?::$messages[?] = ?;',
                [new Literal('\\' . Validator::class), new Literal('\\' . Form::class . '::Filled'), 'forms.error.required'],
            )
            ->addBody(
                '?::$messages[?] = ?;',
                [new Literal('\\' . Validator::class), new Literal('\\' . SelectBox::class . '::Valid'), 'forms.error.selectValid'],
            );
    }

    public function loadConfiguration() : void
    {
        // first: without a usable address the application does not start at all
        $this->registerMailLinkGenerator();

        $this->registerCommands();
        $this->registerRules();

        $builder = $this->getContainerBuilder();
        $builder->addDefinition($this->prefix('SystemClock'), (new ServiceDefinition())->setType(ClockInterface::class)->setFactory(SystemClock::class));
    }

    /**
     * The links of the mails never follow the address of the request (its `Host` header is the sender's to choose): config/ext/mailing.neon
     * gives the mail templates this generator, built over `env.url`.
     */
    private function registerMailLinkGenerator() : void
    {
        $builder = $this->getContainerBuilder();

        $env = $builder->parameters['env'] ?? null;
        $url = is_array($env) ? ($env['url'] ?? null) : null;

        // not Validators::isUrl(): it refuses a long host name without a dot (the test web server of docker-compose.yml)
        $address = is_string($url) ? new Url($url) : null;
        $schemes = ['http', 'https'];

        if ($address === null || !in_array($address->getScheme(), $schemes, true) || $address->getHost() === '') {
            throw new InvalidStateException('The parameter env.url has to be the public address of the application, e.g. https://example.com');
        }

        $builder->addDefinition($this->prefix('MailLinkGenerator'))
            ->setType(LinkGenerator::class)
            ->setCreator('@Nette\Application\LinkGenerator::withReferenceUrl', [rtrim($address->getAbsoluteUrl(), '/') . '/'])
            ->setAutowired(false);
    }

    private function registerRules() : void
    {
        $builder = $this->getContainerBuilder();

        $builder->addDefinition($this->prefix('GeoIpRule'), (new ServiceDefinition())->setType(GeoIpRule::class));
        $builder->addDefinition($this->prefix('EmailChangeRule'), (new ServiceDefinition())->setType(EmailChangeRule::class));
        $builder->addDefinition($this->prefix('IdentityFactory'), (new ServiceDefinition())->setType(IdentityFactory::class));
        $builder->addDefinition($this->prefix('SessionIdentityService'), (new ServiceDefinition())->setType(SessionIdentityService::class));
        $builder->addDefinition($this->prefix('SessionRule'), (new ServiceDefinition())->setType(SessionRule::class));
        $builder->addDefinition($this->prefix('AutoLoginRule'), (new ServiceDefinition())->setType(AutoLoginRule::class));
        $builder->addDefinition($this->prefix('ExpiryRule'), (new ServiceDefinition())->setType(ExpiryRule::class));
        $builder->addDefinition($this->prefix('LinkStateRule'), (new ServiceDefinition())->setType(LinkStateRule::class));
        $builder->addDefinition($this->prefix('LoginAttemptRule'), (new ServiceDefinition())->setType(LoginAttemptRule::class));
        $builder->addDefinition($this->prefix('IpAddressRule'), (new ServiceDefinition())->setType(IpAddressRule::class));
        $builder->addDefinition($this->prefix('LoginRule'), (new ServiceDefinition())->setType(LoginRule::class));
        $builder->addDefinition($this->prefix('AttemptLimitRule'), (new ServiceDefinition())->setType(AttemptLimitRule::class));
        $builder->addDefinition($this->prefix('AttemptLock'), (new ServiceDefinition())->setType(AttemptLock::class));
        $builder->addDefinition($this->prefix('OwnPasswordConfirmation'), (new ServiceDefinition())->setType(OwnPasswordConfirmation::class));
        $builder->addDefinition($this->prefix('CurrentPasswordRule'), (new ServiceDefinition())->setType(CurrentPasswordRule::class));
        $builder->addDefinition($this->prefix('PasswordHashRule'), (new ServiceDefinition())->setType(PasswordHashRule::class));
        $builder->addDefinition($this->prefix('UserRankRule'), (new ServiceDefinition())->setType(UserRankRule::class));
        $builder->addDefinition($this->prefix('PollRule'), (new ServiceDefinition())->setType(PollRule::class));
        $builder->addDefinition($this->prefix('ForumReadableRule'), (new ServiceDefinition())->setType(ForumReadableRule::class));
        $builder->addDefinition($this->prefix('FloodRule'), (new ServiceDefinition())->setType(FloodRule::class));
        $builder->addDefinition($this->prefix('ForumTreeRule'), (new ServiceDefinition())->setType(ForumTreeRule::class));
        $builder->addDefinition($this->prefix('NameRule'), (new ServiceDefinition())->setType(NameRule::class));
        $builder->addDefinition($this->prefix('ForumGrantRule'), (new ServiceDefinition())->setType(ForumGrantRule::class));
        $builder->addDefinition($this->prefix('UploadedImageRule'), (new ServiceDefinition())->setType(UploadedImageRule::class));
        $builder->addDefinition($this->prefix('PollInputRule'), (new ServiceDefinition())->setType(PollInputRule::class));
        $builder->addDefinition($this->prefix('PrivateMessageRule'), (new ServiceDefinition())->setType(PrivateMessageRule::class));
        $builder->addDefinition($this->prefix('MessageTextRule'), (new ServiceDefinition())->setType(MessageTextRule::class));
        $builder->addDefinition($this->prefix('AccountDeletionRule'), (new ServiceDefinition())->setType(AccountDeletionRule::class));
        $builder->addDefinition($this->prefix('AttachmentRule'), (new ServiceDefinition())->setType(AttachmentRule::class));
        $builder->addDefinition($this->prefix('BanInputRule'), (new ServiceDefinition())->setType(BanInputRule::class));
        $builder->addDefinition($this->prefix('ProtectedRoleRule'), (new ServiceDefinition())->setType(ProtectedRoleRule::class));
        $builder->addDefinition($this->prefix('OwnAccountRule'), (new ServiceDefinition())->setType(OwnAccountRule::class));
        $builder->addDefinition($this->prefix('RowIdRule'), (new ServiceDefinition())->setType(RowIdRule::class));
        $builder->addDefinition($this->prefix('GridRowAccessRule'), (new ServiceDefinition())->setType(GridRowAccessRule::class));
        $builder->addDefinition($this->prefix('ReportHandlingRule'), (new ServiceDefinition())->setType(ReportHandlingRule::class));
        $builder->addDefinition($this->prefix('ForumRoleRule'), (new ServiceDefinition())->setType(ForumRoleRule::class));
        $builder->addDefinition($this->prefix('LanguageRemovalRule'), (new ServiceDefinition())->setType(LanguageRemovalRule::class));
        $builder->addDefinition($this->prefix('ForumStructureRule'), (new ServiceDefinition())->setType(ForumStructureRule::class));
        $builder->addDefinition($this->prefix('LastAdministratorRule'), (new ServiceDefinition())->setType(LastAdministratorRule::class));
        $builder->addDefinition($this->prefix('AutoLoginTokenRule'), (new ServiceDefinition())->setType(AutoLoginTokenRule::class));
        $builder->addDefinition($this->prefix('ResendActivationRule'), (new ServiceDefinition())->setType(ResendActivationRule::class));
        $builder->addDefinition($this->prefix('RetentionRule'), (new ServiceDefinition())->setType(RetentionRule::class));
    }

    private function registerCommands() : void
    {
        $builder = $this->getContainerBuilder();

        $builder->addDefinition($this->prefix('InfoCommand'), (new ServiceDefinition())->setType(InfoCommand::class));
        $builder->addDefinition($this->prefix('CreateDatabaseCommand'), (new ServiceDefinition())->setType(CreateDatabaseCommand::class));
        $builder->addDefinition($this->prefix('CreateAdminCommand'), (new ServiceDefinition())->setType(CreateAdminCommand::class));
        $builder->addDefinition($this->prefix('CleanupCommand'), (new ServiceDefinition())->setType(CleanupCommand::class));
    }
}
