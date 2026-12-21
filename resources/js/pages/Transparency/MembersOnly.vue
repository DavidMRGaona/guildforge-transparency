<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';

/**
 * `/transparencia` for a signed-in account that is not an association member (answered with a
 * 403): the portal exists and is for members; nothing of what it holds is shown. A way back to
 * the home page, and nothing about how to join: that is each association's own.
 */
const { t } = useI18n();
</script>

<template>
    <div
        class="mx-auto max-w-xl px-4 py-16 text-center sm:px-6 lg:px-8"
        data-testid="transparency-members-only"
    >
        <svg
            class="mx-auto h-10 w-10 text-base-muted"
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <rect x="4" y="11" width="16" height="10" rx="2" />
            <path d="M8 11V7a4 4 0 0 1 8 0v4" />
        </svg>
        <h1 class="mt-4 text-2xl font-bold tracking-tight text-base-primary">
            {{ t('transparency.membersOnly.title') }}
        </h1>
        <p class="mt-2 text-base text-base-secondary">{{ t('transparency.membersOnly.body') }}</p>
        <Link href="/" :class="['mt-6', buttonClasses({ variant: 'outline' })]">
            {{ t('transparency.membersOnly.home') }}
        </Link>
    </div>
</template>
