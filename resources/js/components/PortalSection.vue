<script setup lang="ts">
import HelpLink from '@/components/knowledge/HelpLink.vue';
import BlockUpdated from './BlockUpdated.vue';

/**
 * The frame every block of the portal shares: its heading, which names the section, the day it was
 * last updated when the server gave one, a line saying what it holds and the block itself.
 */
withDefaults(
    defineProps<{
        /** Id of the heading, unique in the page */
        headingId: string;
        title: string;
        intro?: string;
        updatedOn?: string;
        /** Id of the help guide about the block, when it has its own */
        guide?: string;
    }>(),
    { intro: undefined, updatedOn: undefined, guide: undefined }
);
</script>

<template>
    <section
        :aria-labelledby="headingId"
        class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <div class="flex items-center gap-2">
                <h2 :id="headingId" class="text-xl font-semibold tracking-tight text-base-primary">
                    {{ title }}
                </h2>
                <HelpLink v-if="guide" :guide="guide" />
            </div>
            <BlockUpdated v-if="updatedOn" :day="updatedOn" />
        </div>
        <p v-if="intro" class="mt-1 text-sm text-base-secondary">{{ intro }}</p>

        <slot />
    </section>
</template>
