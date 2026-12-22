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
        'fue', 'fueron', 'somos', 'vela',
        'que', 'quien', 'quienes', 'cuando', 'si', 'donde', 'porque', 'aunque', 'mientras', 'lo', 'cualquier',
    ];

    /** «está» and «están» as capitals often have them */
    private const array UNACCENTED_VERBS = ['esta', 'estan'];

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
        $written = preg_split('/\s+/u', trim($text)) ?: [];
        $words = self::words($written);
        $afterNoun = false;

        foreach ($words as $index => $word) {
            if ($word === '') {
                continue;
            }

            if (self::hasCommonVerb([$word]) || in_array($word, self::SENTENCE_WORDS, true)) {
                return true;
            }

            if ($afterNoun && (in_array($word, self::ARTICLES, true) || in_array($word, ['no', ...self::UNACCENTED_VERBS], true))) {
                return true;
            }

            if (in_array($word, self::LINKS, true) || in_array($word, self::DETERMINERS, true)) {
                $afterNoun = false;
            } elseif (! in_array($word, self::ARTICLES, true) && $word !== 'no') {
                // A capital in the middle of a phrase is a name's («Asamblea General»)
                $isName = ! $inCapitals && preg_match('/^[^\p{L}]*\p{Lu}/u', $written[$index]) === 1;
                if ($afterNoun && ! $isName && self::looksLikeAVerb($word, $inCapitals, self::hasObject($words, $index))) {
                    return true;
                }
                // An infinitive takes an article in a title too («Condiciones para reservar las salas»)
                $afterNoun = preg_match('/[,)]$/u', $written[$index]) !== 1 && preg_match('/\p{L}[aei]r$/u', $word) !== 1;
            }
        }

        return false;
    }

    /**
     * Verbs that only capitals hide, written without their accent: «LA JUNTA ESTA FORMADA POR…»,
     * «LA JUNTA COMUNICA A LOS SOCIOS…».
     */
    public static function hasVerbInCapitals(string $text): bool
    {
        $words = self::words(preg_split('/\s+/u', trim($text)) ?: []);

        foreach ($words as $index => $word) {
            $previous = $words[$index - 1] ?? '';
            if ($previous === '' || self::isParticle($previous)) {
                continue;
            }
            if (in_array($word, self::UNACCENTED_VERBS, true) || (preg_match(self::ADJECTIVE_IN_CAPITALS, $word) === 1 && self::hasObject($words, $index))) {
                return true;
            }
        }

        return false;
    }

    /** With no verb either, but never the start of a title: «En caso de…», «Prohibido fumar…» */
    public static function startsLikeASentence(string $word): bool
    {
        return (in_array($word, self::LINKS, true) && ! in_array($word, ['de', 'del'], true))
            || preg_match('/^(?:prohibid|obligatori)[oa]s?$/u', $word) === 1;
    }

    /** The line stops at a word that needs the next one: a preposition, a conjunction or an article */
    public static function isLeftHanging(string $line): bool
    {
        $words = explode(' ', trim($line));
        $last = end($words);

        // «Grupo A» ends there
        return ! in_array($last, ['A', 'E', 'O', 'U'], true)
            && in_array(mb_strtolower($last), [...self::LINKS, ...self::ARTICLES], true);
    }

    /**
     * The line may go on with the mention of an article right below: «según el», «EN EL», «el 5 y».
     * Only the words that come before one, since whoever forgot the end of a text may leave it at
     * any other («como dice la letra a»), and then what comes next is a real article.
     *
     * @param  bool  $rightBelow  there is no blank line between them
     */
    public static function mayMentionBelow(string $line, bool $rightBelow): bool
    {
        $words = explode(' ', trim($line));
        $last = end($words);

        return in_array(mb_strtolower($last), ['el', 'del', 'al', 'los', 'la', 'las', 'según'], true)
            || ($rightBelow && in_array($last, ['y', 'Y', 'o'], true));
    }

    /** The first line of a title ends, or the second one starts, with a word that needs the other */
    public static function goesOn(string $first, string $second): bool
    {
        $before = explode(' ', mb_strtolower(trim($first)));
        $after = explode(' ', mb_strtolower(trim($second)));
        $last = end($before);

        return str_ends_with($last, ',')
            || self::isParticle($last)
            || in_array($after[0], ['de', 'del', 'y', 'e', 'o', 'u'], true);
    }

    /** «PARTICIPANTES», «COMUNES»: it goes with a noun written before it */
    public static function startsWithAdjective(string $line): bool
    {
        return preg_match('/^\p{L}+/u', $line, $first) === 1
            && preg_match('/(?:(?:nte|ble|iv[oa]|ordinari[oa])s?)$|^(?:com[uú]n(?:es)?|general(?:es)?|social(?:es)?)$/u', mb_strtolower($first[0])) === 1;
    }

    /**
     * @param  list<string>  $written
     * @return list<string>
     */
    private static function words(array $written): array
    {
        return array_map(static fn (string $word): string => mb_strtolower(trim($word, '«»"“”(),.')), $written);
    }

    private static function isParticle(string $word): bool
    {
        return in_array($word, self::LINKS, true) || in_array($word, self::ARTICLES, true) || in_array($word, self::DETERMINERS, true);
    }

    /**
     * «a la junta», «al presidente» right after the word: whom a verb is done to.
     *
     * @param  list<string>  $words
     */
    private static function hasObject(array $words, int $index): bool
    {
        $next = $words[$index + 1] ?? '';

        return $next === 'al' || ($next === 'a' && in_array($words[$index + 2] ?? '', self::ARTICLES, true));
    }

    /** A word right after a noun, ending as the present or the past of a verb and not as an adjective */
    private static function looksLikeAVerb(string $word, bool $inCapitals, bool $hasObject): bool
    {
        if (preg_match('/(?:[ae]n?|[íú]an?|[óé])$/u', $word) !== 1) {
            return false;
        }

        // «La comisión asesora» is a title, «La comisión asesora a la junta» is not
        if ($hasObject && preg_match('/(?:ora|iva|ica|ima)$/u', $word) === 1) {
            return true;
        }

        return preg_match(self::ADJECTIVE, $word) !== 1
            && (! $inCapitals || preg_match(self::ADJECTIVE_IN_CAPITALS, $word) !== 1);
    }
}
