<script setup lang="ts">
import { computed } from 'vue';
import HighlightedText from './HighlightedText.vue';
import type { TextLines, TextSegment } from '../types/transparency';

/**
 * A plain text the board wrote, cut on the server into lines and pieces of text and links. Every
 * piece is drawn as text, never as HTML; a blank line starts a new paragraph. Only http/https
 * addresses, which carry `rel="nofollow ugc noopener"`, and paths of this site are linked, whatever
 * the server sent. A path is a plain link: it may lead to a file or to the panel, not only to a page.
 * The words of a search, when given, are marked wherever they appear.
 */
const props = withDefaults(
    defineProps<{
        lines: TextLines;
        terms?: string[];
    }>(),
    { terms: () => [] }
);

const WEB_ADDRESS = /^https?:\/\//i;
/**
 * A single bar first: the browser reads `//host` and `/\host` as another site, and drops the control
 * characters written between the bars
 */
const SITE_PATH = /^\/(?!\/)[^\\\p{Cc}]*$/u;

/** Paragraphs split at the blank lines, each a list of lines */
const paragraphs = computed<TextLines[]>(() => {
    const result: TextLines[] = [];
    let current: TextLines = [];

    for (const line of props.lines) {
        if (line.length === 0) {
            if (current.length > 0) {
                result.push(current);
            }
            current = [];
            continue;
        }
        current.push(line);
    }

    if (current.length > 0) {
        result.push(current);
    }

    return result;
});

function linkOf(segment: TextSegment): string | null {
    const { href } = segment;

    return href !== null && (WEB_ADDRESS.test(href) || SITE_PATH.test(href)) ? href : null;
}

/** Whoever wrote it does not answer for another site; the site's own pages need no warning */
function relOf(segment: TextSegment): string | undefined {
    return SITE_PATH.test(segment.href ?? '') ? undefined : 'nofollow ugc noopener';
}
</script>

<template>
    <div class="space-y-4">
        <p v-for="(paragraph, paragraphIndex) in paragraphs" :key="paragraphIndex">
            <template v-for="(line, lineIndex) in paragraph" :key="lineIndex">
                <br v-if="lineIndex > 0" />
                <template v-for="(segment, segmentIndex) in line" :key="segmentIndex">
                    <a
                        v-if="linkOf(segment)"
                        :href="linkOf(segment) ?? undefined"
                        :rel="relOf(segment)"
                        class="rounded-sm text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                        ><HighlightedText :text="segment.text" :terms="terms" /></a
                    ><HighlightedText v-else :text="segment.text" :terms="terms" />
                </template>
            </template>
        </p>
    </div>
</template>
