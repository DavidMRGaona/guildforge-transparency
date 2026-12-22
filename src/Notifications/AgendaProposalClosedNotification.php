<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Notifications\Support\LiteralMailLine;
use Illuminate\Support\Str;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\TransparencyServiceProvider;
use Stringable;

/** Tells whoever proposed an item for the agenda that the board closed their proposal */
final class AgendaProposalClosedNotification extends ClosedNotification
{
    private const string TEXTS = 'transparency::messages.proposals.notices.closed.';

    public function __construct(
        private readonly string $proposalId,
        private readonly string $point,
        private readonly bool $accepted,
    ) {
        $this->afterCommit();
    }

    public static function forProposal(AgendaProposalModel $proposal): self
    {
        return new self($proposal->id, $proposal->point, $proposal->status === ProposalStatus::Accepted);
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_PROPOSALS;
    }

    protected function answer(): ?string
    {
        $proposal = AgendaProposalModel::query()->find($this->proposalId);

        return $proposal instanceof AgendaProposalModel ? (string) $proposal->response : null;
    }

    protected function subject(): string
    {
        return __(self::TEXTS.'mail.subject');
    }

    protected function outcomeLine(): string|Stringable
    {
        return LiteralMailLine::translated(self::TEXTS.'mail.body_'.$this->outcome(), ['point' => $this->point]);
    }

    protected function memberHint(): string
    {
        return __(self::TEXTS.'mail.hint');
    }

    protected function formerMemberHint(): string
    {
        return __(self::TEXTS.'mail.former_member_hint');
    }

    protected function bellTitle(): string
    {
        return __(self::TEXTS.'notice_'.$this->outcome(), [
            'point' => Str::limit($this->point, AgendaItemProposedNotification::BELL_POINT_LENGTH, '…'),
        ]);
    }

    protected function bellIcon(): string
    {
        return 'clipboard-list';
    }

    private function outcome(): string
    {
        return ($this->accepted ? ProposalStatus::Accepted : ProposalStatus::Rejected)->value;
    }
}
