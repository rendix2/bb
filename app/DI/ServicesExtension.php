<?php declare(strict_types=1);

namespace App\DI;

use App\ConsoleModule\Commands\CreateDatabaseCommand;
use App\ConsoleModule\Commands\InfoCommand;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\FormsBootstrap\Enums\BootstrapVersion;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Literal;

class ServicesExtension extends CompilerExtension
{
    public function afterCompile(ClassType $class) : void
    {
        // Forms are Bootstrap 5 since the start of the container: no presenter switches the version
        $class->getMethod('initialize')
            ->addBody('?::switchBootstrapVersion(?);', [new Literal('\\' . BootstrapForm::class), BootstrapVersion::V5]);
    }

    public function loadConfiguration() : void
    {
        $this->registerCommands();
    }

    private function registerCommands() : void
    {
        $builder = $this->getContainerBuilder();

        $builder->addDefinition($this->prefix('InfoCommand'), (new ServiceDefinition())->setType(InfoCommand::class));
        $builder->addDefinition($this->prefix('CreateDatabaseCommand'), (new ServiceDefinition())->setType(CreateDatabaseCommand::class));
    }
}
