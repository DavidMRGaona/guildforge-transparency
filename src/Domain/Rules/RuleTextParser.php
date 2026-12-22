<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

use App\Domain\Text\LinkedPlainText;
use Illuminate\Support\Str;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleTextRefusal;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\VisibleText;

/**
 * Finds the structure of the statutes or the internal rules in a pasted text, the way they are
 * usually written in Spain. Each line is looked at on its own:
 *
 * - **Headings**: a line that starts with «Título», «Capítulo» or «Sección» and a number (Roman,
 *   Arabic or in words; «Título preliminar»), followed by nothing, a separator (`.`, `:`, `-`, `—`)
 *   and its title, or its title in capitals. A title may also come on the next line. «Capítulo II
 *   de la ley…» is body text. «Disposiciones transitorias» (and the other kinds) is a heading too.
 * - **Articles**: a line that starts with «Artículo», «Art.» or «Art» (with a capital; in the
 *   internal rules also «Norma» or «Regla») and its number (`7`, `7º`, `7.º`, `7 bis`, `primero`,
 *   `vigésimo primero`, `único`), then nothing, a separator, the ordinal mark or something in capitals.
 *   «Artículo 13.2 de la ley…», «Art 22 CE reconoce…» and «Artículo 3º de la ley…» mention an
 *   article: they are text, and so is any line under one of the text left hanging («según el»).
 *   «Disposición adicional primera» (and the other kinds), and «Primera.», «Segunda.»… under a
 *   plural heading of dispositions, are units of their own too. A plain numbering («1. Socios») is
 *   never taken for one: list items are written that way.
 * - **Titles**: a short phrase after the number, on the same line or the next one, followed by
 *   text that does not go on in lower case: at most MAX_TITLE_WORDS words, MAX_TITLE_WORDS_WITH_STOP
 *   when it ends in a full stop, and never with a verb («Podrán ser socios…» is text) nor, ending
 *   in a full stop, starting like a sentence («En caso de…»). Alone on the article's line and with
 *   a text below that starts anew, a longer phrase, or one that starts with «el» or «la» («La
 *   Asamblea General.»), is a title too unless TitlePhrase finds a sentence in it or, with no full
 *   stop, the page may have cut the line there.
 * - **Titles in capitals cut in two lines**, of articles and headings, are joined when the second
 *   line is in capitals too, its words go on with those of the first one and it holds no sentence.
 * - **Text**: lines cut by the page it came from are joined again; a line ending in `.`, `:`, `;`,
 *   `!` or `?` ends its paragraph, and so does a blank line, unless it is the page's: the sentence
 *   was left hanging, or its line full, and goes on in lower case. Lines starting with `-`, `•`,
 *   `a)`, `1.`, `1-`, `i)`… are list items. So are, among bullets, those starting with the «o» word
 *   processors use for the second level; it keeps its «o», and in doubt it is the conjunction. A
 *   bullet alone on its line goes with the text below. The result is written back as ArticleBody
 *   reads it.
 *
 * No word is ever lost: lines before the first article and between a heading and the next article,
 * and headings with no article under them, are left out and reported, with the place they were in,
 * so the preview can show them.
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

    /** Of a phrase alone on the article's line, or in capitals and cut in two */
    public const int MAX_TITLE_WORDS_ALONE = 16;

    public const int MAX_TITLE_LENGTH = 150;

    /** Places with ignored text kept for the preview, and lines of each */
    public const int IGNORED_PLACES_SHOWN = 5;

    public const int IGNORED_LINES_SHOWN = 3;

    /** Longest line that can be a heading */
    private const int MAX_HEADING_LENGTH = 200;

    /** A line in capitals this long may have been cut by the page before an adjective */
    private const int MIN_CUT_LINE_LENGTH = 30;

    /** Part of the page's width that a line cut by it always fills: letters are not all as wide */
    private const float FULL_LINE = 0.85;

    /** The same for a line in capitals, whose letters are wider and larger */
    private const float FULL_LINE_IN_CAPITALS = 0.6;

    /** Lines wider than nearly all the others say nothing of the page's width: an address, a table */
    private const float WIDEST_LINES_LEFT_OUT = 0.05;

    /** Ordinal numbers in words, masculine or feminine: «primero», «decimotercera», «vigésimo primero», «único» */
    private const string WORDS = '(?:(?:d[ée]cim|vig[ée]sim|trig[ée]sim|cuadrag[ée]sim|quincuag[ée]sim)[oa]\s?)?(?:primer[oa]?|segund[oa]|tercer[oa]?|cuart[oa]|quint[oa]|sext[oa]|s[ée]ptim[oa]|octav[oa]|noven[oa])|(?:d[ée]cim|und[ée]cim|duod[ée]cim|vig[ée]sim|trig[ée]sim|cuadrag[ée]sim|quincuag[ée]sim|[úu]nic)[oa]';

    /** «º», «.º», «ª», «°» after a number */
    private const string MARK = '(?<mark>\s?\.?\s?[ºª°])?';

    /** Where a number ends */
    private const string NUMBER_END = '(?=$|[\s.,:;\-–—)])';

    private const string SEPARATORS = '/^[\s.:\-–—]+/u';

    private const string LIST_ITEM = '/^(?:[-•*–·]\s+|(?:\p{L}|\d{1,2}|[ivx]{1,5})[).]\s+|\p{L}\.[-–]\s+|\d{1,2}\.\s?[-–]\s+|\d{1,2}[-–]\s+(?!\d)|\d{1,2}\.?\s?[ºª°]\.?[-–]?\s+)/iu';

    private const string LONE_BULLET = '/^[-•*–·]$/u';

    /** The item of a list of bullets, of either level */
    private const string BULLET = '/^[-•*–·o]\s/u';

    /** What may be an «o» used as a bullet, or the conjunction before a name */
    private const string BULLET_O = '/^o\s+[«"“¿¡]?\p{Lu}/u';

    /** A text that starts with a capital, as the item of a list or not */
    private const string STARTS_WITH_CAPITAL = '/^[«"“¿¡(]*\p{Lu}/u';

    private const string SENTENCE_END = '/[.:;!?…]["»”’)]*$/u';

    /** First words of a sentence, never of a title ending in a full stop */
    private const array SENTENCE_STARTS = [
        'el', 'la', 'los', 'las', 'lo', 'un', 'una', 'unos', 'unas', 'se', 'en', 'para', 'por', 'con',
        'cuando', 'si', 'todo', 'toda', 'todos', 'todas', 'ningún', 'ninguna', 'cada', 'este', 'esta',
        'estos', 'estas', 'su', 'sus', 'no', 'quien', 'quienes',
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

    /** @var list<array{level: int, text: string, after: string|null, used: bool}> */
    private array $headings = [];

    /** Kind of the plural heading of dispositions in force («transitoria»), if any */
    private ?string $dispositions = null;

    /** @var array{headings: list<string>, label: string, number: string|null, title: string|null, lines: list<string>}|null */
    private ?array $current = null;

    /** The line of the article being read */
    private int $openedAt = 0;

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

    /** Characters of a full line of the page it came from, as far as the text tells */
    private readonly int $width;

    /** Some of its sentences go on in the next line, as copied from a page */
    private readonly bool $isCutByThePage;

    /**
     * @param  list<string>  $lines
     * @param  bool  $internalRules  «Norma» and «Regla» are articles too
     */
    private function __construct(private readonly array $lines, private readonly bool $internalRules)
    {
        $this->width = $this->widthOf($lines);
        $this->isCutByThePage = $this->hasCutSentences();
    }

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

            // «…según el» and, below, «Artículo 7…»: the sentence goes on, nothing starts there
            $goesOn = $this->mayBeMentioned($index);

            $heading = $goesOn ? null : $this->heading($index);
            if ($heading !== null) {
                $this->close();
                $this->leaveHeadings($heading['level']);
                $this->headings[] = ['level' => $heading['level'], 'text' => $heading['text'], 'after' => $this->articles === [] ? $this->place : array_last($this->articles)->label, 'used' => false];
                $this->dispositions = $heading['dispositions'];
                $this->place = $heading['text'];
                $this->ignoring = false;
                $index += $heading['lines'];

                continue;
            }

            $unit = $goesOn ? null : $this->unit($line);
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
        $this->leaveHeadings(0);

        if ($this->articles === []) {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::NoArticles);
        }

        $empty = [];
        foreach ($this->articles as $article) {
            if (! VisibleText::isIn($article->body)) {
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

    /** The text of the article being read stops above the line where the mention of an article would go */
    private function mayBeMentioned(int $index): bool
    {
        if ($this->current === null || $this->current['lines'] === []) {
            return false;
        }

        $above = $index - 1;
        while ($above > $this->openedAt && $this->lines[$above] === '') {
            $above--;
        }

        // On the article's own line it may be a title cut short («ART 1. USO DE»), not a sentence
        return TitlePhrase::mayMentionBelow($this->lines[$above], $above === $index - 1)
            && ($above > $this->openedAt || TitlePhrase::isSentence($this->current['lines'][0]));
    }

    /**
     * Closes the headings from a level on. One with no article under it would be nowhere: it is
     * reported, unless the text left out below it names it.
     */
    private function leaveHeadings(int $level): void
    {
        $unused = [];
        $after = null;

        foreach ($this->headings as $heading) {
            if ($heading['level'] < $level || $heading['used']) {
                continue;
            }
            if ($unused === []) {
                $after = $heading['after'];
            }
            $unused[] = $heading['text'];
        }

        if ($unused !== []) {
            $this->ignored[] = ['after' => $after, 'lines' => $unused];
            $this->ignoring = false;
        }

        $this->headings = array_values(array_filter($this->headings, static fn (array $open): bool => $open['level'] < $level));
    }

    private function ignore(string $line): void
    {
        $last = array_key_last($this->ignored);

        if ($this->ignoring && $last !== null) {
            $this->ignored[$last]['lines'][] = $line;

            return;
        }

        // The place names the heading the line is under
        $under = array_key_last($this->headings);
        if ($under !== null) {
            $this->headings[$under]['used'] = true;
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
                $this->leaveHeadings(0);
                $this->dispositions = null;
            }
        } elseif ($unit['number'] !== null) {
            $this->dispositions = null;
        }

        $this->headings = array_map(static fn (array $open): array => [...$open, 'used' => true], $this->headings);

        [$title, $body, $taken] = $this->titleAndText($unit['rest'], $index);
        $this->openedAt = $index;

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

        if (count($this->articles) > self::MAX_ARTICLES) {
            throw new RuleTextNotRecognisedException(RuleTextRefusal::TooManyArticles);
        }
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
                $joined = $this->titleInTwoLines($next, $nextIndex);
                if ($joined !== null) {
                    return [$this->withoutFullStop($joined), null, $nextIndex - $index + 1];
                }
                if ($this->isTitle($next, $following)) {
                    return [$this->withoutFullStop($next), null, $nextIndex - $index];
                }
            }

            return [null, null, 0];
        }

        if (preg_match('/^(?<title>[^.]+\.)\s+(?<text>\S.*)$/u', $rest, $parts) === 1 && $this->isTitle($parts['title'], $parts['text'])) {
            return [$this->withoutFullStop($parts['title']), $parts['text'], 0];
        }

        $joined = $this->titleInTwoLines($rest, $index);
        if ($joined !== null) {
            return [$this->withoutFullStop($joined), null, 1];
        }

        if ($this->isTitle($rest, $next, $this->lines[$index])) {
            return [$this->withoutFullStop($rest), null, 0];
        }

        return [null, $rest, 0];
    }

    /**
     * An article's title in capitals whose end is on the line below; it needs a text after it,
     * unless the first line was left hanging.
     */
    private function titleInTwoLines(string $first, int $index): ?string
    {
        $joined = $this->joinedCapitals($first, $index);
        if ($joined === null) {
            return null;
        }

        [$following] = $this->nextBodyLine($index + 1);

        if ($following === null) {
            return TitlePhrase::isLeftHanging($first) ? $joined : null;
        }

        return $this->isTitle($joined, $following, $this->lines[$index + 1]) ? $joined : null;
    }

    /**
     * A title in capitals and the line right below, also in capitals, when its words go on there:
     * a word of one line needs the other, or the page left out an adjective. A third line in
     * capitals is a text written that way, not a title. In doubt they are not joined.
     */
    private function joinedCapitals(string $first, int $index): ?string
    {
        $second = $this->lines[$index + 1] ?? '';
        $third = $this->lines[$index + 2] ?? '';

        if (! $this->isInCapitals($first) || ! $this->isCapitalsText($index + 1) || ($third !== '' && $this->isCapitalsText($index + 2))) {
            return null;
        }

        if (preg_match(self::SENTENCE_END, $first) === 1 || preg_match('/:|[;,]$/u', $second) === 1) {
            return null;
        }

        $isCut = mb_strlen($this->lines[$index]) >= self::MIN_CUT_LINE_LENGTH
            && TitlePhrase::startsWithAdjective($second)
            && ! $this->hasRoomFor($second, $this->lines[$index], self::FULL_LINE_IN_CAPITALS);

        if (! $isCut && ! TitlePhrase::goesOn($first, $second)) {
            return null;
        }

        $joined = $first.' '.$second;

        return mb_strlen($joined) <= self::MAX_TITLE_LENGTH
            && count(explode(' ', $joined)) <= self::MAX_TITLE_WORDS_ALONE
            && ! TitlePhrase::isSentence($joined) ? $joined : null;
    }

    /** A line of text in capitals: not a heading, another article nor the item of a list */
    private function isCapitalsText(int $index): bool
    {
        $line = $this->lines[$index] ?? '';

        return $this->isInCapitals($line) && preg_match(self::LIST_ITEM, $line) !== 1 && ! $this->isStructural($index);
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

    /**
     * @param  string|null  $line  the line it ends, when nothing else is on the article's line
     */
    private function isTitle(string $candidate, ?string $following, ?string $line = null): bool
    {
        // A title is followed by text that starts anew (a list's «a)» does), not by the rest of its own sentence
        if ($following === null) {
            return false;
        }

        $isInLowerCase = preg_match('/^\p{Ll}/u', $following) === 1;
        if ($isInLowerCase && preg_match(self::LIST_ITEM, $following) !== 1) {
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

        if (TitlePhrase::hasCommonVerb($words) || ($this->isInCapitals($title) && TitlePhrase::hasVerbInCapitals($title))) {
            return false;
        }

        // «Los socios pierden su condición» and, below, «a) por renuncia»: the list ends the sentence
        if ($isInLowerCase && TitlePhrase::isSentence($title)) {
            return false;
        }

        $firstWord = $words[0] ?? '';
        $isShort = count($words) <= ($endsWithFullStop ? self::MAX_TITLE_WORDS_WITH_STOP : self::MAX_TITLE_WORDS);
        if ($isShort && (! $endsWithFullStop || ! in_array($firstWord, self::SENTENCE_STARTS, true))) {
            return true;
        }

        // Without a full stop a long line may be a text cut by the page, but not in capitals over one
        // that is not, nor when whoever wrote it broke it there
        return $line !== null
            && count($words) <= self::MAX_TITLE_WORDS_ALONE
            && (in_array($firstWord, ['el', 'la', 'los', 'las'], true) || ! in_array($firstWord, self::SENTENCE_STARTS, true))
            && ! TitlePhrase::startsLikeASentence($firstWord)
            && ($endsWithFullStop || ($this->isInCapitals($title) && ! $this->isInCapitals($following)) || $this->isBrokenOnPurpose($line, $following))
            && preg_match(self::STARTS_WITH_CAPITAL, (string) preg_replace(self::LIST_ITEM, '', $following)) === 1
            && ! TitlePhrase::isSentence($title);
    }

    /**
     * The line was broken by whoever wrote it, not by the page: it is not left hanging, and either
     * the text has no sentence cut in two or the next word had room in the line. One word and a
     * stop below («la Junta⏎Directiva. Se renueva…») is the end of the line above.
     */
    private function isBrokenOnPurpose(string $line, string $following): bool
    {
        if (TitlePhrase::goesOn($line, '') || preg_match('/^\p{L}+[.,;:]/u', $following) === 1) {
            return false;
        }

        return ! $this->isCutByThePage || $this->hasRoomFor($following, $line);
    }

    /** The first word of a text fitted at the end of the line: the page did not cut it there */
    private function hasRoomFor(string $following, string $line, float $full = self::FULL_LINE): bool
    {
        return mb_strlen($line) + 1 + mb_strlen(explode(' ', $following)[0]) <= $this->width * $full;
    }

    /**
     * @param  list<string>  $lines
     */
    private function widthOf(array $lines): int
    {
        // An address is never cut, so its line may be of any width
        $lengths = array_filter(array_map(static fn (string $line): int => mb_strlen((string) preg_replace('/\S{40,}/u', '', $line)), $lines));
        sort($lengths);

        return $lengths === [] ? 0 : $lengths[(int) ceil((count($lengths) - 1) * (1 - self::WIDEST_LINES_LEFT_OUT))];
    }

    private function hasCutSentences(): bool
    {
        foreach ($this->lines as $index => $line) {
            $next = $this->lines[$index + 1] ?? '';

            if ($line !== '' && preg_match(self::SENTENCE_END, $line) !== 1
                && preg_match('/^\p{Ll}/u', $next) === 1 && preg_match(self::LIST_ITEM, $next) !== 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * A heading starting at the given line.
     *
     * @param  bool  $titleBelow  whether a title on the next line, or its end, may be taken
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
            [$title, $taken] = $this->headingTitle(trim((string) preg_replace(self::SEPARATORS, '', $rest)), $index, $titleBelow);
        } elseif ($this->isInCapitals($rest)) {
            [$title, $taken] = $this->headingTitle(trim($rest), $index, $titleBelow);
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
     * @return array{0: string, 1: int} the title, with its end when it is on the next line, and the lines taken by the heading
     */
    private function headingTitle(string $title, int $index, bool $titleBelow): array
    {
        $joined = $titleBelow ? $this->joinedCapitals($title, $index) : null;

        return [$this->withoutFullStop($joined ?? $title), $joined === null ? 1 : 2];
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

        if (! $this->isInCapitals($next) && ! $beforeAnUnit) {
            return [null, 1];
        }

        [$title, $taken] = $this->headingTitle($next, $nextIndex, true);

        return [$title, $nextIndex - $index + $taken];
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

        $keywords = $this->internalRules ? 'art[íi]culo|art\.|art(?=[\s\d])|norma|regla' : 'art[íi]culo|art\.|art(?=[\s\d])';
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
     * mentions an article: «Artículo 13.2 de la ley…», «Art 22 CE reconoce…», «Artículo 3º de…».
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
     * The text's lines, cleaned: Unix line breaks (line and paragraph separators and page breaks
     * too; a page break adds no blank line, and takes those around it when a sentence goes on in
     * lower case after it), no invisible
     * or format characters (byte order marks, soft hyphens, direction marks), every kind of space
     * as one plain space, trimmed.
     *
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        $text = str_replace(["\u{2028}", "\u{2029}"], "\n", $text);
        $text = (string) preg_replace('/(?<=[^\s.:;!?…»"”’)])[^\S\f]*+\f\s*+(?=\p{Ll})/u', "\n", $text);
        $text = (string) preg_replace('/(?:\r?\n)?\f/', "\n", $text);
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
        $afterBlank = false;
        $loneBullet = null;
        $bulletsO = $this->bulletsO($lines);

        foreach ($lines as $index => $line) {
            if ($line === '') {
                $afterBlank = true;

                continue;
            }

            if ($afterBlank && ($lastLine === null || ! $this->goesOnAfterBlank($lastLine, $line))) {
                $lastLine = null;
            }
            $afterBlank = false;

            // A dash between two words of a sentence is not a bullet
            $isApart = $lastLine === null || preg_match(self::SENTENCE_END, $lastLine) === 1 || $this->isAmongBullets($blocks);
            if (preg_match(self::LONE_BULLET, $line) === 1 && ($isApart || ($lines[$index + 1] ?? '') === '')) {
                $loneBullet = $line;
                $lastLine = null;

                continue;
            }

            if ($loneBullet !== null) {
                $line = preg_match(self::LIST_ITEM, $line) === 1 ? $line : $loneBullet.' '.$line;
                $loneBullet = null;
            }

            if (preg_match(self::LIST_ITEM, $line) === 1 || (isset($bulletsO[$index]) && $this->isAmongBullets($blocks))) {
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

    /**
     * The lines whose «o» is a bullet and not the conjunction, which the page may leave at the start
     * of a line before a name («el Presidente⏎o Vicepresidente»). After a finished line it is one;
     * after another, only when the «o» had room in it and the item above has two of them at least.
     *
     * @param  list<string>  $lines
     * @return array<int, true>
     */
    private function bulletsO(array $lines): array
    {
        $item = 0;
        $items = [];
        $previous = '';
        $candidates = [];

        foreach ($lines as $index => $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match(self::BULLET_O, $line) === 1) {
                $candidates[$index] = ['item' => $item, 'previous' => $previous];
                $items[$item] = ($items[$item] ?? 0) + 1;
            } elseif (preg_match(self::LONE_BULLET, $line) === 1 || preg_match(self::LIST_ITEM, $line) === 1) {
                $item++;
            }
            $previous = $line;
        }

        $areBullets = array_filter($candidates, fn (array $candidate): bool => preg_match(self::SENTENCE_END, $candidate['previous']) === 1
            || ($items[$candidate['item']] > 1 && $this->hasRoomFor('o', $candidate['previous'])));

        return array_map(static fn (): true => true, $areBullets);
    }

    /**
     * Whether a sentence goes on after a blank line, which a page leaves in the middle of one: it
     * was not finished, it goes on in lower case, and its last word needs the next one or the page
     * cut its line for lack of room.
     */
    private function goesOnAfterBlank(string $last, string $next): bool
    {
        return preg_match(self::SENTENCE_END, $last) !== 1
            && preg_match('/^\p{Ll}/u', $next) === 1
            && (TitlePhrase::isLeftHanging($last) || ($this->isCutByThePage && ! $this->hasRoomFor($next, $last)));
    }

    /**
     * @param  list<array{item: bool, text: string}>  $blocks
     */
    private function isAmongBullets(array $blocks): bool
    {
        $last = array_key_last($blocks);

        return $last !== null && $blocks[$last]['item'] && preg_match(self::BULLET, $blocks[$last]['text']) === 1;
    }
}
