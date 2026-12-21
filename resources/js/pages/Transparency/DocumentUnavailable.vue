<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';

/**
 * A member asked for a document and the store holding it could not be read (answered with a 503):
 * the document exists, so the page says to try again later and leads back to the portal. Never the
 * reason, which only the log keeps.
 */
const { t } = useI18n();
</script>

<template>
    <div
        class="mx-auto max-w-xl px-4 py-16 text-center sm:px-6 lg:px-8"
        data-testid="transparency-document-unavailable"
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
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" />
            <path d="M14 3v5h5" />
            <path d="M12 12v3" />
            <path d="M12 18h.01" />
        </svg>
        <h1 class="mt-4 text-2xl font-bold tracking-tight text-base-primary">
            {{ t('transparency.documentUnavailable.title') }}
        </h1>
        <p class="mt-2 text-base text-base-secondary">
            {{ t('transparency.documentUnavailable.body') }}
        </p>
        <Link href="/transparencia" :class="['mt-6', buttonClasses({ variant: 'outline' })]">
            {{ t('transparency.documentUnavailable.back') }}
        </Link>
    </div>
</template>
