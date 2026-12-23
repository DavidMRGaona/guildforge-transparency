import { fold } from './highlight';

/** Punctuation parts words, but for the signs a name can end with: neither "C++" nor "C#" is "C" */
function words(text: string): string[] {
    return fold(text)
        .split(/(?:(?![#*&@%])[\s\p{P}])+/u)
        .filter((word) => word !== '');
}

/**
 * Whether the name of a fee already says who it is for: it holds the whole kind of member, word by
 * word, whatever the case and the accents ("Cuota de socio regular" says "Regular", "Cuota
 * irregular" does not).
 */
export function labelSaysWho(label: string, memberType: string): boolean {
    const who = words(memberType);

    return who.length > 0 && ` ${words(label).join(' ')} `.includes(` ${who.join(' ')} `);
}
