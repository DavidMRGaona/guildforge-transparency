<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;
use Modules\Transparency\Http\Responses\MembersOnlyAnswer;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the pages that may be public (transparency#62), which carry no `auth`: goes on when the
 * person reads at least one of the blocks given (any part of the portal without naming one), and
 * otherwise answers as a page for members. Who they are to the portal goes with the request, so
 * what comes after decides over the same answer.
 *
 * Usage: `EnsurePortalPartIsOpen::for(PortalBlock::Statutes)`.
 */
final readonly class EnsurePortalPartIsOpen
{
    private const string READER = 'transparency.reader';

    public function __construct(
        private PortalAccessInterface $access,
        private MembersOnlyAnswer $refusal,
    ) {}

    public static function for(PortalBlock ...$blocks): string
    {
        return $blocks === [] ? self::class : self::class.':'.implode(',', array_column($blocks, 'value'));
    }

    /** Goes with the request, for what comes after to decide over the same answer */
    public static function remember(Request $request, PortalReader $reader): void
    {
        $request->attributes->set(self::READER, $reader);
    }

    /** Who is asking; nobody in particular on a request nobody has checked */
    public static function readerOf(Request $request): PortalReader
    {
        $reader = $request->attributes->get(self::READER);

        return $reader instanceof PortalReader ? $reader : PortalReader::Visitor;
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$blocks): Response
    {
        $reader = $this->access->readerOf($request->user());

        if (! $this->access->readsAny($reader, ...array_map(PortalBlock::from(...), array_values($blocks)))) {
            return $this->refusal->to($request, $reader);
        }

        self::remember($request, $reader);

        return $next($request);
    }
}
