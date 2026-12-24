<?php declare(strict_types=1);

namespace App\UI\Forum\Topic\Reply;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Model\Entity\PostEntity;
use App\Model\Entity\TopicEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\ForumPrivilege;
use App\Model\Rule\ForumReadableRule;
use App\Model\Security\ForumPermissionService;
use App\Model\Service\AttachmentService;
use App\Model\Service\PostWriteException;
use App\Model\Service\PostWriteService;
use App\Model\Service\TopicPaginationService;
use App\UI\Forum\ForumBasePresenter;
use Contributte\FormsBootstrap\BootstrapForm;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;
use Nette\Http\FileUpload;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use Ramsey\Uuid\Doctrine\UuidType;

/**
 * A reply to a topic with an optional title (the fast reply without a title is on the topic page).
 */
class ReplyPresenter extends ForumBasePresenter
{
    private TopicEntity $topic;

    private UserEntity $currentUser;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ForumPermissionService $permissions,
        private readonly PostWriteService $postWriteService,
        private readonly TopicPaginationService $topicPagination,
        private readonly Translator $translator,
        private readonly AttachmentService $attachmentService,
        private readonly ForumReadableRule $forumReadableRule,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $uuid, ?string $quote = null) : void
    {
        $topic = $this->em->getRepository(TopicEntity::class)->findOneBy(['uuid' => $uuid]);

        if ($topic === null || !$this->forumReadableRule->isTopicShown($topic)) {
            $this->error('Topic was not found.');
        }

        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect(':Web:User:Login:default');
        }

        $user = $this->em->find(UserEntity::class, $this->getUser()->getId());

        if ($user === null || !$this->permissions->isAllowed($user, $topic, ForumPrivilege::REPLY)) {
            $this->error('You may not reply to this topic.', IResponse::S403_Forbidden);
        }

        $this->topic = $topic;
        $this->currentUser = $user;

        if ($quote !== null && !$this['replyForm']->isSubmitted()) {
            // a post of THIS topic only; the quote is Markdown the user may still change
            /** @var ?PostEntity $quoted */
            $quoted = $this->em
                ->getRepository(PostEntity::class)
                ->createQueryBuilder('_post')
                ->where('_post.uuid = :uuid')
                ->setParameter('uuid', $quote, UuidType::NAME)
                ->andWhere('_post.topic = :topic')
                ->setParameter('topic', $topic)
                ->getQuery()
                ->getOneOrNullResult();

            if ($quoted !== null) {
                $lines = array_map(static fn (string $line) : string => '> ' . $line, explode("\n", $quoted->text));
                $this['replyForm']->setDefaults(['text' => '> **' . $quoted->user->username . "** napsal:\n>\n" . implode("\n", $lines) . "\n\n"]);
            }
        }
    }

    public function renderDefault() : void
    {
        $this->template->preview ??= null;
        $this->template->topic = $this->topic;
    }

    protected function createComponentReplyForm() : BootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addText('title', 'forum-topic-reply.form.title.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 1024);

        $form->addTextArea('text', 'forum-topic-reply.form.text.label', rows: 12)
            ->addRule(Form::MaxLength, 'forms.error.maxLength', IconBootstrapForm::LONG_TEXT_MAX_LENGTH)
            ->setRequired('forum-topic-reply.form.text.required');

        $form->addMultiUpload('attachments', 'forum-topic-reply.form.attachments.label');

        $form->addSubmit('send', 'forum-topic-reply.form.send');
        // shows the text as it will look (Markdown), saves nothing
        $form->addSubmit('preview', 'forum-topic-reply.form.preview')
            ->setBtnClass('btn-outline-secondary');

        $form->onSuccess[] = $this->replyFormSucceeded(...);

        return $form;
    }

    private function replyFormSucceeded(Form $form) : void
    {
        if ($form['preview'] instanceof SubmitButton && $form['preview']->isSubmittedBy()) {
            $this->template->preview = (string) $form->getUntrustedValues()->text;

            return;
        }

        $values = $form->getValues(ReplyValues::class);

        try {
            /** @var list<FileUpload> $uploads */
            $uploads = array_values(
                array_filter($form->getValues('array')['attachments'] ?? [], static fn (FileUpload $upload) : bool => $upload->hasFile())
            );
            // a wrong attachment stops the whole post
            $this->attachmentService->validate($uploads);
            $post = $this->postWriteService
                ->reply(
                    $this->currentUser,
                    $this->topic,
                    $values->text,
                    $values->title,
                    (string) $this->getHttpRequest()->getRemoteAddress()
                );
            $this->attachmentService->store($this->currentUser, $post, $uploads);
        } catch (PostWriteException $exception) {
            $form->addError($exception->getMessage());

            return;
        }

        $this->forumFlash('forum-topic-reply.form.success', 'success');
        $this->redirect(
            ':Forum:Topic:View:default#post-' . $post->id,
            [
                'uuid' => $this->topic->uuid->toString(),
                'page' => $this->topicPagination->pageOf($post),
            ]
        );
    }
}
