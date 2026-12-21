<script setup lang="ts">
import LinkedText from './LinkedText.vue';
import type { ArticleBlock } from '../types/transparency';

/**
 * An article's text as the server cut it: paragraphs and simple lists, every piece drawn as text
 * (links only for http/https, through LinkedText). A list item keeps its own marker («a)», «1.»),
 * since articles are quoted by it; items without one get a bullet. The words of a search, when
 * given, are marked.
 */
withDefaults(
    defineProps<{
        blocks: ArticleBlock[];
        terms?: string[];
    }>(),
    { terms: () => [] }
);
</script>

<template>
    <div class="space-y-3 text-base leading-relaxed text-base-secondary">
        <template v-for="(block, blockIndex) in blocks" :key="blockIndex">
            <LinkedText
                v-if="block.type === 'paragraph'"
                :lines="block.lines"
                :terms="terms"
                class="break-words"
            />
            <ul v-else class="space-y-1.5">
                <li v-for="(item, itemIndex) in block.items" :key="itemIndex" class="flex gap-2">
                    <span
                        class="shrink-0 font-medium text-base-primary"
                        :aria-hidden="item.marker === null ? 'true' : undefined"
                        >{{ item.marker ?? '•' }}</span
                    >
                    <LinkedText :lines="item.lines" :terms="terms" class="min-w-0 break-words" />
                </li>
            </ul>
        </template>
    </div>
</template>
