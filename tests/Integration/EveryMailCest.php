<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\CategoryEntity;
use App\Model\Entity\ForumEntity;
use App\Model\Entity\LanguageEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\PostEntity;
use App\Model\Entity\PrivateMessageEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserFacade;
use App\Model\Service\PrivateMessageService;
use App\Model\Service\TopicNotificationService;
use App\Model\Service\TopicWatchService;
use App\Model\Service\UserEmailChangeService;
use App\UI\Web\User\Registration\RegistrationValues;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use DateTimeImmutable;
use Nette\Security\User;
use Tests\Support\IntegrationTester;

/**
 * Every mail of bb in every language goes through the service of the application and is read from the log of the mails: it
 * renders, its subject is the text of that language and its body is the template of that language. There is no mail suite
 * here (web-project has `tests/Mail`); the links are not opened. Every test runs in a transaction that is rolled back.
 */
class EveryMailCest
{
    public function _before(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->beginTransaction();
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->grabService(Translator::class)->setLocale('cs');
        // a login of a test must not stay for the next one
        $I->grabService(User::class)->logout(true);
        $I->em()->getConnection()->rollBack();
        $I->em()->clear();
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function registration(IntegrationTester $I, Example $example) : void
    {
        $locale = (string) $example[0];
        $I->grabService(Translator::class)->setLocale($locale);
        $tag = 'everymail' . random_int(100000, 999999);

        $values = new RegistrationValues();
        $values->name = 'Every';
        $values->surname = 'Mail';
        $values->username = $tag;
        $values->email = $tag . '@example.com';
        $values->password = IntegrationTester::PASSWORD;
        $I->grabService(UserFacade::class)->register($values);

        $this->seeMail($I, $values->email, $locale, 'web-user-registration.mail.subject', [], $this->greeting($locale));
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function changeOfTheAddress(IntegrationTester $I, Example $example) : void
    {
        $locale = (string) $example[0];
        $I->grabService(Translator::class)->setLocale($locale);
        $service = $I->grabService(UserEmailChangeService::class);
        $user = $I->createUser('everymail');
        $oldEmail = $user->email;
        $newEmail = 'new-' . $oldEmail;

        $service->request($user, $newEmail);
        $this->seeMail($I, $newEmail, $locale, 'web-user-changeEmail.mail.confirm.subject', [], $this->greeting($locale));
        $this->seeMail($I, $oldEmail, $locale, 'web-user-changeEmail.mail.requested.subject', [], $this->greeting($locale));

        // the secret of the sent link is not kept anywhere: the confirmation gets one of its own
        $token = str_repeat('a', 64);
        $request = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $user]);
        $I->assertNotNull($request);
        $request->tokenHash = hash('sha256', $token);
        $I->em()->flush();
        $service->confirm((string) $user->id, $token);

        $this->seeMail($I, $oldEmail, $locale, 'web-user-changeEmail.mail.changed.subject', [], $this->greeting($locale));
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function forgottenPassword(IntegrationTester $I, Example $example) : void
    {
        $locale = (string) $example[0];
        $user = $I->createUser('everymail');
        // the helper expects the Czech welcome: the language is changed after the login, it applies at the next request
        $I->login($user->username, IntegrationTester::PASSWORD);
        // the language of a page is the one of the logged-in user
        $user = $I->em()->find(UserEntity::class, $user->id);
        $I->assertNotNull($user);
        $user->language = $this->language($I, $locale);
        $I->em()->flush();

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);

        $this->seeMail($I, $user->email, $locale, 'web-user-forgetPassword-request.subject', [], $this->greeting($locale));
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function privateMessage(IntegrationTester $I, Example $example) : void
    {
        $locale = (string) $example[0];
        $author = $I->createUser('everymail');
        $reader = $I->createUser('everymail');
        $reader->language = $this->language($I, $locale);
        $I->em()->flush();
        $service = $I->grabService(PrivateMessageService::class);
        $thread = $service->createThread($author, 'Plans', [$reader->username], 'The first message');
        $service->setWantsMail($reader, $thread, true);
        $service->visited($reader, $thread);

        // older than the flood interval
        foreach ($I->em()->getRepository(PrivateMessageEntity::class)->findBy(['thread' => $thread]) as $message) {
            $message->createdAt = $message->createdAt->modify('-1 hour');
        }

        $I->em()->flush();
        $service->reply($author, $thread, 'Are you there?');

        $phrase = [
            'cs' => 'V soukromé konverzaci',
            'en' => 'There is a new message',
            'sk' => 'V súkromnej konverzácii',
        ][$locale];
        $this->seeMail($I, $reader->email, $locale, 'forum-pm-mail.newMessage.subject', ['subject' => 'Plans'], $phrase);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function replyInWatchedTopic(IntegrationTester $I, Example $example) : void
    {
        $locale = (string) $example[0];
        $author = $I->createUser('everymail', role: 'Normal');
        $watcher = $I->createUser('everymail', role: 'Normal');
        $watcher->language = $this->language($I, $locale);
        $em = $I->em();

        $category = new CategoryEntity(new DateTimeImmutable());
        $category->name = 'Mail category';
        $category->sortOrder = 1000;
        $category->active = true;
        $category->parent = null;
        $em->persist($category);

        $forum = new ForumEntity(new DateTimeImmutable());
        $forum->name = 'Mail forum';
        $forum->description = null;
        $forum->category = $category;
        $forum->parent = null;
        $forum->active = true;
        $forum->rules = null;
        $forum->sortOrder = 1;
        $em->persist($forum);

        $topic = new TopicEntity(new DateTimeImmutable());
        $topic->name = 'Mail topic';
        $topic->category = $category;
        $topic->forum = $forum;
        $topic->user = $author;
        $em->persist($topic);

        $post = new PostEntity(new DateTimeImmutable());
        $post->user = $author;
        $post->topic = $topic;
        $post->title = null;
        $post->text = 'A reply';
        $post->addIpAddress = '127.0.0.1';
        $post->editIpAddress = null;
        $em->persist($post);
        $em->flush();

        $I->grabService(TopicWatchService::class)->watch($watcher, $topic);
        $I->assertSame(1, $I->grabService(TopicNotificationService::class)->notifyWatchers($post));

        $phrase = [
            'cs' => 'V tématu',
            'en' => 'There is a new reply',
            'sk' => 'V téme',
        ][$locale];
        $this->seeMail($I, $watcher->email, $locale, 'forum-topic-mail.newReply.subject', ['topic' => 'Mail topic'], $phrase);
    }

    /**
     * @return list<array{string}>
     */
    protected function locales() : array
    {
        return [['cs'], ['en'], ['sk']];
    }

    private function greeting(string $locale) : string
    {
        return [
            'cs' => 'Dobrý den',
            'en' => 'Hello',
            'sk' => 'Dobrý deň',
        ][$locale];
    }

    /**
     * The fixtures have Czech and English; Slovak is made for the test (rolled back).
     */
    private function language(IntegrationTester $I, string $locale) : LanguageEntity
    {
        $language = $I->em()->getRepository(LanguageEntity::class)->findOneBy(['locale' => $locale]);

        if ($language === null) {
            $language = new LanguageEntity(new DateTimeImmutable());
            $language->name = 'Slovak';
            $language->fileName = 'slovak';
            $language->locale = $locale;
            $I->em()->persist($language);
            $I->em()->flush();
        }

        return $language;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function seeMail(
        IntegrationTester $I,
        string $to,
        string $locale,
        string $subjectKey,
        array $parameters,
        string $phrase,
    ) : void
    {
        $mail = $I->em()->getRepository(MailEntity::class)->findOneBy(['emailTo' => $to], ['id' => 'DESC']);
        $I->assertNotNull($mail, 'No mail to ' . $to);
        $subject = $I->grabService(Translator::class)->translate($subjectKey, $parameters, null, $locale);

        $I->assertNotSame($subjectKey, $subject, 'The subject has no translation.');
        $I->assertSame($subject, $mail->subject);
        $I->assertStringContainsString($phrase, $mail->body);
        $I->assertDoesNotMatchRegularExpression('~\{[$_/a-z]|%[a-zA-Z]+%~', $mail->body, 'A tag or a placeholder stays in the mail.');
    }
}
