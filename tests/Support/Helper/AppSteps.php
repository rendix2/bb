<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\LanguageEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Module;
use Codeception\TestInterface;
use Codeception\Util\Locator;
use Contributte\Codeception\Module\NetteApplicationModule;
use Contributte\Codeception\Module\NetteDIModule;
use DateTimeImmutable;
use Nette\Application\BadRequestException;
use Nette\Http\IRequest;
use Nette\Security\Passwords;
use PHPUnit\Framework\Assert;
use Tests\Support\Http\Request;

/**
 * The steps of the application every suite with the container and the database shares (Integration, Regression): an account for a
 * test, the login form, the EntityManager. A module, not methods of an actor, so that every actor gets them without a base class
 * or a trait (from web-project). Listed after NetteDIModule, NetteApplicationModule and CleanupTestData in the suite yml.
 */
class AppSteps extends Module
{
    /** the password of the users made by createUser() */
    public const string PASSWORD = 'Abcdefgh1234!x';

    /** no way through the application is this long: more redirects are a loop */
    private const int MAX_REDIRECTS = 10;

    /**
     * The browser of the test process follows redirects without a limit: a page that redirects to itself would hang the run
     * instead of failing the test (`make infection` then only reports a timeout).
     */
    #[\Override]
    public function _before(TestInterface $test) : void
    {
        if ($this->hasModule(NetteApplicationModule::class)) {
            $this->browser()->client->setMaxRedirects(self::MAX_REDIRECTS);
        }
    }

    /**
     * The fixture admin TestUsername logs in (the login form of the application, in the test process).
     */
    public function loginAsAdmin() : void
    {
        $this->login('TestUsername', 'secret');
    }

    public function login(string $username, string $password) : void
    {
        $this->browser()->amOnPage('/web.user.login/');
        $this->browser()
            ->submitForm(
                '#frm-loginForm',
                [
                    'username' => $username,
                    'password' => $password,
                ],
            );
        $this->browser()->seeResponseCodeIs(200);
        $this->browser()->see('Úspěšně přihlášen');
    }

    /**
     * An account for the test (password PASSWORD, removed after the test by CleanupTestData), optionally with a fixture role.
     */
    public function createUser(string $label, bool $active = true, ?string $role = null) : UserEntity
    {
        $em = $this->em();
        $tag = $label . random_int(100000, 999999);

        $user = new UserEntity(new DateTimeImmutable());
        $user->name = 'In';
        $user->surname = 'Process';
        $user->username = $tag;
        $user->email = strtolower($tag) . '@example.com';
        $user->password = $this->service(Passwords::class)->hash(self::PASSWORD);
        $user->isActive = $active;
        // bb: a user always has a language (users.language_id NOT NULL); the fixtures create the languages
        $user->language = $this->firstLanguage();

        if ($role !== null) {
            $roleEntity = $em->getRepository(RoleEntity::class)->findOneBy(['name' => $role]);
            Assert::assertNotNull($roleEntity, 'The fixture role ' . $role . ' is missing.');
            $user->addRoleEntity($roleEntity);
        }

        $em->persist($user);
        $em->flush();
        $cleanup = $this->getModule(CleanupTestData::class);
        assert($cleanup instanceof CleanupTestData);
        $cleanup->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    /**
     * The page is refused with the code: in the test process (debug mode, so no catchExceptions) the BadRequestException of
     * `$presenter->error()` comes out of the application itself.
     */
    public function seePageIsRefused(string $url, int $code) : void
    {
        try {
            $this->browser()->amOnPage($url);
        } catch (BadRequestException $exception) {
            // InnerBrowser turns the following of redirects off for the request and back on only when the request returns
            $this->browser()->startFollowingRedirects();
            Assert::assertSame($code, $exception->getCode(), $url . ': ' . $exception->getMessage());

            return;
        }

        Assert::fail($url . ' was not refused with ' . $code . '.');
    }

    /**
     * Signs out as the visitor does: the button (a POST), opening the address signs nobody out.
     */
    public function logout() : void
    {
        $application = $this->browser();
        $application->amOnPage('/web.user.logout/');
        $application->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), [], 'logout');
    }

    /**
     * The entity again from the database: the EntityManager is shared with the application of the test, clear() forgets what the
     * requests left in it.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    public function reload(string $class, mixed $id) : ?object
    {
        $em = $this->em();
        $em->clear();

        return $em->find($class, $id);
    }

    public function em() : EntityManagerDecorator
    {
        return $this->service(EntityManagerDecorator::class);
    }

    /**
     * bb: users.language_id is NOT NULL; a user made by a test gets the first language of the fixtures.
     */
    public function firstLanguage() : LanguageEntity
    {
        $language = $this->service(EntityManagerDecorator::class)->getRepository(LanguageEntity::class)->findOneBy([], ['id' => 'ASC']);

        if ($language === null) {
            throw new \LogicException('The fixtures have no language.');
        }

        return $language;
    }

    /**
     * The next forms are sent by another site: nette/application refuses them (the CSRF protection of the application).
     */
    public function comeFromAnotherSite() : void
    {
        $this->request()->comeFromAnotherSite(true);
    }

    public function comeFromThisSite() : void
    {
        $this->request()->comeFromAnotherSite(false);
    }

    private function request() : Request
    {
        $request = $this->service(IRequest::class);
        assert($request instanceof Request);

        return $request;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function service(string $class) : object
    {
        $di = $this->getModule(NetteDIModule::class);
        assert($di instanceof NetteDIModule);
        $service = $di->grabService($class);
        assert($service instanceof $class);

        return $service;
    }

    private function browser() : NetteApplicationModule
    {
        $browser = $this->getModule(NetteApplicationModule::class);
        assert($browser instanceof NetteApplicationModule);

        return $browser;
    }
}
