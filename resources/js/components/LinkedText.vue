<script setup lang="ts">
import { computed } from 'vue';
import HighlightedText from './HighlightedText.vue';
import type { TextLines, TextSegment } from '../types/transparency';

/**
 * A plain text the board wrote, cut on the server into lines and pieces of text and links. Every
 * piece is drawn as text, never as HTML; a blank line starts a new paragraph, and links carry
 * `rel="nofollow ugc noopener"`. Only http/https addresses are linked, whatever the server sent.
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
    return segment.href !== null && WEB_ADDRESS.test(segment.href) ? segment.href : null;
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
                        rel="nofollow ugc noopener"
                        class="rounded-sm text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                        ><HighlightedText :text="segment.text" :terms="terms" /></a
                    ><HighlightedText v-else :text="segment.text" :terms="terms" />
                </template>
            </template>
        </p>
    </div>
</template>
