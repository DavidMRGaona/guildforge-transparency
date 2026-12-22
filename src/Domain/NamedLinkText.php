<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use App\Domain\SiteBlocks\LinkTargetRule;
use App\Domain\Text\LinkedPlainText;

/**
 * A plain text of the portal whose links may have a name, `[las bases](/ayuda/bases)`, cut into the
 * same lines of text and links as LinkedPlainText, which reads everything else. It is the only format
 * taken: never HTML. A link leads to an `https` address or a path of this site. Anything else between
 * those brackets is read as if there were no links with a name: the text as it was written, and each
 * address in it linked to itself, which deceives nobody.
 *
 * A name that reads as an address never leads to another one (`[bank.example](https://evil.example)`
 * would pass for the bank). It is judged as the line shows it, with whatever is written next to it, so
 * a link cannot complete an address begun outside its name either. A path stays in this site: there,
 * only a scheme or a `www.` make an address, and a word next to a full stop is just that.
 */
final class NamedLinkText
{
    /** A name on one line and, right after it, an address without blanks whose own brackets are paired */
    private const string LINK_PATTERN = '~\[(?<name>[^\[\]\n]*+)\](?<target>\((?:[^\s\p{Z}()]++|(?&target))*+\))~u';

    private const string LOOSE_ADDRESS_PATTERN = '~https?://\S+~iu';

    /** Letters, digits and hyphens, as LinkedPlainText takes them: an international name only as `xn--` */
    private const string HOST_PATTERN = '/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/iD';

    /**
     * What reads as an address: anything after a scheme, a domain, or four numbers with dots. Letters
     * of any alphabet, since the ones that only look like the plain ones are the ones to catch.
     */
    private const string ADDRESS_PATTERN = '~(?:(?<scheme>\p{L}[\p{L}\p{N}+.-]*):[/\\\\]{2,}(?<after>[^\s/?#\\\\,;()<>"\']*)|(?<domain>(?:(?<![\p{L}\p{N}\p{M}_-])(?:[\p{L}\p{N}\p{M}_-]++\.)+\p{M}*\p{L}[\p{L}\p{N}\p{M}-]+|(?<![\p{L}\p{N}])\p{M}*(?:(?:\p{N}\p{M}*){1,3}\.\p{M}*){3}(?:\p{N}\p{M}*){1,3}(?![\p{L}\p{N}]))(?::\p{N}+)?))(?<rest>[/?#\\\\]\S*)?~u';

    /** Characters that look like a full stop, in other alphabets or as other signs */
    private const string DOTS_PATTERN = '/[\x{0660}\x{06D4}\x{06F0}\x{0701}\x{0702}\x{2024}\x{2027}\x{3002}\x{A4F8}\x{A60E}\x{FE12}\x{FE52}\x{FF0E}\x{FF61}\x{10A50}\x{1D16D}]/u';

    /** Blanks so narrow that the words at their sides read as one */
    private const string NARROW_BLANKS_PATTERN = '/[\x{2005}\x{2006}\x{2008}-\x{200A}\x{202F}\x{205F}]+/u';

    /** Files are not domains: none of these is a top-level one */
    private const string FILE_PATTERN = '/\.(?:pdf|docx?|odt|ods|xlsx?|csv|txt|jpe?g|png)$/iD';

    /**
     * @param  int<1, max>  $maxLength  characters (code points) at most, as written
     * @return list<list<array{text: string, href: string|null}>>
     */
    public static function lines(string $text, int $maxLength): array
    {
        $text = self::cut(trim(LinkedPlainText::withoutInvisible($text)), $maxLength);

        if (preg_match(self::LINK_PATTERN, $text) !== 1) {
            return LinkedPlainText::lines($text, $maxLength);
        }

        $lines = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line, " \t");

            if ($line !== '') {
                $lines[] = self::segments($line, $maxLength);
            } elseif ($lines !== [] && end($lines) !== []) {
                $lines[] = [];
            }
        }

        return $lines;
    }

    /**
     * The text cut to a length. A link or an address the cut would split is left out whole: half of it
     * would show its brackets, or lead somewhere else.
     */
    public static function cut(string $text, int $maxLength): string
    {
        $cut = mb_substr($text, 0, $maxLength);

        if ($cut === $text) {
            return $text;
        }

        $end = strlen($cut);
        $start = $end;

        foreach ([self::LINK_PATTERN, self::LOOSE_ADDRESS_PATTERN] as $pattern) {
            preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] ?? [] as [$written, $offset]) {
                if ($offset < $end && $offset + strlen($written) > $end) {
                    $start = min($start, $offset);
                }
            }
        }

        return rtrim(substr($text, 0, $start));
    }

    /**
     * @param  int<1, max>  $maxLength
     * @return list<array{text: string, href: string|null}>
     */
    private static function segments(string $line, int $maxLength): array
    {
        preg_match_all(self::LINK_PATTERN, $line, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        $links = [];
        $shown = '';
        $offset = 0;

        foreach ($matches as $match) {
            [$written, $position] = $match[0];
            $name = trim($match['name'][0]);
            $url = VisibleText::isIn($name) ? self::target(substr($match['target'][0], 1, -1)) : null;

            // What is no link is written, brackets and all, with the text around it
            if ($url === null) {
                continue;
            }

            $shown .= self::seen(substr($line, $offset, $position - $offset));
            $start = strlen($shown);
            $shown .= self::seen($name);
            $offset = $position + strlen($written);

            $links[] = ['name' => $name, 'url' => $url, 'position' => $position, 'after' => $offset, 'start' => $start, 'end' => strlen($shown)];
        }

        $addresses = self::addresses($shown.self::seen(substr($line, $offset)));
        $segments = [];
        $offset = 0;

        foreach ($links as $link) {
            if (self::passesForAnother($link['name'], $link['start'], $link['end'], $link['url'], $addresses)) {
                continue;
            }

            $segments = [
                ...$segments,
                ...self::loose(substr($line, $offset, $link['position'] - $offset), $maxLength),
                ['text' => $link['name'], 'href' => $link['url']],
            ];
            $offset = $link['after'];
        }

        return self::joined([...$segments, ...self::loose(substr($line, $offset), $maxLength)]);
    }

    /** Where a link leads, or null when it may not lead there */
    private static function target(string $written): ?string
    {
        $url = preg_match('/\p{C}/u', $written) === 0 ? LinkTargetRule::normalize($written) : null;

        if ($url === null || $url[0] === '/') {
            return $url;
        }

        return preg_match(self::HOST_PATTERN, (string) parse_url($url, PHP_URL_HOST)) === 1 ? $url : null;
    }

    /**
     * Whether the name, as the line shows it, reads as an address other than the one it leads to.
     *
     * @param  list<array{start: int, end: int, host: string, rest: string, explicit: bool}>|null  $addresses  null when the line could not be read
     */
    private static function passesForAnother(string $name, int $start, int $end, string $url, ?array $addresses): bool
    {
        if ($addresses === null) {
            return true;
        }

        $ownPath = $url[0] === '/';
        $target = $ownPath ? null : (self::addresses($url)[0] ?? null);

        foreach ($addresses as $address) {
            if ($address['start'] >= $end || $address['end'] <= $start || ($ownPath && ! $address['explicit'])) {
                continue;
            }

            // A site alone names any of its pages; a page, only itself
            if ($target === null || $address['host'] !== $target['host'] || ! in_array($address['rest'], ['', $target['rest']], true)) {
                return true;
            }
        }

        $name = self::seen($name);

        // A path of the site reads as an address too
        return preg_match('~^/\S*$~uD', $name) === 1 && self::withoutEnd($name) !== self::withoutEnd($url);
    }

    /**
     * What reads as an address in a text, with its place in bytes. The site is compared without
     * capitals, `www.` or the usual port, and the page without the punctuation it ends with. Null
     * when the text is too much for the pattern: nothing may be taken for harmless then.
     *
     * @return list<array{start: int, end: int, host: string, rest: string, explicit: bool}>|null
     */
    private static function addresses(string $text): ?array
    {
        if (preg_match_all(self::ADDRESS_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }

        $addresses = [];

        foreach ($matches as $match) {
            [$written, $start] = $match[0];
            $domain = $match['domain'][0] ?? null;
            $rest = $match['rest'][0] ?? '';

            if ($domain !== null && $rest === '' && preg_match(self::FILE_PATTERN, $domain) === 1) {
                continue;
            }

            $scheme = $match['scheme'][0] ?? '';
            $after = $match['after'][0] ?? '';
            // `bank.example://evil.example` is a site passing for a scheme: whole, it is no site at all
            $host = mb_strtolower(self::withoutEnd($domain ?? (str_contains($scheme, '.') ? $scheme.'://' : '').$after));

            $addresses[] = [
                'start' => $start,
                'end' => $start + strlen((string) $written),
                'host' => (string) preg_replace('/^www\.|:443$/', '', $host),
                'rest' => self::withoutEnd($rest),
                // Written to be an address, not a word next to a full stop
                'explicit' => $domain === null || str_starts_with($host, 'www.'),
            ];
        }

        return $addresses;
    }

    /**
     * What is written between links, as LinkedPlainText reads it, with the blanks at its ends.
     *
     * @param  int<1, max>  $maxLength
     * @return list<array{text: string, href: string|null}>
     */
    private static function loose(string $text, int $maxLength): array
    {
        $before = substr($text, 0, strspn($text, " \t"));
        $after = trim($text, " \t") === '' ? '' : substr($text, strlen(rtrim($text, " \t")));

        return [
            ['text' => $before, 'href' => null],
            ...(LinkedPlainText::lines($text, $maxLength)[0] ?? []),
            ['text' => $after, 'href' => null],
        ];
    }

    /**
     * Pieces of text next to each other as one, and none empty.
     *
     * @param  list<array{text: string, href: string|null}>  $segments
     * @return list<array{text: string, href: string|null}>
     */
    private static function joined(array $segments): array
    {
        $joined = [];
        $text = '';

        foreach ($segments as $segment) {
            if ($segment['href'] === null) {
                $text .= $segment['text'];

                continue;
            }

            if ($text !== '') {
                $joined[] = ['text' => $text, 'href' => null];
                $text = '';
            }

            $joined[] = $segment;
        }

        return $text === '' ? $joined : [...$joined, ['text' => $text, 'href' => null]];
    }

    /** The text as it reads, to find addresses in it: without what is not drawn, and with every dot alike */
    private static function seen(string $text): string
    {
        return (string) preg_replace([self::NARROW_BLANKS_PATTERN, self::DOTS_PATTERN], ['', '.'], VisibleText::withoutUndrawn($text));
    }

    private static function withoutEnd(string $address): string
    {
        return (string) preg_replace('/[\p{P}\p{S}]+$/uD', '', $address);
    }
}
