import { describe, expect, it } from 'vitest';

const sources = import.meta.glob<string>('../../resources/js/**/*.{vue,ts}', {
    query: '?raw',
    import: 'default',
    eager: true,
});

/**
 * The module's sheet refers to the palette without emitting it (`theme(reference)`), so only the
 * colours the core defines exist in the page: with Tailwind's own ones a background is lost in dark
 * mode and its text cannot be read, and `divide-default` draws the line in the text's colour.
 */
describe('Colours of the site', () => {
    const palette =
        /\b(?:bg|text|border|ring|divide|from|to|via)-(?:amber|yellow|orange|red|rose|green|emerald|blue|sky|gray|stone|zinc|slate)-\d+/;

    it.each(Object.entries(sources))('%s uses only the core’s colours', (_file, source) => {
        expect(source.match(palette)?.[0]).toBeUndefined();
        expect(source).not.toContain('divide-default');
    });
});
