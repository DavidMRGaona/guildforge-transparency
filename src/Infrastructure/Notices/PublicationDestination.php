<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\SiteNotifications\DTOs\SiteNotificationItemDTO;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Infrastructure\Support\DailyWarnings;
use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Transparency\Application\DTOs\DocumentSearchDTO;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\TransparencyServiceProvider;
use Throwable;

/**
 * Where a notice of publications leads: the portal, or the page of the documents already filtered
 * when the portal would not show what it tells (PublishedDocumentsInterface::searchFor()). Never the
 * address of a file. A destination that cannot be worked out is the portal: the notice goes anyway.
 */
final readonly class PublicationDestination
{
    private const string WARNINGS = 'transparency:notices:warned:';

    /** Unread notices looked through, from the newest, for the row a new one joins */
    private const int UNREAD = 100;

    public function __construct(
        private PublishedDocumentsInterface $documents,
        private SiteNotificationServiceInterface $bell,
    ) {}

    /**
     * @param  list<Publication>  $publications
     */
    public function of(array $publications): string
    {
        return $this->orThePortal(fn (): ?DocumentSearchDTO => $this->searchFor($publications));
    }

    /**
     * In the bell, an unread notice of publications takes the next one: the row leads to what both
     * share, type and year or just the type, as one notice of several documents does. One that led
     * to the portal goes on doing it until it is read.
     *
     * @param  list<Publication>  $publications
     */
    public function inTheBellOf(object $person, array $publications): string
    {
        return $this->orThePortal(function () use ($person, $publications): ?DocumentSearchDTO {
            $search = $this->searchFor($publications);

            if (! $search instanceof DocumentSearchDTO) {
                return null;
            }

            $unread = $this->bell->latest($person, self::UNREAD, onlyUnread: true);
            $row = array_find(
                $unread,
                static fn (SiteNotificationItemDTO $row): bool => $row->category === TransparencyServiceProvider::MAIL_DOCUMENTS,
            );

            if ($row instanceof SiteNotificationItemDTO) {
                return $this->searchOf($row->url)?->shared($search);
            }

            // There may be one further back, which the core finds and joins
            return count($unread) < self::UNREAD ? $search : null;
        });
    }

    /**
     * @param  list<Publication>  $publications
     */
    private function searchFor(array $publications): ?DocumentSearchDTO
    {
        // The rules are in the portal, never on the page of the documents
        return array_all($publications, static fn (Publication $publication): bool => $publication->thing === AnnouncedThing::Document)
            ? $this->documents->searchFor(array_map(static fn (Publication $publication): string => $publication->id, $publications))
            : null;
    }

    /** What a stored address of the page looks for; null for any other address */
    private function searchOf(string $url): ?DocumentSearchDTO
    {
        if (parse_url($url, PHP_URL_PATH) !== $this->page()) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return DocumentSearchDTO::fromQuery($query);
    }

    /**
     * @param  callable(): ?DocumentSearchDTO  $search
     * @return string a path of the site
     */
    private function orThePortal(callable $search): string
    {
        try {
            $found = $search();

            if ($found instanceof DocumentSearchDTO) {
                return $this->page($found->toQuery());
            }
        } catch (Throwable $exception) {
            (new DailyWarnings(self::WARNINGS, static fn (): Cache => app(Cache::class)))->warn(
                'destination:'.$exception::class,
                'The place a notice of publications leads to could not be worked out; it leads to the portal.',
                ['exception' => $exception::class],
            );
        }

        return route('transparency.index', absolute: false);
    }

    /**
     * @param  array<string, int|string>  $query
     */
    private function page(array $query = []): string
    {
        return route('transparency.documents.index', $query, absolute: false);
    }
}
