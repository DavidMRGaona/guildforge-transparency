<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

/**
 * Tells a title («La Asamblea General», «Procedimiento para el préstamo de juegos») from a sentence
 * («La junta dirige la asociación») by its words, without a dictionary. A title is a noun with what
 * goes with it: a noun is never followed straight away by an article or by something that is not an
 * adjective. In doubt it answers that it is a sentence: a title left in the text is easy to see, a
 * sentence taken out of it is not.
 */
final class TitlePhrase
{
    /** Verbs a rule's text uses and a title never does; futures («podrán», «será») are found by their ending */
    private const array VERBS = [
        'es', 'son', 'está', 'están', 'tiene', 'tienen', 'puede', 'pueden', 'debe', 'deben', 'ha', 'han',
        'hay', 'se', 'queda', 'quedan', 'corresponde', 'corresponden', 'constituye', 'constituyen',
        'rige', 'rigen', 'podrá', 'podrán', 'deberá', 'deberán', 'será', 'serán',
    ];

    /** Verbs a long sentence may start with, and words that open a clause or a sentence */
    private const array SENTENCE_WORDS = [
        'carece', 'carecen', 'consta', 'constan', 'consiste', 'consisten', 'dispone', 'disponen', 'depende',
        'dependen', 'compete', 'competen', 'incumbe', 'incumben', 'existe', 'existen', 'procede', 'basta',
        'cabe', 'pertenece', 'pertenecen', 'actúa', 'actúan',
        'que', 'quien', 'quienes', 'cuando', 'si', 'donde', 'porque', 'aunque', 'mientras', 'lo', 'cualquier',
    ];

    private const array ARTICLES = ['el', 'la', 'los', 'las', 'un', 'una', 'unos', 'unas'];

    /** Words that go on with a phrase: a line ending or starting with one is not finished */
    private const array LINKS = [
        'de', 'del', 'y', 'e', 'o', 'u', 'ni', 'a', 'al', 'con', 'contra', 'para', 'por', 'en', 'sin',
        'sobre', 'entre', 'según', 'ante', 'bajo', 'desde', 'hasta', 'hacia', 'como',
    ];

    private const array DETERMINERS = ['su', 'sus', 'cada', 'todo', 'toda', 'todos', 'todas', 'ambos', 'ambas', 'este', 'esta', 'estos', 'estas'];

    /** Adjectives ending like a verb in the present («directiva», «vigente», «económica»), the rest of them being told by their ending */
    private const string ADJECTIVE = '/(?:iva|aria|oria|ada|(?<!u)ida|osa|[tsd]ora|nte|ble|[áéíóú]\p{L}{2,}[ae])$|^(?:mixta|directa|abierta|conjunta|nueva|alta|baja|media|primera|segunda|tercera|plena|previa|propia|interna|externa|electa|libre|joven)$/u';

    /** Without accents, as capitals are often written */
    private const string ADJECTIVE_IN_CAPITALS = '/(?:ica|ima)$/u';

    /**
     * Whether it has one of the verbs a rule's text uses.
     *
     * @param  list<string>  $words  in lower case, without quotes or brackets
     */
    public static function hasCommonVerb(array $words): bool
    {
        return array_any($words, static fn (string $word): bool => in_array($word, self::VERBS, true) || preg_match('/^\p{L}{2,}r(?:á|án)$/u', $word) === 1);
    }

    public static function isSentence(string $text): bool
    {
        $inCapitals = mb_strtoupper($text) === $text;
        $afterNoun = false;

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $written) {
            $bare = trim($written, '«»"“”(),.');
            $word = mb_strtolower($bare);

            if ($word === '') {
                continue;
            }

            if (self::hasCommonVerb([$word]) || in_array($word, self::SENTENCE_WORDS, true)) {
                return true;
            }

            if (in_array($word, self::ARTICLES, true) || $word === 'no') {
                if ($afterNoun) {
                    return true;
                }
            } elseif (in_array($word, self::LINKS, true) || in_array($word, self::DETERMINERS, true)) {
                $afterNoun = false;
            } else {
                // A capital in the middle of a phrase is a name's («Asamblea General»)
                $isName = ! $inCapitals && preg_match('/^\p{Lu}/u', $bare) === 1;
                if ($afterNoun && ! $isName && self::looksLikeAVerb($word, $inCapitals)) {
                    return true;
                }
                // An infinitive takes an article in a title too («Condiciones para reservar las salas»)
                $afterNoun = preg_match('/[,)]$/u', $written) !== 1 && preg_match('/\p{L}[aei]r$/u', $word) !== 1;
            }
        }

        return false;
    }

    /** The first line ends, or the second one starts, with a word that needs the other */
    public static function goesOn(string $first, string $second): bool
    {
        $before = explode(' ', mb_strtolower(trim($first)));
        $after = explode(' ', mb_strtolower(trim($second)));
        $last = end($before);

        return str_ends_with($last, ',')
            || in_array($last, [...self::LINKS, ...self::ARTICLES, ...self::DETERMINERS], true)
            || in_array($after[0], self::LINKS, true);
    }

    /** A word right after a noun, ending as the present or the past of a verb and not as an adjective */
    private static function looksLikeAVerb(string $word, bool $inCapitals): bool
    {
        if (preg_match('/(?:[ae]n?|[íú]an?|[óé])$/u', $word) !== 1) {
            return false;
        }

        return preg_match(self::ADJECTIVE, $word) !== 1
            && (! $inCapitals || preg_match(self::ADJECTIVE_IN_CAPITALS, $word) !== 1);
    }
}
