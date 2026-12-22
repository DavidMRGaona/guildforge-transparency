<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use App\Domain\SiteBlocks\LinkTargetRule;
use App\Domain\Text\LinkedPlainText;

/**
 * A plain text of the portal whose links may have a name, `[las bases](/ayuda/bases)`, cut into the
 * same lines of text and links as LinkedPlainText, which reads everything else. It is the only format
 * taken: never HTML. A link leads to an `https` address or a path of this site; anything else between
 * those brackets stays text, as it was written.
 *
 * A name that reads as an address never leads to another one (`[bank.example](https://evil.example)`
 * would pass for the bank). It is judged as the line shows it, with whatever is written next to it, so
 * a link cannot complete an address begun outside its name either.
 */
final class NamedLinkText
{
    /** A name on one line and, right after it, an address without blanks whose own brackets are paired */
    private const string LINK_PATTERN = '~\[(?<name>[^\[\]\n]*+)\](?<target>\((?:[^\s\p{Z}()]++|(?&target))*+\))~u';

    private const string LOOSE_ADDRESS_PATTERN = '~https?://\S+~iu';

    /** Letters, digits and hyphens, as LinkedPlainText takes them: an international name only as `xn--` */
    private const string HOST_PATTERN = '/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/iD';

    /**
     * What reads as an address: anything after a scheme, or a domain, with letters and dots of any
     * alphabet, since the ones that only look like the plain ones are the ones to catch.
     */
    private const string ADDRESS_PATTERN = '~(?:\p{L}[\p{L}\p{N}+.-]*:[/\\\\]{2,}(?<after>[^\s/?#\\\\,;()<>"\']*)|(?<![\p{L}\p{N}\p{M}_-])(?<domain>(?:[\p{L}\p{N}\p{M}_-]++[.\x{2024}\x{3002}\x{FE52}\x{FF0E}\x{FF61}])+\p{L}[\p{L}\p{N}\p{M}-]+(?::\d+)?))(?<rest>[/?#\\\\]\S*)?~u';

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

            $shown .= self::plain(substr($line, $offset, $position - $offset));
            $start = strlen($shown);
            $shown .= self::plain($url === null ? $written : $name);
            $offset = $position + strlen($written);

            $links[] = ['written' => $written, 'position' => $position, 'name' => $name, 'url' => $url, 'start' => $start, 'end' => strlen($shown)];
        }

        $shown .= self::plain(substr($line, $offset));
        $addresses = self::addresses($shown);
        $segments = [];
        $offset = 0;

        foreach ($links as $link) {
            $segments = [...$segments, ...self::loose(substr($line, $offset, $link['position'] - $offset), $maxLength)];
            $offset = $link['position'] + strlen($link['written']);
            $url = $link['url'];

            $segments[] = $url === null || self::passesForAnother($link['name'], $link['start'], $link['end'], $url, $addresses)
                ? ['text' => $link['written'], 'href' => null]
                : ['text' => $link['name'], 'href' => $url];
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
     * @param  list<array{start: int, end: int, host: string, rest: string}>  $addresses
     */
    private static function passesForAnother(string $name, int $start, int $end, string $url, array $addresses): bool
    {
        $target = $url[0] === '/' ? null : (self::addresses($url)[0] ?? null);

        foreach ($addresses as $address) {
            if ($address['start'] >= $end || $address['end'] <= $start) {
                continue;
            }

            // A site alone names any of its pages; a page, only itself
            if ($target === null || $address['host'] !== $target['host'] || ! in_array($address['rest'], ['', $target['rest']], true)) {
                return true;
            }
        }

        $name = self::plain($name);

        // A path of the site reads as an address too
        return preg_match('~^/\S*$~uD', $name) === 1 && self::withoutEnd($name) !== self::withoutEnd($url);
    }

    /**
     * What reads as an address in a text, with its place in bytes. The site is compared without
     * capitals, `www.` or the usual port, and the page without the punctuation it ends with.
     *
     * @return list<array{start: int, end: int, host: string, rest: string}>
     */
    private static function addresses(string $text): array
    {
        preg_match_all(self::ADDRESS_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $addresses = [];

        foreach ($matches as $match) {
            [$written, $start] = $match[0];
            $domain = $match['domain'][0] ?? null;
            $rest = $match['rest'][0] ?? '';

            if ($domain !== null && $rest === '' && preg_match(self::FILE_PATTERN, $domain) === 1) {
                continue;
            }

            $addresses[] = [
                'start' => $start,
                'end' => $start + strlen((string) $written),
                'host' => (string) preg_replace('/^www\.|:443$/', '', mb_strtolower(self::withoutEnd($domain ?? $match['after'][0] ?? ''))),
                'rest' => self::withoutEnd($rest),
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

    /** Without the format characters nobody sees, which could hide an address in a name */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/\p{Cf}+/u', '', $text);
    }

    private static function withoutEnd(string $address): string
    {
        return (string) preg_replace('/[\p{P}\p{S}]+$/uD', '', $address);
    }
}
