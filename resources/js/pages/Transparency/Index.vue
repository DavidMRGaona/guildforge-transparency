<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BoardSection from '../../components/BoardSection.vue';
import DocumentsBlock from '../../components/DocumentsBlock.vue';
import DocumentRequests from '../../components/DocumentRequests.vue';
import LinkedText from '../../components/LinkedText.vue';
import type {
    BoardEntry,
    DocumentRequest,
    DocumentRequestLimits,
    PortalDocumentGroup,
    TextLines,
} from '../../types/transparency';

/**
 * `/transparencia`: the portal, for association members only (the server decides on every
 * request): the introduction the board writes in the settings (nothing when it is empty) and the
 * association's published documents.
 */
withDefaults(
    defineProps<{
        introduction: TextLines;
        documents: PortalDocumentGroup[];
        board?: BoardEntry[];
        documentRequests?: DocumentRequest[];
        requestLimits?: DocumentRequestLimits;
        requestUrl?: string;
    }>(),
    { board: () => [], documentRequests: () => [], requestLimits: undefined, requestUrl: undefined }
);

const { t } = useI18n();
</script>

<template>
    <div>
        <div class="bg-surface shadow dark:shadow-depth">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <h1 class="text-3xl font-bold tracking-tight text-base-primary">
                    {{ t('transparency.title') }}
                </h1>
                <p class="mt-2 max-w-3xl text-lg text-base-secondary">
                    {{ t('transparency.portal.subtitle') }}
                </p>
            </div>
        </div>

        <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
            <section
                v-if="introduction.length > 0"
                :aria-label="t('transparency.portal.introduction')"
                class="max-w-3xl rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
                data-testid="transparency-introduction"
            >
                <LinkedText
                    :lines="introduction"
                    class="break-words text-base leading-relaxed text-base-secondary"
                />
            </section>

            <BoardSection v-if="board.length > 0" :entries="board" />

            <DocumentsBlock :groups="documents" />

            <DocumentRequests
                v-if="requestLimits && requestUrl"
                :requests="documentRequests ?? []"
                :limits="requestLimits"
                :url="requestUrl"
            />
        </div>
    </div>
</template>
