<?php

declare(strict_types=1);

namespace Modules\Transparency\Http;

use Illuminate\Http\Request;
use Inertia\Support\Header;

/**
 * The lists of `/transparencia` with what the member sent to the board, by the prop each one
 * travels in. The browser turns their pages asking for that prop alone.
 */
enum OwnList: string
{
    case Requests = 'documentRequests';
    case Proposals = 'agendaProposals';

    /** The page the browser renders, as the partial reloads name it */
    public const string COMPONENT = 'Transparency/Index';

    /** The list asked for when it is the only thing asked for; null for the whole page */
    public static function askedAlone(Request $request): ?self
    {
        return $request->header(Header::PARTIAL_COMPONENT) === self::COMPONENT
            ? self::tryFrom((string) $request->header(Header::PARTIAL_ONLY))
            : null;
    }

    /** The page asked for, or the first one; which ones there are is the service's to say */
    public function page(Request $request): int
    {
        $asked = $request->query($this->parameter());

        // Beyond an integer the cast stays at the largest one: a page after the last like any other
        return is_string($asked) && ctype_digit($asked) ? (int) $asked : 1;
    }

    private function parameter(): string
    {
        return match ($this) {
            self::Requests => 'solicitudes',
            self::Proposals => 'propuestas',
        };
    }
}
