<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Service\MailQueueService;
use Contributte\Mail\Mailer\FileMailer;
use Nette\Mail\Mailer;
use Nette\Mail\Message;
use Tests\Support\MutationTester;

/**
 * A queued mail leaves with its recipient, subject, body and sender.
 *
 * Target: app/Model/Service/MailQueueService.php
 * Missed because: the tests looked at the queue, not at what was handed to the mailer
 * Found: 2026-12-25 by `make infection`
 */
class MailQueueSendingCest
{
    public function theQueuedMailIsHandedToTheMailerWhole(MutationTester $I) : void
    {
        $mailer = $this->recordMails($I);
        $queue = $I->grabService(MailQueueService::class);
        // whatever other tests left in the queue goes first
        $queue->sendQueued(1000);
        $queue->enqueue('mutqueue@example.com', 'Queued subject', '<p>Queued body</p>');
        $I->em()->flush();

        $I->assertSame(1, $queue->sendQueued(10));
        $message = $mailer->sent[count($mailer->sent) - 1];
        $I->assertSame(['mutqueue@example.com' => null], $message->getHeader('To'));
        $I->assertSame('Queued subject', $message->getSubject());
        $I->assertStringContainsString('Queued body', $message->getHtmlBody());
        $I->assertNotEmpty($message->getFrom());
    }

    /**
     * The mailer of the container of the test is replaced by one that keeps the messages (before the facade is made).
     *
     * @return FileMailer&object{sent: list<Message>}
     */
    private function recordMails(MutationTester $I) : FileMailer
    {
        // the service of the tests is declared as a FileMailer
        $mailer = new class (codecept_output_dir() . 'mails') extends FileMailer {
            /** @var list<Message> */
            public array $sent;

            public function __construct(string $path)
            {
                parent::__construct($path);

                $this->sent = [];
            }

            public function send(Message $mail) : void
            {
                $this->sent[] = $mail;
            }
        };

        $container = $I->getContainer();

        foreach ($container->findByType(Mailer::class) as $name) {
            $container->removeService($name);
            $container->addService($name, $mailer);
        }

        return $mailer;
    }
}
