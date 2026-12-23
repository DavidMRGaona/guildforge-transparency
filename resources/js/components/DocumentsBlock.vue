<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import DocumentItem from './DocumentItem.vue';
import DocumentsSummary from './DocumentsSummary.vue';
import PortalSection from './PortalSection.vue';
import type {
    PortalDocument,
    PortalDocumentGroup,
    PortalDocumentsSummary,
} from '../types/transparency';

/**
 * The association's documents in the portal, grouped by type as the server sends them, newest
 * first. The types that go by fiscal year (`byFiscalYear`) are split once more under a heading per
 * year. Types without documents never arrive, and with none at all the block says so.
 * When they are many the server sends their summary instead, and the rest are on their own page.
 */
withDefaults(
    defineProps<{
        groups?: PortalDocumentGroup[];
        summary?: PortalDocumentsSummary;
        /** The page with all of them; it comes with the summary */
        url?: string;
        updatedOn?: string;
    }>(),
    { groups: () => [], summary: undefined, url: undefined, updatedOn: undefined }
);

const { t } = useI18n();

interface DocumentSection {
    /** Null for types not listed by fiscal year: one section without a heading */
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
</script>

<template>
    <PortalSection
        heading-id="transparency-documents-heading"
        :title="t('transparency.documents.title')"
        :updated-on="updatedOn"
        data-testid="transparency-documents"
    >
        <DocumentsSummary v-if="summary && url" :summary="summary" :url="url" />

        <p
            v-else-if="groups.length === 0"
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
                    class="break-words border-b border-default px-4 py-3 text-lg font-semibold text-base-primary sm:px-6"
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
                        <DocumentItem
                            v-for="document in section.documents"
                            :key="document.id"
                            :document="document"
                        />
                    </ul>
                </div>
            </section>
        </div>
    </PortalSection>
</template>
