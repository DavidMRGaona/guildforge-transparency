<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BoardSection from '../../components/BoardSection.vue';
import DocumentsBlock from '../../components/DocumentsBlock.vue';
import DocumentRequests from '../../components/DocumentRequests.vue';
import GrantsBlock from '../../components/GrantsBlock.vue';
import LinkedText from '../../components/LinkedText.vue';
import RulesBlock from '../../components/RulesBlock.vue';
import UpcomingAssembly from '../../components/UpcomingAssembly.vue';
import type {
    BoardEntry,
    DocumentRequest,
    DocumentRequestLimits,
    PortalGrantYear,
    PortalDocumentGroup,
    RuleBookSummary,
    TextLines,
    UpcomingAssembly as UpcomingAssemblyData,
} from '../../types/transparency';

/**
 * `/transparencia`: the portal, for association members only (the server decides on every
 * request): the introduction the board writes in the settings (nothing when it is empty), then
 * the association's rules, always the first block after it, the assemblies of the next day
 * with one still called (nothing without one), the board, the grants received by year and the published documents.
 */
withDefaults(
    defineProps<{
        introduction: TextLines;
        documents: PortalDocumentGroup[];
        rules?: RuleBookSummary[];
        assemblies?: UpcomingAssemblyData[];
        board?: BoardEntry[];
        grants?: PortalGrantYear[];
        documentRequests?: DocumentRequest[];
        requestLimits?: DocumentRequestLimits;
        requestUrl?: string;
        rulesSearchUrl?: string;
    }>(),
    {
        rules: () => [],
        assemblies: () => [],
        board: () => [],
        grants: () => [],
        documentRequests: () => [],
        requestLimits: undefined,
        requestUrl: undefined,
        rulesSearchUrl: undefined,
    }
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

            <RulesBlock :rules="rules" :search-url="rulesSearchUrl" />

            <UpcomingAssembly v-if="assemblies.length > 0" :assemblies="assemblies" />

            <BoardSection v-if="board.length > 0" :entries="board" />

            <GrantsBlock v-if="grants.length > 0" :years="grants" />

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
