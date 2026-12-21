<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Rules\ArticleBody;
use Modules\Transparency\Domain\Rules\NumberingGap;
use Modules\Transparency\Domain\Rules\ParsedRuleText;
use Modules\Transparency\Domain\Rules\RuleTextParser;

/**
 * What the panel shows under the pasted text: how many articles were recognised, under which
 * headings, the start of each one's text, and what will not be kept. Every piece of the text is
 * escaped: it is shown as written, never as HTML.
 */
final class RuleTextPreview
{
    /** Characters of an article's text shown in the preview */
    private const int EXCERPT_LENGTH = 140;

    public static function for(?string $text, RuleKind $kind = RuleKind::Statutes): HtmlString
    {
        if ($text === null || trim($text) === '') {
            return new HtmlString('<p class="text-sm text-gray-500 dark:text-gray-400">'.e(self::text('empty')).'</p>');
        }

        try {
            $parsed = RuleTextParser::parse($text, $kind);
        } catch (RuleTextNotRecognisedException $exception) {
            return new HtmlString('<p class="text-sm font-medium text-danger-600 dark:text-danger-400">'.e($exception->reason->message()).'</p>');
        }

        return new HtmlString('<div class="space-y-3 text-sm">'.self::summary($parsed).self::warnings($parsed).self::outline($parsed).'</div>');
    }

    private static function summary(ParsedRuleText $parsed): string
    {
        $articles = trans_choice('transparency::messages.rules.preview.articles', count($parsed->articles), ['count' => count($parsed->articles)]);
        $headings = $parsed->headingCount();
        $summary = $headings === 0
            ? self::text('summary', ['articles' => $articles])
            : self::text('summary_with_headings', [
                'articles' => $articles,
                'headings' => trans_choice('transparency::messages.rules.preview.headings', $headings, ['count' => $headings]),
            ]);

        return '<p class="font-medium">'.e($summary).'</p>';
    }

    private static function warnings(ParsedRuleText $parsed): string
    {
        $warnings = [];

        foreach ($parsed->ignored as $place) {
            $lines = implode(' · ', array_map(static fn (string $line): string => '«'.mb_strimwidth($line, 0, 80, '…').'»', $place->lines));
            $more = $place->count > count($place->lines) ? ' '.self::text('more_lines', ['count' => $place->count - count($place->lines)]) : '';
            $where = $place->after === null ? self::text('ignored_at_start') : self::text('ignored_after', ['heading' => $place->after]);
            $warnings[] = $where.' '.$lines.$more;
        }
        if ($parsed->moreIgnoredLines > 0) {
            $warnings[] = self::text('more_ignored', ['count' => $parsed->moreIgnoredLines]);
        }
        if ($parsed->repeatedLabels !== []) {
            $warnings[] = self::text('repeated', ['labels' => implode(', ', $parsed->repeatedLabels)]);
        }
        if ($parsed->numberingGaps !== []) {
            $warnings[] = self::text('numbering', ['gaps' => implode(', ', array_map(
                static fn (NumberingGap $gap): string => self::text('numbering_gap', ['label' => $gap->label, 'after' => $gap->after]),
                $parsed->numberingGaps,
            ))]);
        }
        if ($parsed->longParagraphs !== []) {
            $warnings[] = self::text('long_paragraphs', ['labels' => implode(', ', $parsed->longParagraphs), 'max' => (string) Number::format(ArticleBody::MAX_BLOCK_LENGTH)]);
        }
        if ($parsed->emptyArticles !== []) {
            $warnings[] = self::text('empty_articles', ['labels' => implode(', ', $parsed->emptyArticles)]);
        }

        if ($warnings === []) {
            return '';
        }

        $items = implode('', array_map(static fn (string $warning): string => '<li>'.e($warning).'</li>', $warnings));

        return '<ul class="list-disc space-y-1 ps-5 text-warning-700 dark:text-warning-400">'.$items.'</ul>';
    }

    private static function outline(ParsedRuleText $parsed): string
    {
        $html = '';
        $previous = [];

        foreach ($parsed->articles as $article) {
            foreach ($article->headings as $level => $heading) {
                if (array_slice($previous, 0, $level + 1) !== array_slice($article->headings, 0, $level + 1)) {
                    $html .= '<li class="pt-2 font-semibold">'.e($heading).'</li>';
                }
            }
            $previous = $article->headings;

            $title = $article->title === null ? '' : ' · '.e($article->title);
            $excerpt = $article->body === '' ? '' : '<br><span class="text-gray-500 dark:text-gray-400">'.e(mb_strimwidth(str_replace("\n", ' ', $article->body), 0, self::EXCERPT_LENGTH, '…')).'</span>';
            $html .= '<li><span class="font-medium">'.e($article->label).'</span>'.$title.$excerpt.'</li>';
        }

        return '<ol class="space-y-1">'.$html.'</ol>';
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.rules.preview.'.$key, $replace);
    }
}
