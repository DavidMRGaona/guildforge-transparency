<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import PortalSection from './PortalSection.vue';
import type { PortalDocument, PortalDocumentGroup } from '../types/transparency';

/**
 * The association's documents in the portal, grouped by kind as the server sends them, newest
 * first. Accounts, budgets and activity reports (`byFiscalYear`) are split once more under a heading
 * per fiscal year. Kinds without documents never arrive, and with none at all the block says so.
 * Each title is a plain link to the site's own download route: never an Inertia visit, since the
 * answer is a file. Minutes say whether they are still pending or when they were approved.
 */
defineProps<{
    groups: PortalDocumentGroup[];
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

interface DocumentSection {
    /** Null for kinds not listed by fiscal year: one section without a heading */
    year: number | null;
    documents: PortalDocument[];
}

/** The group's documents, by fiscal year when it is listed so; the server's order is kept */
function sections(group: PortalDocumentGroup): DocumentSection[] {
    if (!group.byFiscalYear) {
        return [{ year: null, documents: group.documents }];
    }

    const result: DocumentSection[] = [];

    for (const document of group.documents) {
        const last = result[result.length - 1];

        if (last !== undefined && last.year === document.fiscalYear) {
            last.documents.push(document);
        } else {
            result.push({ year: document.fiscalYear, documents: [document] });
        }
    }

    return result;
}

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

/** «Pendiente de aprobación» or «Aprobada el 1 de marzo de 2027» */
function approvalLabel(document: PortalDocument): string {
    if (document.approval?.status === 'approved' && document.approval.approvedOn !== null) {
        return t('transparency.documents.approved', {
            date: formatDate(document.approval.approvedOn),
        });
    }

    return t('transparency.documents.pending');
}

function fileLabel(document: PortalDocument): string {
    return t('transparency.documents.file', {
        kind: document.kind,
        size: formatSize(document.bytes),
    });
}
</script>

<template>
    <PortalSection
        heading-id="transparency-documents-heading"
        :title="t('transparency.documents.title')"
        :updated-on="updatedOn"
        data-testid="transparency-documents"
    >
        <p
            v-if="groups.length === 0"
            class="mt-4 text-base-secondary"
            data-testid="transparency-documents-empty"
        >
            {{ t('transparency.documents.empty') }}
        </p>

        <div v-else class="mt-4 gap-6 space-y-6 lg:columns-2">
            <section
                v-for="group in groups"
                :key="group.type"
                :aria-labelledby="`transparency-documents-${group.type}`"
                class="break-inside-avoid overflow-hidden rounded-md border border-default"
                :data-testid="`transparency-documents-group-${group.type}`"
            >
                <h3
                    :id="`transparency-documents-${group.type}`"
                    class="border-b border-default px-4 py-3 text-lg font-semibold text-base-primary sm:px-6"
                >
                    {{ group.label }}
                </h3>

                <div
                    v-for="section in sections(group)"
                    :key="section.year ?? 'all'"
                    data-testid="transparency-documents-section"
                >
                    <h4
                        v-if="section.year !== null"
                        class="bg-muted px-4 py-1.5 text-sm font-semibold text-base-secondary sm:px-6"
                    >
                        {{ t('transparency.documents.fiscalYear', { year: section.year }) }}
                    </h4>
                    <ul class="divide-y divide-[var(--color-border)]">
                        <li
                            v-for="document in section.documents"
                            :key="document.id"
                            class="px-4 py-3 sm:px-6"
                            data-testid="transparency-document"
                        >
                            <a
                                :href="document.url"
                                class="break-words rounded-sm font-medium text-primary underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                            >
                                {{ document.title }}
                                <span class="sr-only">({{ fileLabel(document) }})</span>
                            </a>
                            <p
                                v-if="document.approval"
                                class="mt-1"
                                data-testid="transparency-document-approval"
                            >
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium text-base-primary"
                                    :class="
                                        document.approval.status === 'approved'
                                            ? 'bg-success-bg'
                                            : 'bg-warning-bg'
                                    "
                                    >{{ approvalLabel(document) }}</span
                                >
                            </p>
                            <p
                                v-if="document.description !== null"
                                class="mt-1 break-words text-sm text-base-secondary"
                            >
                                {{ document.description }}
                            </p>
                            <p class="mt-1 text-sm text-base-muted">
                                <time :datetime="document.date">{{
                                    formatDate(document.date)
                                }}</time>
                                <span aria-hidden="true"> · {{ fileLabel(document) }}</span>
                            </p>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </PortalSection>
</template>
