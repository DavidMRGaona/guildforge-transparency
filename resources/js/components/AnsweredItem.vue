<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import FoldMark from './FoldMark.vue';
import type { SentItem } from '../types/transparency';

/**
 * Something the member sent to the board (a request, a proposal for the agenda), as a row: what it
 * was, the day it was sent, the day it was answered and how it stands and, folded under it, the rest with the board's written answer. It is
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
                class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1 px-4 py-3"
                :class="{
                    'cursor-pointer list-none rounded-md hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-500 [&::-webkit-details-marker]:hidden':
                        hasMore,
                }"
            >
                <!--
                    On a phone the mark goes on the line of the arrow, over the title, and each day on
                    its own: beside a day it does not fit. With room it follows the last day, which
                    it never leaves. A class is never undone by another here: the core's own
                    utilities beat the module's
                -->
                <span
                    class="min-w-0 break-words font-medium text-base-primary max-sm:col-span-2 max-sm:row-start-2 sm:col-start-1 sm:row-start-1"
                    :data-testid="`${testid}-title`"
                    ><!-- Whole once open, or always when there is nothing to open --><span
                        :class="{ 'group-not-open:line-clamp-2': hasMore }"
                        >{{ item.title }}</span
                    ></span
                >
                {{ ' ' /* or a screen reader joins the title and the day */ }}
                <span
                    class="text-sm text-base-secondary max-sm:contents sm:col-start-1 sm:row-start-2"
                >
                    <span
                        class="max-sm:col-span-2 max-sm:row-start-3 sm:mr-3"
                        :data-testid="`${testid}-sent`"
                        >{{ item.sent }}</span
                    >
                    {{ ' ' }}
                    <span class="max-sm:contents sm:whitespace-nowrap">
                        <span
                            v-if="item.answered"
                            class="max-sm:col-span-2 max-sm:row-start-4 sm:mr-3"
                            :data-testid="`${testid}-answered`"
                            >{{ item.answered }}</span
                        >
                        {{ ' ' }}
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium max-sm:col-start-1 max-sm:row-start-1 max-sm:justify-self-start sm:inline-block"
                            :class="toneClasses[item.tone]"
                            :data-testid="`${testid}-status`"
                            >{{ item.status }}</span
                        >
                    </span>
                </span>
                <FoldMark v-if="hasMore" class="col-start-2 row-start-1" />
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
