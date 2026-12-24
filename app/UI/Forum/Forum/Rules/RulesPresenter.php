<?php declare(strict_types=1);

namespace App\UI\Forum\Forum\Rules;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\ForumEntity;
use App\Model\Rule\ForumReadableRule;
use Nette\Application\UI\Presenter;

/**
 * The rules of a forum (active forum in an active category only).
 */
class RulesPresenter extends Presenter
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ForumReadableRule $forumReadableRule,
    )
    {
        parent::__construct();
    }

    public function renderDefault(string $uuid) : void
    {
        $forum = $this->em->getRepository(ForumEntity::class)->findOneBy(['uuid' => $uuid]);

        if ($forum === null || !$this->forumReadableRule->isForumShown($forum)) {
            $this->error('Forum was not found.');
        }

        $this->template->forum = $forum;
    }
}
