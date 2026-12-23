<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Modules\Transparency\Application\DTOs\OwnAgendaProposalDTO;
use Modules\Transparency\Application\DTOs\OwnDocumentRequestDTO;
use Modules\Transparency\Application\DTOs\OwnListPageDTO;

/**
 * Cuts what a member sent to the board into pages: the pending ones first, the last sent ahead, and
 * then the answered ones, the last answered ahead. Two queries whatever its length: how many there
 * are with the day of the last change, and those of the page.
 */
final readonly class OwnListPages
{
    public const int PER_PAGE = 5;

    private const string PENDING = 'pending';

    public function __construct(private UpdateDay $updateDay) {}

    /**
     * @template TModel of Model
     * @template TItem of OwnDocumentRequestDTO|OwnAgendaProposalDTO
     *
     * @param  Builder<TModel>  $own  the member's own, nobody else's
     * @param  Closure(TModel): TItem  $toItem
     * @return OwnListPageDTO<TItem>
     */
    public function page(Builder $own, int $page, Closure $toItem): OwnListPageDTO
    {
        $all = $own->clone()->toBase()
            ->selectRaw('count(*) as total, max(created_at) as last_sent, max(closed_at) as last_closed')
            ->first();
        $pages = max(1, (int) ceil((int) ($all->total ?? 0) / self::PER_PAGE));
        $shown = min(max(1, $page), $pages);

        $items = $own->clone()
            ->orderByRaw('case when status = ? then 0 else 1 end', [self::PENDING])
            // A pending one has no other date than its own; an answer, new to the member, goes first
            // however long ago it was asked for: the notice about it leads to the first page
            ->orderByRaw('coalesce(closed_at, created_at) desc')
            ->orderByDesc('created_at')
            // Of two sent at once, always the same one first, or a page could repeat it
            ->orderByDesc('id')
            ->forPage($shown, self::PER_PAGE)
            ->get();

        return new OwnListPageDTO(
            items: array_map($toItem, array_values($items->all())),
            page: $shown,
            pages: $pages,
            updatedOn: $this->updateDay->of(...array_map(
                static fn (mixed $instant) => is_string($instant) ? Date::parse($instant) : null,
                [$all->last_sent ?? null, $all->last_closed ?? null],
            )),
        );
    }
}
