<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import HelpLink from '@/components/knowledge/HelpLink.vue';
import AgendaProposals from '../../components/AgendaProposals.vue';
import AssociationSection from '../../components/AssociationSection.vue';
import BlockUpdated from '../../components/BlockUpdated.vue';
import BoardSection from '../../components/BoardSection.vue';
import DocumentsBlock from '../../components/DocumentsBlock.vue';
import DocumentRequests from '../../components/DocumentRequests.vue';
import GrantsBlock from '../../components/GrantsBlock.vue';
import HeldAssemblies from '../../components/HeldAssemblies.vue';
import LinkedText from '../../components/LinkedText.vue';
import MembersOnlyParts from '../../components/MembersOnlyParts.vue';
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
    MembersOnly,
    MembershipFigures as MembershipFiguresData,
    OwnListPage,
    PortalDocumentGroup,
    PortalDocumentsSummary,
    PortalGrantYear,
    RuleBookSummary,
    TextLines,
    UpcomingAssembly as UpcomingAssemblyData,
} from '../../types/transparency';

/**
 * `/transparencia`: the portal. The server decides on every request what each person reads. For
 * members the association's rules are always there; any other block arrives only while the board
 * shows it in the settings and, but for the documents and the requests, only with something in it.
 * Whoever is not a member gets the blocks the board makes public, drawn alike, and `membersOnly`
 * with a couple of names of the rest.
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
        /** Empty: none published yet, which the block says; missing with the summary, or with the block hidden */
        documents?: PortalDocumentGroup[];
        /** Instead of the documents when they are many, with the address of their page */
        documentsSummary?: PortalDocumentsSummary;
        documentsUrl?: string;
        documentRequests?: OwnListPage<DocumentRequest>;
        /** With `requestUrl`, only while requests are taken */
        requestLimits?: DocumentRequestLimits;
        requestUrl?: string;
        /** Missing while they are not taken, unless the member already sent some */
        agendaProposals?: OwnListPage<AgendaProposal>;
        /** With `proposalUrl`, only while proposals are taken */
        proposalLimits?: AgendaProposalLimits;
        proposalUrl?: string;
        proposalAssembly?: AgendaProposalAssembly | null;
        statutesUrl?: string | null;
        /** Day of the last change to each block, by its name */
        updates?: BlockUpdates;
        /** Only for whoever is not a member */
        membersOnly?: MembersOnly;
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
        documentsSummary: undefined,
        documentsUrl: undefined,
        documentRequests: undefined,
        requestLimits: undefined,
        requestUrl: undefined,
        agendaProposals: undefined,
        proposalLimits: undefined,
        proposalUrl: undefined,
        proposalAssembly: null,
        statutesUrl: null,
        updates: () => ({}),
        membersOnly: undefined,
    }
);

const { t } = useI18n();
</script>

<template>
    <div>
        <div class="bg-surface shadow dark:shadow-depth">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <h1 class="text-3xl font-bold tracking-tight text-base-primary">
                        {{ t('transparency.title') }}
                    </h1>
                    <HelpLink guide="transparency.site.portal" class="shrink-0" />
                </div>
                <p class="mt-2 max-w-3xl text-lg text-base-secondary">
                    {{
                        t(
                            membersOnly
                                ? 'transparency.portal.publicSubtitle'
                                : 'transparency.portal.subtitle'
                        )
                    }}
                </p>
            </div>
        </div>

        <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
            <section
                v-if="introduction.length > 0"
                aria-labelledby="transparency-introduction-title"
                class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 lg:flex lg:items-baseline lg:justify-between lg:gap-x-8 dark:shadow-depth"
                data-testid="transparency-introduction"
            >
                <h2 id="transparency-introduction-title" class="sr-only">
                    {{ t('transparency.portal.introduction') }}
                </h2>
                <LinkedText
                    :lines="introduction"
                    class="min-w-0 max-w-3xl break-words text-base leading-relaxed text-base-secondary"
                />
                <!-- After the text where it would leave it too narrow; beside it with room -->
                <BlockUpdated
                    v-if="updates.introduction"
                    :day="updates.introduction"
                    class="shrink-0 max-lg:mt-4"
                />
            </section>

            <RulesBlock
                v-if="!membersOnly || rules.length > 0"
                :rules="rules"
                :search-url="rulesSearchUrl"
                :updated-on="updates.rules"
                :for-members="!membersOnly"
            />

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

            <DocumentsBlock
                v-if="documents || documentsSummary"
                :groups="documents"
                :summary="documentsSummary"
                :url="documentsUrl"
                :updated-on="updates.documents"
            />

            <!-- Always there, each one decides whether it draws anything: a form being written outlives its block -->
            <DocumentRequests
                :requests="documentRequests"
                :limits="requestLimits"
                :url="requestUrl"
                :updated-on="updates.requests"
            />

            <AgendaProposals
                :proposals="agendaProposals"
                :limits="proposalLimits"
                :url="proposalUrl"
                :assembly="proposalAssembly"
                :statutes-url="statutesUrl"
                :updated-on="updates.proposals"
            />

            <MembersOnlyParts
                v-if="membersOnly && membersOnly.parts.length > 0"
                :members-only="membersOnly"
            />
        </div>
    </div>
</template>
