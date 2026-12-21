<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { PortalDocument, PortalDocumentGroup } from '../types/transparency';

/**
 * The association's documents in the portal, grouped by kind as the server sends them (newest
 * first; accounts, budgets and activity reports by fiscal year). Kinds without documents never
 * arrive, and with none at all the block says so. Each title is a plain link to the site's own
 * download route: never an Inertia visit, since the answer is a file.
 */
defineProps<{
    groups: PortalDocumentGroup[];
}>();

const { t, locale } = useI18n();

/** A calendar day as people read it; the day never moves with the browser's zone */
function formatDate(day: string): string {
    const date = new Date(`${day}T00:00:00Z`);

    if (Number.isNaN(date.getTime())) {
        return day;
    }

    return new Intl.DateTimeFormat(locale.value, { dateStyle: 'long', timeZone: 'UTC' }).format(
        date
    );
}

function formatSize(bytes: number): string {
    const number = (value: number): string =>
        new Intl.NumberFormat(locale.value, { maximumFractionDigits: 1 }).format(value);

    if (bytes < 1024) {
        return `${number(bytes)} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${number(bytes / 1024)} kB`;
    }

    return `${number(bytes / (1024 * 1024))} MB`;
}

function fileLabel(document: PortalDocument): string {
    return t('transparency.documents.file', {
        kind: document.kind,
        size: formatSize(document.bytes),
    });
}
</script>

<template>
    <section aria-labelledby="transparency-documents-heading" data-testid="transparency-documents">
        <h2
            id="transparency-documents-heading"
            class="text-xl font-semibold tracking-tight text-base-primary sm:text-2xl"
        >
            {{ t('transparency.documents.title') }}
        </h2>

        <p
            v-if="groups.length === 0"
            class="mt-4 rounded-lg border border-default bg-surface p-4 text-base-secondary sm:p-6"
            data-testid="transparency-documents-empty"
        >
            {{ t('transparency.documents.empty') }}
        </p>

        <div v-else class="mt-4 grid gap-6 lg:grid-cols-2">
            <section
                v-for="group in groups"
                :key="group.type"
                :aria-labelledby="`transparency-documents-${group.type}`"
                class="rounded-lg bg-surface shadow-sm dark:shadow-depth"
                :data-testid="`transparency-documents-group-${group.type}`"
            >
                <h3
                    :id="`transparency-documents-${group.type}`"
                    class="border-b border-default px-4 py-3 text-lg font-semibold text-base-primary sm:px-6"
                >
                    {{ group.label }}
                </h3>

                <ul class="divide-y divide-[var(--color-border)]">
                    <li
                        v-for="document in group.documents"
                        :key="document.id"
                        class="px-4 py-3 sm:px-6"
                        data-testid="transparency-document"
                    >
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <span
                                v-if="document.fiscalYear !== null"
                                class="inline-flex shrink-0 items-center rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-base-secondary"
                                data-testid="transparency-document-fiscal-year"
                            >
                                {{
                                    t('transparency.documents.fiscalYear', {
                                        year: document.fiscalYear,
                                    })
                                }}
                            </span>
                            <a
                                :href="document.url"
                                class="min-w-0 break-words rounded-sm font-medium text-primary underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                            >
                                {{ document.title }}
                                <span class="sr-only">({{ fileLabel(document) }})</span>
                            </a>
                        </div>
                        <p
                            v-if="document.description !== null"
                            class="mt-1 break-words text-sm text-base-secondary"
                        >
                            {{ document.description }}
                        </p>
                        <p class="mt-1 text-sm text-base-muted">
                            <time :datetime="document.date">{{ formatDate(document.date) }}</time>
                            <span aria-hidden="true"> · {{ fileLabel(document) }}</span>
                        </p>
                    </li>
                </ul>
            </section>
        </div>
    </section>
</template>
