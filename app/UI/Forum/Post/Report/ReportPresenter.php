<?php declare(strict_types=1);

namespace App\UI\Forum\Post\Report;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Model\Entity\PostEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\ForumReadableRule;
use App\Model\Service\PostWriteException;
use App\Model\Service\ReportService;
use App\Model\Service\TopicPaginationService;
use App\UI\Forum\ForumBasePresenter;
use Contributte\FormsBootstrap\BootstrapForm;
use Nette\Application\UI\Form;
use Nette\Http\IResponse;
use Nette\Localization\Translator;

/**
 * Reporting a post to the moderators (a logged-in user who sees the post, not his own, once per post). The moderators
 * handle the reports in slice 6.
 */
class ReportPresenter extends ForumBasePresenter
{
    private PostEntity $post;

    private UserEntity $currentUser;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ReportService $reportService,
        private readonly TopicPaginationService $topicPagination,
        private readonly Translator $translator,
        private readonly ForumReadableRule $forumReadableRule,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $uuid) : void
    {
        $post = $this->em->getRepository(PostEntity::class)->findOneBy(['uuid' => $uuid]);

        if ($post === null || !$this->forumReadableRule->isTopicShown($post->topic)) {
            $this->error('Post was not found.');
        }

        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect(':Web:User:Login:default');
        }

        $user = $this->em->find(UserEntity::class, $this->getUser()->getId());

        if ($user === null || !$this->reportService->mayReport($user, $post)) {
            $this->error('You may not report this post.', IResponse::S403_Forbidden);
        }

        $this->post = $post;
        $this->currentUser = $user;
    }

    public function renderDefault() : void
    {
        $this->template->post = $this->post;
        $this->template->alreadyReported = $this->reportService->hasReported($this->currentUser, $this->post);
    }

    protected function createComponentReportForm() : BootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addTextArea('text', 'forum-post-report.text.label', rows: 5)
            ->setRequired('forum-post-report.text.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', ReportService::TEXT_MAX_LENGTH);

        $form->addSubmit('send', 'forum-post-report.send');

        $form->onSuccess[] = $this->reportFormSucceeded(...);

        return $form;
    }

    private function reportFormSucceeded(Form $form) : void
    {
        $values = $form->getValues(ReportValues::class);

        try {
            $this->reportService->report($this->currentUser, $this->post, $values->text, (string) $this->getHttpRequest()->getRemoteAddress());
        } catch (PostWriteException $exception) {
            $form->addError($exception->getMessage());

            return;
        }

        $this->forumFlash('forum-post-report.success', 'success');
        $this->redirect(
            ':Forum:Topic:View:default#post-' . $this->post->id,
            [
                'uuid' => $this->post->topic->uuid->toString(),
                'page' => $this->topicPagination->pageOf($this->post),
            ]
        );
    }
}
