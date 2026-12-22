<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use App\Domain\SiteBlocks\LinkTargetRule;
use Modules\Transparency\Domain\ValueObjects\OneLineText;

/**
 * What an assembly may hold: a short plain place, an absolute https link when it is held online,
 * and an agenda of short plain lines, bounded.
 */
final class AssemblyRules
{
    /** Characters (code points) at most */
    public const int PLACE_MAX_LENGTH = 200;

    public const int ONLINE_URL_MAX_LENGTH = 500;

    public const int AGENDA_MAX_ITEMS = 30;

    /** Characters (code points) at most of each item of the agenda */
    public const int AGENDA_ITEM_MAX_LENGTH = 300;

    /** Something to see in it, and no control or invisible formatting characters (they could disguise a text) */
    public const string PLAIN_TEXT_PATTERN = '/^(?=.*'.VisibleText::CHARACTER.')[^\p{Cc}\p{Cf}]+$/u';

    /**
     * The place as it is kept and shown: one cleaned line cut to its length; null when blank or
     * not a text.
     */
    public static function place(mixed $value): ?string
    {
        $place = is_string($value) ? VisibleText::orEmpty(OneLineText::clean($value, self::PLACE_MAX_LENGTH)) : '';

        return $place !== '' ? $place : null;
    }

    /**
     * The link of an online assembly as it is kept: an absolute https address with a host and no
     * user name (the core's link rule), without surrounding spaces; null for anything else.
     */
    public static function onlineUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $url = trim($value);

        if (strlen($url) > self::ONLINE_URL_MAX_LENGTH || ! str_starts_with(strtolower($url), 'https://')) {
            return null;
        }

        return LinkTargetRule::normalize($url);
    }

    /**
     * The agenda as it is kept: its items in order, each one a cleaned line cut to its length,
     * those with nothing to see dropped. Anything but a list is an empty agenda.
     *
     * @return list<string>
     */
    public static function agenda(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $agenda = [];

        foreach ($items as $item) {
            $line = is_string($item) ? VisibleText::orEmpty(OneLineText::clean($item, self::AGENDA_ITEM_MAX_LENGTH)) : '';

            if ($line !== '') {
                $agenda[] = $line;
            }
        }

        return $agenda;
    }
}
