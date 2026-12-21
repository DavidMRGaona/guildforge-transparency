<script setup lang="ts">
import { computed } from 'vue';
import { highlightPieces } from '../utils/highlight';

/**
 * A plain text with the words searched for marked, every piece drawn as text, never as HTML.
 * Without words it is the text as it is.
 */
const props = withDefaults(
    defineProps<{
        text: string;
        terms?: string[];
    }>(),
    { terms: () => [] }
);

const pieces = computed(() => highlightPieces(props.text, props.terms));
</script>

<template>
    <template v-for="(piece, index) in pieces" :key="index"
        ><mark v-if="piece.match" class="rounded-sm bg-primary-light text-base-primary">{{
            piece.text
        }}</mark
        ><template v-else>{{ piece.text }}</template></template
    >
</template>
