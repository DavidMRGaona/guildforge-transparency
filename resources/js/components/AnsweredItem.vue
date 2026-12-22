<script setup lang="ts">
import { useI18n } from 'vue-i18n';

/**
 * Something the member sent to the board (a request, a proposal for the agenda): what
 * it was, when, how it stands and the board's written answer. Everything is plain text, drawn as
 * text (never HTML).
 */
defineProps<{
    title: string;
    /** Null when there is nothing more than the title */
    text: string | null;
    /** Day it was sent and whatever goes with it, already written */
    details: string;
    status: string;
    tone: 'waiting' | 'yes' | 'no';
    response: string | null;
    /** Prefix of the test ids of its parts */
    testid: string;
}>();

const { t } = useI18n();

const toneClasses = {
    waiting: 'bg-warning-bg text-base-primary',
    yes: 'bg-success-bg text-base-primary',
    no: 'bg-error-bg text-base-primary',
} as const;
</script>

<template>
    <li class="rounded-md border border-default p-4" :data-testid="testid">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <p class="min-w-0 break-words font-medium text-base-primary">{{ title }}</p>
            <span
                class="rounded-full px-3 py-1 text-sm font-medium"
                :class="toneClasses[tone]"
                :data-testid="`${testid}-status`"
            >
                {{ status }}
            </span>
        </div>
        <p class="mt-1 text-sm text-base-muted" :data-testid="`${testid}-details`">
            {{ details }}
        </p>
        <p v-if="text" class="mt-2 whitespace-pre-line break-words text-base text-base-secondary">
            {{ text }}
        </p>
        <div
            v-if="response"
            class="mt-3 rounded-md bg-muted p-3"
            :data-testid="`${testid}-response`"
        >
            <p class="text-sm font-medium text-base-primary">
                {{ t('transparency.form.response') }}
            </p>
            <p class="mt-1 whitespace-pre-line break-words text-base text-base-secondary">
                {{ response }}
            </p>
        </div>
    </li>
</template>
