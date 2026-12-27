<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import MinutesApproval from './MinutesApproval.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { formatFileSize } from '../utils/fileSize';
import type { PortalDocument } from '../types/transparency';

/**
 * A published document in a list. Its title is a plain link to the site's own download route: never
 * an Inertia visit, since the answer is a file. Minutes say whether they are still pending or when
 * they were approved, and its type is named where the list has several.
 */
const props = defineProps<{ document: PortalDocument }>();

const { t, locale } = useI18n();

function fileLabel(): string {
    return t('transparency.documents.file', {
        kind: props.document.kind,
        size: formatFileSize(props.document.bytes, locale.value),
    });
}
</script>

<template>
    <!-- The site's search links to each one by its id (DocumentSearchSource on the server) -->
    <li
        :id="`transparency-document-${document.id}`"
        class="scroll-mt-24 px-4 py-3 sm:px-6"
        data-testid="transparency-document"
    >
        <a
            :href="document.url"
            class="break-words rounded-sm font-medium text-primary underline-offset-2 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
        >
            {{ document.title }}
            <span class="sr-only">({{ fileLabel() }})</span>
        </a>
        <p v-if="document.approval" class="mt-1" data-testid="transparency-document-approval">
            <MinutesApproval :approval="document.approval" />
        </p>
        <p
            v-if="document.description !== null"
            class="mt-1 break-words text-sm text-base-secondary"
        >
            {{ document.description }}
        </p>
        <p class="mt-1 break-words text-sm text-base-muted">
            <span v-if="document.type" data-testid="transparency-document-type"
                >{{ document.type }} ·
            </span>
            <time :datetime="document.date">{{ formatCalendarDay(document.date, locale) }}</time>
            <span aria-hidden="true"> · {{ fileLabel() }}</span>
        </p>
    </li>
</template>
