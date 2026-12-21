<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

use App\Domain\Text\LinkedPlainText;
use Illuminate\Support\Str;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleTextRefusal;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;

/**
 * Finds the structure of the statutes or the internal rules in a pasted text, the way they are
 * usually written in Spain. Each line is looked at on its own:
 *
 * - **Headings**: a line that starts with «Título», «Capítulo» or «Sección» and a number (Roman,
 *   Arabic or in words; «Título preliminar»), followed by nothing, a separator (`.`, `:`, `-`, `—`)
 *   and its title, or its title in capitals. A title may also come on the next line. «Capítulo II
 *   de la ley…» is body text. «Disposiciones transitorias» (and the other kinds) is a heading too.
 * - **Articles**: a line that starts with «Artículo» or «Art.» (with a capital; in the internal
 *   rules also «Norma» or «Regla») and its number (`7`, `7º`, `7.º`, `7 bis`, `primero`, `vigésimo
 *   primero`, `único`), then nothing, a separator, the ordinal mark or something in capitals.
 *   «Artículo 13.2 de la ley…», «Art. 22 CE reconoce…» and «Artículo 3º de la ley…» mention an
 *   article: they are text. «Disposición adicional primera» (and the other kinds), and «Primera.»,
 *   «Segunda.»… under a plural heading of dispositions, are units of their own too. A plain
 *   numbering («1. Socios») is never taken for one: list items are written that way.
 * - **Titles**: a short phrase after the number, on the same line or the next one, followed by
 *   text that does not go on in lower case: at most MAX_TITLE_WORDS words, MAX_TITLE_WORDS_WITH_STOP
 *   when it ends in a full stop, and never with a verb («Podrán ser socios…» is text) nor, ending
 *   in a full stop, starting like a sentence («El domicilio…»).
 * - **Text**: lines cut by the page it came from are joined again; a line ending in `.`, `:`, `;`,
 *   `!` or `?` ends its paragraph, and so does a blank line. Lines starting with `-`, `•`, `a)`,
 *   `1.`, `i)`… are list items. The result is written back as ArticleBody reads it.
 *
 * Lines before the first article and between a heading and the next article are left out and
 * reported, with the place they were in, so the preview can show them.
 *
 * The last text parsed is remembered, so the preview and the save of one request read it once.
 */
final class RuleTextParser
{
    /** Characters (code points) of the whole text at most */
    public const int MAX_LENGTH = 200_000;

    public const int MAX_ARTICLES = 500;

    public const int MAX_TITLE_WORDS = 8;

    /** A title ending in a full stop is shorter: longer ones are sentences */
    public const int MAX_TITLE_WORDS_WITH_STOP = 6;

    public const int MAX_TITLE_LENGTH = 150;

    /** Places with ignored text kept for the preview, and lines of each */
    public const int IGNORED_PLACES_SHOWN = 5;

    public const int IGNORED_LINES_SHOWN = 3;

    /** Longest line that can be a heading */
    private const int MAX_HEADING_LENGTH = 200;

    /** Ordinal numbers in words, masculine or feminine: «primero», «decimotercera», «vigésimo primero», «único» */
    private const string WORDS = '(?:(?:d[ée]cim|vig[ée]sim|trig[ée]sim|cuadrag[ée]sim|quincuag[ée]sim)[oa]\s?)?(?:primer[oa]?|segund[oa]|tercer[oa]?|cuart[oa]|quint[oa]|sext[oa]|s[ée]ptim[oa]|octav[oa]|noven[oa])|(?:d[ée]cim|und[ée]cim|duod[ée]cim|vig[ée]sim|trig[ée]sim|cuadrag[ée]sim|quincuag[ée]sim|[úu]nic)[oa]';

    /** «º», «.º», «ª», «°» after a number */
    private const string MARK = '(?<mark>\s?\.?\s?[ºª°])?';

    /** Where a number ends */
    private const string NUMBER_END = '(?=$|[\s.,:;\-–—)])';

    private const string SEPARATORS = '/^[\s.:\-–—]+/u';

    private const string LIST_ITEM = '/^(?:[-•*–·]\s+|(?:\p{L}|\d{1,2}|[ivx]{1,5})[).]\s+|\d{1,2}\.?\s?[ºª°]\.?\s+)/iu';

    private const string SENTENCE_END = '/[.:;!?…]["»”’)]*$/u';

    /** First words of a sentence, never of a title ending in a full stop */
    private const array SENTENCE_STARTS = [
        'el', 'la', 'los', 'las', 'lo', 'un', 'una', 'unos', 'unas', 'se', 'en', 'para', 'por', 'con',
        'cuando', 'si', 'todo', 'toda', 'todos', 'todas', 'ningún', 'ninguna', 'cada', 'este', 'esta',
        'estos', 'estas', 'su', 'sus', 'no', 'quien', 'quienes',
    ];

    /** Verbs a rule's text uses and a title never does; futures («podrán», «será») are found by their ending */
    private const array VERBS = [
        'es', 'son', 'está', 'están', 'tiene', 'tienen', 'puede', 'pueden', 'debe', 'deben', 'ha', 'han',
        'hay', 'se', 'queda', 'quedan', 'corresponde', 'corresponden', 'constituye', 'constituyen',
        'rige', 'rigen', 'podrá', 'podrán', 'deberá', 'deberán', 'será', 'serán',
    ];

    private const array HEADING_LEVELS = ['título' => 1, 'titulo' => 1, 'capítulo' => 2, 'capitulo' => 2, 'sección' => 3, 'seccion' => 3];

    private const array HEADING_NAMES = ['título' => 'Título', 'titulo' => 'Título', 'capítulo' => 'Capítulo', 'capitulo' => 'Capítulo', 'sección' => 'Sección', 'seccion' => 'Sección'];

    private const array ARTICLE_NAMES = ['norma' => 'Norma', 'regla' => 'Regla'];

    private const array DISPOSITION_KINDS = [
        'adicionales' => 'adicional', 'transitorias' => 'transitoria', 'derogatorias' => 'derogatoria', 'finales' => 'final',
    ];

    /** @var array{key: string, result: ParsedRuleText|RuleTextNotRecognisedException}|null */
    private static ?array $last = null;

    /**
     * @throws RuleTextNotRecognisedException
     */
    public static function parse(string $text, RuleKind $kind = RuleKind::Statutes): ParsedRuleText
    {
        $key = $kind->value."\0".$text;

        if (self::$last === null || self::$last['key'] !== $key) {
            try {
                $result = self::read($text, $kind);
            } catch (RuleTextNotRecognisedException $exception) {
                $result = $exception;
            }
            self::$last = ['key' => $key, 'result' => $result];
        }

        if (self::$last['result'] instanceof RuleTextNotRecognisedException) {
            throw new RuleTextNotRecognisedException(self::$last['result']->reason);
        }

        return self::$last['result'];
    }

    private static function read(string $text, RuleKind $kind): ParsedRuleText
    {
        $lines = self::lines($text);

        if (implode('', $lines) === '') {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::Empty);
        }

        if (mb_strlen(implode("\n", $lines)) > self::MAX_LENGTH) {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::TooLong);
        }

        return (new self($lines, $kind === RuleKind::InternalRules))->walk();
    }

    /** @var list<array{level: int, text: string}> */
    private array $headings = [];

    /** Kind of the plural heading of dispositions in force («transitoria»), if any */
    private ?string $dispositions = null;

    /** @var array{headings: list<string>, label: string, number: string|null, title: string|null, lines: list<string>}|null */
    private ?array $current = null;

    /** @var list<ParsedArticle> */
    private array $articles = [];

    /** @var list<array{after: string|null, lines: list<string>}> */
    private array $ignored = [];

    /** Whether ignored lines go on in the same place as the last ones */
    private bool $ignoring = false;

    /** The last heading recognised, where ignored lines are */
    private ?string $place = null;

    /** @var array<string, true> */
    private array $anchors = [];

    /** @var array<string, int> */
    private array $labels = [];

    /** @var list<NumberingGap> */
    private array $gaps = [];

    /** @var array{key: string, number: int, label: string}|null */
    private ?array $lastNumbered = null;

    /** @var list<string> */
    private array $longParagraphs = [];

    /**
     * @param  list<string>  $lines
     * @param  bool  $internalRules  «Norma» and «Regla» are articles too
     */
    private function __construct(private readonly array $lines, private readonly bool $internalRules) {}

    private function walk(): ParsedRuleText
    {
        $count = count($this->lines);
        $index = 0;

        while ($index < $count) {
            $line = $this->lines[$index];

            if ($line === '') {
                if ($this->current !== null) {
                    $this->current['lines'][] = '';
                }
                $index++;

                continue;
            }

            $heading = $this->heading($index);
            if ($heading !== null) {
                $this->close();
                $this->headings = [
                    ...array_values(array_filter($this->headings, static fn (array $open): bool => $open['level'] < $heading['level'])),
                    ['level' => $heading['level'], 'text' => $heading['text']],
                ];
                $this->dispositions = $heading['dispositions'];
                $this->place = $heading['text'];
                $this->ignoring = false;
                $index += $heading['lines'];

                continue;
            }

            $unit = $this->unit($line);
            if ($unit !== null) {
                $this->close();
                $this->ignoring = false;
                $index += $this->open($unit, $index);

                continue;
            }

            if ($this->current !== null) {
                $this->current['lines'][] = $line;
            } else {
                $this->ignore($line);
            }
            $index++;
        }

        $this->close();

        if ($this->articles === []) {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::NoArticles);
        }

        if (count($this->articles) > self::MAX_ARTICLES) {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::TooManyArticles);
        }

        $empty = [];
        foreach ($this->articles as $article) {
            if ($article->body === '') {
                $empty[] = $article->label;
            }
        }

        $shown = array_slice($this->ignored, 0, self::IGNORED_PLACES_SHOWN);

        return new ParsedRuleText(
            articles: $this->articles,
            ignored: array_map(static fn (array $place): IgnoredText => new IgnoredText(
                after: $place['after'],
                lines: array_slice($place['lines'], 0, self::IGNORED_LINES_SHOWN),
                count: count($place['lines']),
            ), $shown),
            moreIgnoredLines: array_sum(array_map(static fn (array $place): int => count($place['lines']), array_slice($this->ignored, self::IGNORED_PLACES_SHOWN))),
            repeatedLabels: array_keys(array_filter($this->labels, static fn (int $times): bool => $times > 1)),
            numberingGaps: $this->gaps,
            emptyArticles: $empty,
            longParagraphs: $this->longParagraphs,
        );
    }

    private function ignore(string $line): void
    {
        $last = array_key_last($this->ignored);

        if ($this->ignoring && $last !== null) {
            $this->ignored[$last]['lines'][] = $line;

            return;
        }

        $this->ignored[] = ['after' => $this->place, 'lines' => [$line]];
        $this->ignoring = true;
    }

    /**
     * @param  array{label: string, number: string|null, rest: string, disposition: string|null}  $unit
     * @return int how many lines it took
     */
    private function open(array $unit, int $index): int
    {
        if ($unit['disposition'] !== null) {
            // Dispositions come after the articles, outside any title, unless under their own plural heading
            if ($unit['disposition'] !== $this->dispositions) {
                $this->headings = [];
                $this->dispositions = null;
            }
        } elseif ($unit['number'] !== null) {
            $this->dispositions = null;
        }

        [$title, $body, $taken] = $this->titleAndText($unit['rest'], $index);

        $this->current = [
            'headings' => array_map(static fn (array $open): string => $open['text'], $this->headings),
            'label' => $unit['label'],
            'number' => $unit['number'],
            'title' => $title,
            'lines' => $body === null ? [] : [$body],
        ];

        return 1 + $taken;
    }

    private function close(): void
    {
        $current = $this->current;
        if ($current === null) {
            return;
        }

        $label = $current['label'];
        $this->labels[$label] = ($this->labels[$label] ?? 0) + 1;
        $this->followNumbering($label, $current['number']);

        $body = $this->body($current['lines']);
        foreach (explode("\n", $body) as $paragraph) {
            if (mb_strlen($paragraph) > ArticleBody::MAX_BLOCK_LENGTH) {
                $this->longParagraphs[] = $label;
                break;
            }
        }

        $this->articles[] = new ParsedArticle(
            headings: $current['headings'],
            label: $label,
            number: $current['number'],
            title: $current['title'],
            body: $body,
            anchor: $this->anchor($label),
        );
        $this->current = null;
    }

    /**
     * The label as a fragment of the address, with a suffix while it is taken: two «Disposición
     * final» and a «Disposición final 2» never share one.
     */
    private function anchor(string $label): string
    {
        $base = Str::slug($label);
        $anchor = $base;

        for ($suffix = 2; isset($this->anchors[$anchor]); $suffix++) {
            $anchor = $base.'-'.$suffix;
        }
        $this->anchors[$anchor] = true;

        return $anchor;
    }

    /**
     * Arabic numbers of the same kind («Artículo», «Norma») go one after another; «7 bis» may
     * follow 7. A repeated number is reported apart.
     */
    private function followNumbering(string $label, ?string $number): void
    {
        if ($number === null || preg_match('/^(?<digits>\d+)(?<suffix>\s.+)?$/u', $number, $parts) !== 1) {
            return;
        }

        $key = (string) strstr($label, ' ', true);
        $value = (int) $parts['digits'];
        $previous = $this->lastNumbered !== null && $this->lastNumbered['key'] === $key ? $this->lastNumbered : null;

        if ($previous !== null) {
            $expected = ($parts['suffix'] ?? '') !== '' ? $previous['number'] : $previous['number'] + 1;
            if ($value !== $expected && $value !== $previous['number']) {
                $this->gaps[] = new NumberingGap($label, $previous['label']);
            }
        }

        $this->lastNumbered = ['key' => $key, 'number' => $value, 'label' => $label];
    }

    /**
     * The title and the start of the text found after an article's number.
     *
     * @return array{0: string|null, 1: string|null, 2: int} title, text on the same line, lines taken after it
     */
    private function titleAndText(string $rest, int $index): array
    {
        $rest = trim((string) preg_replace(self::SEPARATORS, '', $rest));
        [$next, $nextIndex] = $this->nextBodyLine($index);

        if ($rest === '') {
            if ($next !== null && $nextIndex !== null) {
                [$following] = $this->nextBodyLine($nextIndex);
                if ($this->isTitle($next, $following)) {
                    return [$this->withoutFullStop($next), null, $nextIndex - $index];
                }
            }

            return [null, null, 0];
        }

        if (preg_match('/^(?<title>[^.]+\.)\s+(?<text>\S.*)$/u', $rest, $parts) === 1 && $this->isTitle($parts['title'], $parts['text'])) {
            return [$this->withoutFullStop($parts['title']), $parts['text'], 0];
        }

        if ($this->isTitle($rest, $next)) {
            return [$this->withoutFullStop($rest), null, 0];
        }

        return [null, $rest, 0];
    }

    /**
     * The next line with text after the given one, when it is body text and not a heading or another unit.
     *
     * @return array{0: string|null, 1: int|null}
     */
    private function nextBodyLine(int $index): array
    {
        $count = count($this->lines);

        for ($next = $index + 1; $next < $count; $next++) {
            if ($this->lines[$next] === '') {
                continue;
            }

            return $this->isStructural($next) ? [null, null] : [$this->lines[$next], $next];
        }

        return [null, null];
    }

    private function isStructural(int $index): bool
    {
        return $this->heading($index, false) !== null || $this->unit($this->lines[$index]) !== null;
    }

    private function isTitle(string $candidate, ?string $following): bool
    {
        // A title is followed by text that starts anew, not by the rest of its own sentence
        if ($following === null || preg_match('/^\p{Ll}/u', $following) === 1) {
            return false;
        }

        $endsWithFullStop = str_ends_with($candidate, '.');
        $title = $this->withoutFullStop($candidate);

        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH || preg_match('/[:;,]$|[.!?]\s/u', $title) === 1) {
            return false;
        }

        $words = array_map(
            static fn (string $word): string => mb_strtolower(trim($word, '«»"“”()')),
            preg_split('/\s+/u', $title) ?: [],
        );

        if (count($words) > ($endsWithFullStop ? self::MAX_TITLE_WORDS_WITH_STOP : self::MAX_TITLE_WORDS)) {
            return false;
        }

        foreach ($words as $word) {
            if (in_array($word, self::VERBS, true) || preg_match('/^\p{L}{2,}r(?:á|án)$/u', $word) === 1) {
                return false;
            }
        }

        return ! $endsWithFullStop || ! in_array($words[0] ?? '', self::SENTENCE_STARTS, true);
    }

    /**
     * A heading starting at the given line.
     *
     * @param  bool  $titleBelow  whether a title on the next line may be taken
     * @return array{level: int, text: string, lines: int, dispositions: string|null}|null
     */
    private function heading(int $index, bool $titleBelow = true): ?array
    {
        $line = $this->lines[$index];

        if (mb_strlen($line) > self::MAX_HEADING_LENGTH || preg_match('/^\p{Lu}/u', $line) !== 1) {
            return null;
        }

        if (preg_match('/^disposiciones\s+(?<kind>adicionales|transitorias|derogatorias|finales)\s*[.:]?$/iu', $line, $plural) === 1) {
            $kind = mb_strtolower($plural['kind']);

            return ['level' => 1, 'text' => 'Disposiciones '.$kind, 'lines' => 1, 'dispositions' => self::DISPOSITION_KINDS[$kind]];
        }

        $pattern = '/^(?<keyword>t[íi]tulo|cap[íi]tulo|secci[óo]n)\s+(?<number>preliminar|'.self::WORDS.'|\d{1,3}|[ivxlcdm]{1,7})'.self::MARK.self::NUMBER_END.'(?<rest>.*)$/iu';
        if (preg_match($pattern, $line, $parts) !== 1) {
            return null;
        }

        $rest = $parts['rest'];
        $title = null;
        $taken = 1;

        if (trim($rest) === '') {
            if ($titleBelow) {
                [$title, $taken] = $this->headingTitleBelow($index);
            }
        } elseif ($parts['mark'] !== '' || preg_match('/^\s*[.:\-–—]/u', $rest) === 1) {
            $title = $this->withoutFullStop(trim((string) preg_replace(self::SEPARATORS, '', $rest)));
        } elseif ($this->isInCapitals($rest)) {
            $title = trim($rest);
        } else {
            // «Capítulo II de la Ley…»: a sentence, not a heading
            return null;
        }

        $keyword = mb_strtolower($parts['keyword']);
        $number = $parts['number'];
        $number = match (true) {
            ctype_digit($number) => $number,
            preg_match('/^[ivxlcdm]+$/i', $number) === 1 && preg_match('/^(?:'.self::WORDS.')$/iu', $number) !== 1 => mb_strtoupper($number),
            default => mb_strtolower((string) preg_replace('/\s+/u', ' ', $number)),
        };

        return [
            'level' => self::HEADING_LEVELS[$keyword],
            'text' => self::HEADING_NAMES[$keyword].' '.$number.($title === null || $title === '' ? '' : '. '.$title),
            'lines' => $taken,
            'dispositions' => null,
        ];
    }

    /**
     * «CAPÍTULO I» and, on the next line, «DENOMINACIÓN Y DOMICILIO»: the heading's title, when the
     * line is in capitals or right before an article.
     *
     * @return array{0: string|null, 1: int} title, lines taken by the heading
     */
    private function headingTitleBelow(int $index): array
    {
        [$next, $nextIndex] = $this->nextBodyLine($index);

        if ($next === null || $nextIndex === null || preg_match('/[:;,]$/u', $next) === 1 || count(preg_split('/\s+/u', $next) ?: []) > 12) {
            return [null, 1];
        }

        $beforeAnUnit = false;
        $count = count($this->lines);
        for ($after = $nextIndex + 1; $after < $count; $after++) {
            if ($this->lines[$after] !== '') {
                $beforeAnUnit = $this->isStructural($after);
                break;
            }
        }

        return $this->isInCapitals($next) || $beforeAnUnit
            ? [$this->withoutFullStop($next), $nextIndex - $index + 1]
            : [null, 1];
    }

    /**
     * An article or a disposition starting at the line.
     *
     * @return array{label: string, number: string|null, rest: string, disposition: string|null}|null
     */
    private function unit(string $line): ?array
    {
        if (preg_match('/^\p{Lu}/u', $line) !== 1) {
            return null;
        }

        $keywords = $this->internalRules ? 'art[íi]culo|art\.|norma|regla' : 'art[íi]culo|art\.';
        $article = '/^(?<keyword>'.$keywords.')\s*(?<number>\d{1,4}|'.self::WORDS.')'.self::MARK.'(?:\s*(?<suffix>bis|ter|qu[aá]ter|quinquies|sexies))?'.self::NUMBER_END.'(?<rest>.*)$/iu';
        if (preg_match($article, $line, $parts) === 1 && $this->startsAnew($parts['rest'], $parts['mark'])) {
            $number = ctype_digit($parts['number'])
                ? $parts['number']
                : mb_strtolower((string) preg_replace('/\s+/u', ' ', $parts['number']));
            if ($parts['suffix'] !== '') {
                $number .= ' '.mb_strtolower($parts['suffix']);
            }

            $name = self::ARTICLE_NAMES[mb_strtolower($parts['keyword'])] ?? 'Artículo';

            return ['label' => $name.' '.$number, 'number' => $number, 'rest' => $parts['rest'], 'disposition' => null];
        }

        $disposition = '/^disposici[óo]n\s+(?<kind>adicional|transitoria|derogatoria|final)(?:\s+(?<order>'.self::WORDS.'|\d{1,3}))?'.self::MARK.self::NUMBER_END.'(?<rest>.*)$/iu';
        if (preg_match($disposition, $line, $parts) === 1 && $this->startsAnew($parts['rest'], $parts['mark'])) {
            $kind = mb_strtolower($parts['kind']);
            $order = $parts['order'] === '' ? '' : ' '.mb_strtolower($parts['order']);

            return ['label' => 'Disposición '.$kind.$order, 'number' => null, 'rest' => $parts['rest'], 'disposition' => $kind];
        }

        if ($this->dispositions !== null) {
            $ordinal = '/^(?<order>'.self::WORDS.')'.self::MARK.'\s*[.:\-–—]+(?<rest>.*)$/iu';
            if (preg_match($ordinal, $line, $parts) === 1) {
                return ['label' => 'Disposición '.$this->dispositions.' '.mb_strtolower($parts['order']), 'number' => null, 'rest' => $parts['rest'], 'disposition' => $this->dispositions];
            }
        }

        return null;
    }

    /**
     * After the number comes nothing, a separator, or something in capitals («ARTÍCULO 7
     * DURACIÓN»); after an ordinal mark, anything not going on in lower case. Otherwise the line
     * mentions an article: «Artículo 13.2 de la ley…», «Art. 22 CE reconoce…», «Artículo 3º de…».
     */
    private function startsAnew(string $rest, string $mark): bool
    {
        if (preg_match('/^\.\d/u', $rest) === 1) {
            return false;
        }

        if (trim($rest) === '' || preg_match('/^\s*[.:\-–—]/u', $rest) === 1) {
            return true;
        }

        $text = ltrim($rest);

        return $mark !== '' ? preg_match('/^\P{Ll}/u', $text) === 1 : $this->isInCapitals($text);
    }

    private function isInCapitals(string $text): bool
    {
        return preg_match('/\p{L}/u', $text) === 1 && mb_strtoupper($text) === $text;
    }

    private function withoutFullStop(string $text): string
    {
        return rtrim(trim($text), '.');
    }

    /**
     * The text's lines, cleaned: Unix line breaks (line and paragraph separators too), no invisible
     * or format characters (byte order marks, soft hyphens, direction marks), every kind of space
     * as one plain space, trimmed.
     *
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        $text = str_replace(["\u{2028}", "\u{2029}"], "\n", $text);
        $text = LinkedPlainText::withoutInvisible($text);
        $text = (string) preg_replace('/\p{Cf}/u', '', $text);
        $text = (string) preg_replace('/[\t\p{Zs}]+/u', ' ', $text);

        return array_map(trim(...), explode("\n", $text));
    }

    /**
     * An article's lines as ArticleBody reads them: paragraphs apart by a blank line, each in one
     * line; consecutive list items one per line. Only the last line read is looked at to decide
     * whether the next one goes on with it, so long paragraphs cost no more than short ones.
     *
     * @param  list<string>  $lines
     */
    private function body(array $lines): string
    {
        /** @var list<array{item: bool, text: string}> $blocks */
        $blocks = [];
        $lastLine = null;

        foreach ($lines as $line) {
            if ($line === '') {
                $lastLine = null;

                continue;
            }

            if (preg_match(self::LIST_ITEM, $line) === 1) {
                $blocks[] = ['item' => true, 'text' => $line];
                $lastLine = $line;

                continue;
            }

            $last = array_key_last($blocks);
            if ($lastLine !== null && $last !== null && preg_match(self::SENTENCE_END, $lastLine) !== 1) {
                // A line cut by the page: the same paragraph or item goes on
                $blocks[$last]['text'] .= ' '.$line;
                $lastLine = $line;

                continue;
            }

            $blocks[] = ['item' => false, 'text' => $line];
            $lastLine = $line;
        }

        $body = '';
        $previous = null;
        foreach ($blocks as $block) {
            if ($previous !== null) {
                $body .= $previous['item'] && $block['item'] ? "\n" : "\n\n";
            }
            $body .= $block['text'];
            $previous = $block;
        }

        return $body;
    }
}
