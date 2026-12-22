<script setup lang="ts">
import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useNotifications } from '@/composables/useNotifications';
import AgendaProposals from '../../components/AgendaProposals.vue';
import AssociationSection from '../../components/AssociationSection.vue';
import BlockUpdated from '../../components/BlockUpdated.vue';
import BoardSection from '../../components/BoardSection.vue';
import DocumentsBlock from '../../components/DocumentsBlock.vue';
import DocumentRequests from '../../components/DocumentRequests.vue';
import GrantsBlock from '../../components/GrantsBlock.vue';
import HeldAssemblies from '../../components/HeldAssemblies.vue';
import LinkedText from '../../components/LinkedText.vue';
import MembershipFigures from '../../components/MembershipFigures.vue';
import RulesBlock from '../../components/RulesBlock.vue';
import UpcomingAssembly from '../../components/UpcomingAssembly.vue';
import type {
    AgendaProposal,
    AgendaProposalAssembly,
    AgendaProposalLimits,
    AssociationFacts,
    BlockUpdates,
    BoardEntry,
    DocumentRequest,
    DocumentRequestLimits,
    HeldAssemblies as HeldAssembliesData,
    MembershipFigures as MembershipFiguresData,
    PortalDocumentGroup,
    PortalGrantYear,
    RuleBookSummary,
    TextLines,
    UpcomingAssembly as UpcomingAssemblyData,
} from '../../types/transparency';

/**
 * `/transparencia`: the portal, for association members only (the server decides on every
 * request). The association's rules are always there; any other block arrives only while the board
 * shows it in the settings and, but for the documents and the requests, only with something in it.
 */
withDefaults(
    defineProps<{
        introduction?: TextLines;
        rules?: RuleBookSummary[];
        rulesSearchUrl?: string;
        assemblies?: UpcomingAssemblyData[];
        /** Missing with none held, or with the block hidden */
        heldAssemblies?: HeldAssembliesData;
        association?: AssociationFacts;
        board?: BoardEntry[];
        figures?: MembershipFiguresData;
        grants?: PortalGrantYear[];
        /** Empty: none published yet, which the block says; missing: the block is hidden */
        documents?: PortalDocumentGroup[];
        documentRequests?: DocumentRequest[];
        /** With `requestUrl`, only while requests are taken */
        requestLimits?: DocumentRequestLimits;
        requestUrl?: string;
        /** Missing while they are not taken, unless the member already sent some */
        agendaProposals?: AgendaProposal[];
        /** With `proposalUrl`, only while proposals are taken */
        proposalLimits?: AgendaProposalLimits;
        proposalUrl?: string;
        proposalAssembly?: AgendaProposalAssembly | null;
        statutesUrl?: string | null;
        /** Day of the last change to each block, by its name */
        updates?: BlockUpdates;
    }>(),
    {
        introduction: () => [],
        rules: () => [],
        rulesSearchUrl: undefined,
        assemblies: () => [],
        heldAssemblies: undefined,
        association: undefined,
        board: () => [],
        figures: undefined,
        grants: () => [],
        documents: undefined,
        documentRequests: undefined,
        requestLimits: undefined,
        requestUrl: undefined,
        agendaProposals: undefined,
        proposalLimits: undefined,
        proposalUrl: undefined,
        proposalAssembly: null,
        statutesUrl: null,
        updates: () => ({}),
    }
);

const { t } = useI18n();
const page = usePage<{ flash?: { success?: string } }>();
const notifications = useNotifications();

// The layout only shows warnings: that a request or a proposal was sent is said here
watch(
    () => page.props.flash?.success,
    (message) => {
        if (message) {
            notifications.success(message);
        }
    },
    { immediate: true }
);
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
                aria-labelledby="transparency-introduction-title"
                class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
                data-testid="transparency-introduction"
            >
                <h2 id="transparency-introduction-title" class="sr-only">
                    {{ t('transparency.portal.introduction') }}
                </h2>
                <LinkedText
                    :lines="introduction"
                    class="max-w-3xl break-words text-base leading-relaxed text-base-secondary"
                />
                <BlockUpdated
                    v-if="updates.introduction"
                    :day="updates.introduction"
                    class="mt-4"
                />
            </section>

            <RulesBlock :rules="rules" :search-url="rulesSearchUrl" :updated-on="updates.rules" />

            <UpcomingAssembly
                v-if="assemblies.length > 0"
                :assemblies="assemblies"
                :updated-on="updates.assembly"
            />

            <HeldAssemblies
                v-if="heldAssemblies"
                :held="heldAssemblies"
                :updated-on="updates.held_assemblies"
            />

            <AssociationSection
                v-if="association"
                :facts="association"
                :updated-on="updates.association"
            />

            <BoardSection v-if="board.length > 0" :entries="board" :updated-on="updates.board" />

            <MembershipFigures v-if="figures" :figures="figures" />

            <GrantsBlock v-if="grants.length > 0" :years="grants" :updated-on="updates.grants" />

            <DocumentsBlock v-if="documents" :groups="documents" :updated-on="updates.documents" />

            <DocumentRequests
                v-if="documentRequests"
                :requests="documentRequests"
                :limits="requestLimits"
                :url="requestUrl"
                :updated-on="updates.requests"
            />

            <AgendaProposals
                v-if="agendaProposals"
                :proposals="agendaProposals"
                :limits="proposalLimits"
                :url="proposalUrl"
                :assembly="proposalAssembly"
                :statutes-url="statutesUrl"
                :updated-on="updates.proposals"
            />
        </div>
    </div>
</template>
