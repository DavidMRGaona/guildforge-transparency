<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import FoldMark from './FoldMark.vue';
import type { SentItem } from '../types/transparency';

/**
 * Something the member sent to the board (a request, a proposal for the agenda), as a row: what it
 * was, when and how it stands and, folded under it, the rest with the board's written answer. It is
 * the browser's own disclosure (`details`), so it opens with the keyboard and is announced as folded
 * or not. With nothing more to read it is a plain row. Everything is plain text, drawn as text
 * (never HTML).
 */
const props = defineProps<{
    item: SentItem;
    /** Whether it starts open */
    open?: boolean;
    /** Prefix of the test ids of its parts */
    testid: string;
}>();

const { t } = useI18n();

const hasMore = computed(() => !!props.item.text || !!props.item.response);

const toneClasses = {
    waiting: 'bg-warning-bg text-base-primary',
    yes: 'bg-success-bg text-base-primary',
    no: 'bg-error-bg text-base-primary',
} as const;
</script>

<template>
    <li :data-testid="testid">
        <component
            :is="hasMore ? 'details' : 'div'"
            :open="hasMore ? open : undefined"
            class="group"
        >
            <component
                :is="hasMore ? 'summary' : 'div'"
                class="flex items-start justify-between gap-4 px-4 py-3"
                :class="{
                    'cursor-pointer list-none rounded-md hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 [&::-webkit-details-marker]:hidden':
                        hasMore,
                }"
            >
                <span class="min-w-0">
                    <!--
                        Whole once open, or always when there is nothing to open. Cut only while folded,
                        never cut and then undone: the core's own utilities beat the module's
                    -->
                    <span
                        class="break-words font-medium text-base-primary"
                        :class="{ 'group-not-open:line-clamp-2': hasMore }"
                        :data-testid="`${testid}-title`"
                        >{{ item.title }}</span
                    >
                    {{ ' ' /* or a screen reader joins the title and the day */ }}
                    <span class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span
                            class="text-sm text-base-secondary"
                            :data-testid="`${testid}-details`"
                            >{{ item.details }}</span
                        >
                        {{ ' ' }}
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="toneClasses[item.tone]"
                            :data-testid="`${testid}-status`"
                            >{{ item.status }}</span
                        >
                    </span>
                </span>
                <FoldMark v-if="hasMore" class="mt-0.5" />
            </component>

            <div v-if="hasMore" class="space-y-3 px-4 pb-4 pt-1">
                <p
                    v-if="item.text"
                    class="whitespace-pre-line break-words text-base text-base-secondary"
                    :data-testid="`${testid}-text`"
                >
                    {{ item.text }}
                </p>
                <div
                    v-if="item.response"
                    class="rounded-md bg-muted p-3"
                    :data-testid="`${testid}-response`"
                >
                    <p class="text-sm font-medium text-base-primary">
                        {{ t('transparency.form.response') }}
                    </p>
                    <p class="mt-1 whitespace-pre-line break-words text-base text-base-secondary">
                        {{ item.response }}
                    </p>
                </div>
            </div>
        </component>
    </li>
</template>
